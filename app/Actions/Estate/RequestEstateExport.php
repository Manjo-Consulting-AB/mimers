<?php

namespace App\Actions\Estate;

use App\Actions\Security\RecordSecurityEvent;
use App\Jobs\BuildAccountExport;
use App\Models\Account;
use App\Models\EstateCase;
use App\Models\Export;
use App\Models\SecurityLog;
use App\Models\User;
use App\Notifications\EstateExportReadyNotification;
use App\Support\Notification\LocaleResolver;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;
use RuntimeException;

/**
 * Beställer en kontoexport åt dödsboet — `estate:export`, se [[ADR-0112
 * Konto efter dödsfall]] § 8 och [[ADR-0098 Kontoexporten]].
 *
 * **Samma export som personen själv kan beställa, byggd av samma kod.** En
 * rad i `export` med `kind = account` skapas och App\Jobs\BuildAccountExport
 * bygger ZIP:en. Beställaren är kontots person, för det är hens uppgifter
 * som samlas in; raden kan inte bära dödsboets adress, eftersom
 * `requested_by_user_id` pekar på en `user`.
 *
 * **Länken går till `requester_email`.** Mejlet skickas on-demand till
 * adressen i ärendet och aldrig till kontots adress. Är ärendets adress
 * (skiftlägesokänsligt) adressen för någon av kontots användare nekas
 * exporten, både före bygget och före mejlet. Den notis som
 * App\Jobs\BuildAccountExport annars skapar till beställaren tystas av
 * App\Actions\Notification\CreateNotification när personen är avliden — men
 * exportraden finns kvar som spår.
 *
 * **Exporten byggs synkront.** Kommandot körs av personalen, och länken ska
 * finnas när det är klart: `dispatchSync` gör att ett byggfel blir ett
 * felmeddelande i terminalen i stället för en `pending`-rad som ingen tittar
 * på. Högst en export åt gången per konto, som i
 * App\Actions\Export\RequestAccountExport.
 *
 * Kraven är trappade (§ 7): dödsfallet **och** behörigheten att företräda
 * boet krävs, kontot måste vara bekräftat dött, ärendet får inte vara stängt,
 * och en öppen invändning i något av kontots ärenden stoppar exporten.
 * `exported` skrivs i ärendet och `account.export_requested` i
 * säkerhetsloggen.
 *
 * **Kraven prövas om efter bygget.** Exporten byggs synkront medan personalen
 * väntar; under den tiden kan ett syskonärende ha fått en invändning eller
 * ärendet ha stängts. Före mejlet läses ärendet och kontot om under radlås,
 * och faller något krav skickas ingen länk — exportraden står då kvar som
 * spår, och kommandot avslutas med fel.
 */
class RequestEstateExport
{
    /**
     * Händelsen i ärendet. `EstateCaseEvent::EVENT_TYPES` räknar redan upp
     * slaget; någon konstant finns ännu inte för det.
     */
    private const EVENT_TYPE = 'exported';

    public function __construct(
        private readonly RecordEstateCaseEvent $recordEvent,
        private readonly RecordSecurityEvent $recordSecurityEvent,
        private readonly LocaleResolver $locales,
    ) {}

    /**
     * @param  string  $actor  Handläggarens namn ur `--by`.
     *
     * @throws InvalidArgumentException när ärendet saknar konto, dödsfallet
     *                                  eller behörigheten inte är prövad,
     *                                  ärendet är stängt, kontot inte är
     *                                  bekräftat, en invändning är öppen,
     *                                  ärendets adress tillhör kontot
     *                                  eller en export redan pågår;
     *                                  ingenting har då skrivits. Kastas den
     *                                  EFTER bygget har exportraden skrivits
     *                                  men inget mejl skickats.
     * @throws RuntimeException när exporten inte kunde byggas; exportraden
     *                          står då kvar som `failed`.
     * @throws ModelNotFoundException när
     *                                ärendets konto inte finns; ingenting har då
     *                                skrivits.
     */
    public function handle(EstateCase $case, string $actor): Export
    {
        [$export, $requesterEmail] = DB::transaction(function () use ($case): array {
            $lockedCase = EstateCase::query()->whereKey($case->getKey())->lockForUpdate()->firstOrFail();

            EstateRequirements::requireAccount($lockedCase);
            EstateRequirements::requireDeathVerified($lockedCase);
            EstateRequirements::requireAuthorityVerified($lockedCase);
            EstateRequirements::requireOpen($lockedCase);

            $account = Account::query()->whereKey($lockedCase->account_id)->lockForUpdate()->firstOrFail();

            if (! $account->isDeceasedConfirmed()) {
                throw new InvalidArgumentException('Kontot har inget bekräftat dödsfall; exporten kräver estate:confirm-death.');
            }

            EstateRequirements::requireNoObjectionForAccount($account);
            $this->requireForeignAddress($lockedCase, $account);

            $existing = Export::query()
                ->where('kind', Export::KIND_ACCOUNT)
                ->where('account_id', $account->id)
                ->whereIn('status', [Export::STATUS_PENDING, Export::STATUS_RUNNING])
                ->first();

            if ($existing instanceof Export) {
                throw new InvalidArgumentException('En kontoexport pågår redan för kontot.');
            }

            // Beställaren är personen vars uppgifter exporteras. Ärendet
            // sätter `user_id` när det kopplas; ett ärende som kopplats förbi
            // `estate:link` faller tillbaka på kontots första medlem.
            $requester = $lockedCase->user_id === null
                ? null
                : User::query()->find($lockedCase->user_id);

            $requester ??= $account->users()->orderBy('user.id')->first();

            if ($requester === null) {
                throw new InvalidArgumentException('Kontot saknar en person att exportera.');
            }

            $export = new Export;
            $export->container_id = null;
            $export->account_id = $account->id;
            $export->requested_by_user_id = $requester->id;
            $export->kind = Export::KIND_ACCOUNT;
            $export->status = Export::STATUS_PENDING;
            $export->save();

            return [$export, (string) $lockedCase->requester_email];
        });

        BuildAccountExport::dispatchSync($export);

        $export->refresh();

        if ($export->status !== Export::STATUS_READY) {
            throw new RuntimeException("Kontoexporten kunde inte byggas: {$export->failure_reason}");
        }

        // Bygget kan ha tagit tid: prövningen görs om under lås innan länken
        // lämnar huset. Faller den skickas inget mejl (ADR-0112 § 7–8).
        $this->assertStillEligible($case->getKey());

        // Länken och adressen: mejlet går till ärendets adress, aldrig till
        // den avlidnes. Se klassdocblocket.
        Notification::route('mail', $requesterEmail)
            ->notify((new EstateExportReadyNotification($this->downloadUrl($export)))
                ->locale($this->locales->forAddress($requesterEmail)));

        $this->recordSecurityEvent->handle(
            action: SecurityLog::ACTION_ACCOUNT_EXPORT_REQUESTED,
            account: Account::query()->find($export->account_id),
            // Handläggaren är inte en inloggad användare; raden bär namnet ur
            // --by i meta i stället, som de andra estate-kommandona.
            user: null,
            meta: ['export' => $export->ulid, 'by' => $actor],
        );

        $this->recordEvent->handle(
            case: $case->refresh(),
            type: self::EVENT_TYPE,
            actor: $actor,
            meta: ['export' => $export->ulid],
        );

        return $export;
    }

    /**
     * Länken till exporten — på ett enda ställe.
     *
     * [[ADR-0112 Konto efter dödsfall]] § 8 punkt 1 säger att exporten
     * levereras som en engångslänk till ärendets adress. Den här PR:en bär
     * den vanliga nedladdningsrouten; följdissuen *Engångslänk för dödsboets
     * kontoexport* byter den här metoden och ingenting annat. Tills den är
     * mergad är länken inte användbar för dödsboet, och kommandot får inte
     * köras på ett skarpt ärende.
     */
    private function downloadUrl(Export $export): string
    {
        return route('exports.download', ['export' => $export->ulid]);
    }

    /**
     * Prövar om exporten fortfarande får lämnas ut, efter att den byggts:
     * ärendet och kontot läses om under radlås och samma trappa prövas igen.
     * Ett syskonärende kan ha fått en invändning, och ärendet kan ha stängts,
     * medan ZIP:en byggdes.
     *
     * @throws InvalidArgumentException när något krav faller; inget mejl har
     *                                  då skickats.
     * @throws ModelNotFoundException när ärendet eller kontot inte finns.
     */
    private function assertStillEligible(int $caseId): void
    {
        DB::transaction(function () use ($caseId): void {
            $lockedCase = EstateCase::query()->whereKey($caseId)->lockForUpdate()->firstOrFail();

            EstateRequirements::requireAccount($lockedCase);
            EstateRequirements::requireDeathVerified($lockedCase);
            EstateRequirements::requireAuthorityVerified($lockedCase);
            EstateRequirements::requireOpen($lockedCase);

            $account = Account::query()->whereKey($lockedCase->account_id)->lockForUpdate()->firstOrFail();

            if (! $account->isDeceasedConfirmed()) {
                throw new InvalidArgumentException('Kontot har inget bekräftat dödsfall längre.');
            }

            EstateRequirements::requireNoObjectionForAccount($account);
            $this->requireForeignAddress($lockedCase, $account);
        });
    }

    /**
     * Länken får aldrig gå till den avlidnes adress (ADR-0112 § 8 punkt 1).
     * Formatet är det enda App\Actions\Estate\OpenEstateCase prövar, så ett
     * ärende kan bära kontots egen adress.
     *
     * @throws InvalidArgumentException när `requester_email` är adressen för
     *                                  någon av kontots användare.
     */
    private function requireForeignAddress(EstateCase $case, Account $account): void
    {
        $requesterEmail = mb_strtolower(trim((string) $case->requester_email));

        $belongsToAccount = $account->users()->get()->contains(
            fn (User $user): bool => mb_strtolower(trim((string) $user->email)) === $requesterEmail,
        );

        if ($belongsToAccount) {
            throw new InvalidArgumentException('Ärendets adress tillhör kontot; exporten skickas aldrig till den avlidnes adress.');
        }
    }
}
