<?php

namespace App\Actions\Estate;

use App\Actions\Security\RecordSecurityEvent;
use App\Models\Account;
use App\Models\EstateCase;
use App\Models\EstateCaseEvent;
use App\Notifications\DeceasedReportedNotification;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Kopplar ett dödsboärende till ett konto och sätter igång pausen — se
 * [[ADR-0112 Konto efter dödsfall]] § 6 och § 9 samt [[Konton och åtkomst]]
 * § Konto efter dödsfall.
 *
 * **Anmält är det första steget.** `account.deceased_status` blir `reported`
 * och `deceased_reported_at` sätts. Kontot fungerar i övrigt som vanligt;
 * bara livscykelns radering och de andra hårdraderande jobben pausas
 * (`EstateCase::pauses`). Pausen är ofarlig för en levande användare och
 * avgörande för en död.
 *
 * **Användaren får ett mejl** med en länk som avbryter anmälan. Mejlet är
 * transaktionellt — `via()` är `['mail']` — och skickas till kontots person,
 * aldrig till dödsboets adress. Länken går till
 * App\Http\Controllers\EstateReportCancelController.
 *
 * **Säkerhetsloggen får `account.deceased_reported`.** Loggen läses av oss
 * och inte av användaren — undantaget är hennes egna inloggningar
 * ([[Konton och åtkomst]] § security_log) — så raden finns för vår skull och
 * för att en kapad session inte ska kunna anmäla ett dödsfall spårlöst.
 * Raden skrivs i samma transaktion som statusändringen, utan egen
 * transaktion (se RecordSecurityEvent).
 *
 * **En koppling till ett annat konto är ett fel**, liksom ett konto som
 * redan är bekräftat dött. Ett ärende som kopplas om på nytt till SAMMA
 * konto är ofarligt och skickar inget nytt mejl. **Ett ärende som redan
 * avbrutits** — det har en `reverted`-händelse — vägras helt: länken i mejlet
 * bär bara ärendets ULID, och en förbrukad länk får aldrig börja gälla igen
 * (Klart när 4). Ett nytt ärende öppnas i stället.
 */
class LinkEstateCaseToAccount
{
    /**
     * Åtgärden i säkerhetsloggen. Konstanten bor här och inte på
     * App\Models\SecurityLog, som ligger utanför den här issuen — samma
     * avvägning som App\Actions\Privacy\LinkPrivacyRequest gör för sitt slag.
     */
    private const SECURITY_ACTION = 'account.deceased_reported';

    public function __construct(
        private readonly RecordSecurityEvent $recordSecurityEvent,
    ) {}

    /**
     * @param  string  $accountUlid  Kontots ULID.
     * @param  string  $actor  Handläggarens namn ur `--by`.
     *
     * @throws InvalidArgumentException när kontot redan har ett bekräftat
     *                                  dödsfall, ärendet hör till ett annat
     *                                  konto eller ärendet redan avbrutits;
     *                                  ingenting har då skrivits.
     * @throws ModelNotFoundException när ULID:en inte finns; ingenting har
     *                                då skrivits.
     */
    public function handle(EstateCase $case, string $accountUlid, string $actor): EstateCase
    {
        $accountUlid = trim($accountUlid);

        if ($accountUlid === '') {
            throw new InvalidArgumentException('Ange --account.');
        }

        // Prövningarna och skrivningarna sker i samma transaktion och under
        // radlås på både ärendet och kontot, som i RevertDeceasedReport: två
        // samtidiga körningar ska inte kunna ge dubbla mejl och loggrader,
        // och statusen ska läsas om efter att låset tagits — annars upptäcker
        // vi aldrig att en annan körning redan hunnit sätta `reported`.
        // Ordningen ärende-then-konto är densamma som där, så att två
        // samtidiga flöden inte kan låsa i olika ordning.
        //
        // En okänd ULID kastar ModelNotFoundException inifrån transaktionen;
        // ingenting har då skrivits och ingenting committas.
        [$case, $user, $alreadyReported] = DB::transaction(function () use ($case, $accountUlid, $actor): array {
            $lockedCase = EstateCase::query()->whereKey($case->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedCase->events()->where('type', EstateCaseEvent::TYPE_REVERTED)->exists()) {
                throw new InvalidArgumentException('Anmälan har redan avbrutits; öppna ett nytt ärende.');
            }

            $account = Account::query()->where('ulid', $accountUlid)->lockForUpdate()->firstOrFail();

            if ($lockedCase->account_id !== null && (int) $lockedCase->account_id !== (int) $account->id) {
                throw new InvalidArgumentException('Ärendet är redan kopplat till ett annat konto.');
            }

            if ($account->deceased_status === Account::DECEASED_STATUS_CONFIRMED) {
                throw new InvalidArgumentException('Kontot har redan ett bekräftat dödsfall.');
            }

            // Ett konto har exakt en användare (Tonys regel 2026-11-18,
            // [[Konton och åtkomst]] § account). Relationen kan ge null när
            // kontot saknar medlem; då finns ingen att mejla.
            $user = $account->users()->orderBy('user.id')->first();
            $alreadyReported = $account->deceased_status === Account::DECEASED_STATUS_REPORTED;

            $lockedCase->account_id = $account->id;
            $lockedCase->user_id = $user?->id;
            $lockedCase->save();

            // Bara övergången till reported skriver status, logg och mejl;
            // en omkörning ska inte flytta tidsstämpeln eller skicka igen.
            if (! $alreadyReported) {
                $account->deceased_status = Account::DECEASED_STATUS_REPORTED;
                $account->deceased_reported_at = now();
                $account->save();

                $this->recordSecurityEvent->handle(
                    action: self::SECURITY_ACTION,
                    account: $account,
                    user: $user,
                    // Handläggaren ur --by. Aldrig en e-postadress eller något
                    // annat om den avlidne.
                    meta: ['by' => $actor],
                );
            }

            return [$lockedCase, $user, $alreadyReported];
        });

        if (! $alreadyReported && $user !== null) {
            $user->notify(new DeceasedReportedNotification($this->cancelUrl($case)));
        }

        return $case->refresh();
    }

    /**
     * Länken i mejlet. ULID:en är adressen och är tillräckligt slumpad för
     * att inte gå att gissa; rutten ger 404 när ärendet inte längre väntar
     * på ett avbrytande.
     */
    private function cancelUrl(EstateCase $case): string
    {
        return route('estate.report.cancel', ['estateCase' => $case->ulid]);
    }
}
