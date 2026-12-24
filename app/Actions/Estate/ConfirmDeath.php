<?php

namespace App\Actions\Estate;

use App\Actions\Agent\RevokeAgentTokens;
use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Billing\QueuePaddleCancellation;
use App\Actions\Notification\NotifyContainerLocked;
use App\Actions\Security\RecordSecurityEvent;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\EstateCase;
use App\Models\EstateCaseEvent;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\OwnershipTransfer;
use App\Models\PaddleCancellation;
use App\Models\Subscription;
use App\Models\WebhookDelivery;
use App\Notifications\DeceasedConfirmedNotification;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Bekräftar ett dödsfall och låser kontot — se [[ADR-0112 Konto efter
 * dödsfall]] § 9 och [[Konton och åtkomst]] § Konto efter dödsfall.
 *
 * **Kräver ett kopplat konto och en beskrivning av handlingen.** `--document`
 * sparas i `estate_case.death_document`. Något dokument sparas aldrig — bara
 * typ, utfärdare och datum ([[ADR-0112 Konto efter dödsfall]] § 7).
 *
 * **Allt som kan användas återkallas i SAMMA transaktion** som statusen
 * sätts, med `security:revoke-all` som förlaga (issue 548): sessioner,
 * Sanctum-token, passkeys, agenternas OAuth-token och behörigheter, och
 * kalenderflöden. Prenumerationen avslutas utan ny period — billing finns
 * inte, så inget externt anrop görs. Leveranser som redan låg `pending`
 * stängs också: annars hade de gått ut efter bekräftelsen.
 *
 * **Kontots väntande ägarbyten dras tillbaka** i samma transaktion (issue
 * 608, [[ADR-0112 Konto efter dödsfall]] § Tillägg 2026-12-02: ägarbyten
 * som väntar). Ett byte som den avlidne erbjöd före bekräftelsen får inte
 * längre accepteras, för då lämnar containern kontot utan att dödsboet valt
 * det. Spärren sitter här och inte i App\Actions\OwnershipTransfer\
 * AcceptOwnershipTransfer, eftersom dödsboets och den betrodda kontaktens
 * byten går genom den med det avlidna kontot som avsändare.
 *
 * **Efter commit** mejlas personens adress med länken för en levande
 * (App\Notifications\DeceasedConfirmedNotification), och mottagarna med
 * giltig åtkomst får `container.locked`. Mejlet och notiserna ligger utanför
 * transaktionen: en rullning ska inte lämna ett löfte om ett låst konto.
 *
 * **`account.deceased_confirmed`** skrivs i säkerhetsloggen och
 * `death_verified` i ärendet. `estate:revert` är den enda vägen tillbaka.
 */
class ConfirmDeath
{
    /**
     * Åtgärden i säkerhetsloggen. Konstanten bor här och inte på
     * App\Models\SecurityLog, som ligger utanför den här issuen — samma
     * avvägning som issue 585 gjorde för `account.deceased_reported`.
     */
    public const SECURITY_ACTION = 'account.deceased_confirmed';

    /**
     * Händelsen i ärendet. `EstateCaseEvent::EVENT_TYPES` räknar redan upp
     * slaget; någon konstant finns ännu inte för det.
     */
    private const EVENT_TYPE = 'death_verified';

    private const DOCUMENT_MAX_LENGTH = 255;

    public function __construct(
        private readonly RecordSecurityEvent $recordSecurityEvent,
        private readonly RecordEstateCaseEvent $recordEstateCaseEvent,
        private readonly RevokeAgentTokens $revokeAgentTokens,
        private readonly NotifyContainerLocked $notifyContainerLocked,
        private readonly RecordAuditEvent $recordAuditEvent,
    ) {}

    /**
     * @param  string  $document  Beskrivningen av handlingen — typ, utfärdare
     *                            och datum. En kopia av handlingen sparas
     *                            aldrig.
     * @param  string  $actor  Handläggarens namn ur `--by`.
     *
     * @throws InvalidArgumentException när dokumentet saknas, ärendet inte
     *                                  hör till ett konto, redan avbrutits
     *                                  eller kontot redan är bekräftat;
     *                                  ingenting har då skrivits.
     * @throws ModelNotFoundException när ärendets konto inte finns; ingenting
     *                                har då skrivits.
     */
    public function handle(EstateCase $case, string $document, string $actor): EstateCase
    {
        $document = trim($document);

        if ($document === '') {
            throw new InvalidArgumentException('Ange --document: beskrivningen av handlingen om dödsfallet.');
        }

        if (mb_strlen($document) > self::DOCUMENT_MAX_LENGTH) {
            throw new InvalidArgumentException('--document får vara högst '.self::DOCUMENT_MAX_LENGTH.' tecken.');
        }

        [$case, $account, $user] = DB::transaction(function () use ($case, $document, $actor): array {
            // Ärendet läses under radlås före kontot, samma ordning som i
            // LinkEstateCaseToAccount och RevertDeceasedReport — två samtidiga
            // körningar ska inte kunna låsa i olika ordning eller skriva
            // statusen två gånger.
            $lockedCase = EstateCase::query()->whereKey($case->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedCase->account_id === null) {
                throw new InvalidArgumentException('Ärendet är inte kopplat till ett konto.');
            }

            // En anmälan som avbrutits av användaren är förbrukad. Att länka
            // om den nekas redan av LinkEstateCaseToAccount, och att bekräfta
            // den efter ett avbrytande vore samma sak.
            if ($lockedCase->events()->where('type', EstateCaseEvent::TYPE_REVERTED)->exists()) {
                throw new InvalidArgumentException('Anmälan har avbrutits; öppna ett nytt ärende.');
            }

            $account = Account::query()->whereKey($lockedCase->account_id)->lockForUpdate()->firstOrFail();

            if ($account->isDeceasedConfirmed()) {
                throw new InvalidArgumentException('Kontot har redan ett bekräftat dödsfall.');
            }

            $users = $account->users()->orderBy('user.id')->get();
            /** @var list<int> $userIds */
            $userIds = $users->pluck('id')->map(fn ($id): int => (int) $id)->all();
            $user = $users->first();

            // Ärendet: handlingen, tiden och läget.
            $lockedCase->death_document = $document;
            $lockedCase->death_verified_at = now();
            $lockedCase->status = EstateCase::STATUS_DEATH_VERIFIED;
            $lockedCase->save();

            // Kontot: det bekräftade och låsta läget. Kolumnerna står utanför
            // Account::$fillable och sätts därför direkt.
            $account->deceased_status = Account::DECEASED_STATUS_CONFIRMED;
            $account->deceased_confirmed_at = now();

            // Ett ärende som kopplats utan att gå genom `estate:link` har
            // ingen anmälningstid; den sätts här så att kontots två steg är
            // daterade.
            if ($account->deceased_reported_at === null) {
                $account->deceased_reported_at = now();
            }

            $account->save();

            // Kontots väntande ägarbyten dras tillbaka i samma transaktion
            // som statusen sätts (issue 608). Urvalet är avsändarsidan:
            // byten som väntar TILL kontot rörs inte — ingen kan logga in
            // och acceptera dem, och avsändaren kan dra tillbaka dem själv
            // eller låta dem gå ut.
            //
            // Villkoret `status = 'pending'` sitter i UPDATE:n, inte i ett
            // `if` före den: en samtidig accept serialiseras mot samma rad,
            // och den som förlorar ser 0 rader. Utgångna byten står kvar på
            // `pending` (utgången härleds ur `created_at`) och återkallas
            // därför med. Loggraden skrivs bara när UPDATE:n träffade en
            // rad, så en rad som hunnit accepteras aldrig beskrivs som
            // återkallad.
            $pendingTransfers = OwnershipTransfer::query()
                ->where('from_account_id', $account->getKey())
                ->where('status', 'pending')
                ->get();

            foreach ($pendingTransfers as $pendingTransfer) {
                $revoked = OwnershipTransfer::query()
                    ->whereKey($pendingTransfer->getKey())
                    ->where('status', 'pending')
                    ->update(['status' => 'revoked']);

                if ($revoked !== 1) {
                    continue;
                }

                // `user_id` är NULL: handläggaren är ingen användare. `meta`
                // är tom — raden säger aldrig *dödsfall* (ADR-0112 § 11).
                $this->recordAuditEvent->handle(
                    action: AuditLog::ACTION_OWNERSHIP_TRANSFER_REVOKED,
                    account: $account,
                    container: Container::query()->findOrFail($pendingTransfer->container_id),
                    subjectType: 'ownership_transfer',
                    subjectUlid: $pendingTransfer->ulid,
                );
            }

            // Prenumerationen tar slut utan ny period. Billing finns inte, så
            // ingen debitering eller externt anrop görs (M119 · issue 586).
            // Bara en rad som bar sin plan när dödsfallet bekräftades rörs:
            // en sedan tidigare utgången rad lämnas orörd, så att
            // dödsfallsundantaget i ResolveAgentAccess inte kan vila på en
            // prenumeration som redan var slut (arkitektsvar på PR #2021).
            $subscription = Subscription::query()
                ->where('account_id', $account->getKey())
                ->lockForUpdate()
                ->first();

            // Uppsägningen hos Paddle köas innan raden ändras: kön ser på
            // att raden ännu inte är avslutad, och SyncPaddleSubscription
            // väcker aldrig raden så länge en kölagd uppsägning finns.
            (new QueuePaddleCancellation)->forAccount((int) $account->getKey(), PaddleCancellation::REASON_DEATH);

            if ($subscription !== null && $subscription->isCurrent()) {
                $subscription->status = 'cancelled';
                $subscription->current_period_end = now();
                $subscription->grace_until = null;
                $subscription->save();
            }

            if ($userIds !== []) {
                // Varje väg in: webbsessioner, Sanctum-token, passkeys och
                // agenternas OAuth-token. Agentbehörigheterna raderas så att
                // en token som överlevt ändå inte når något.
                DB::table(config('session.table'))->whereIn('user_id', $userIds)->delete();
                DB::table('passkey')->whereIn('user_id', $userIds)->delete();

                // M126 · 623 · [[ADR-0116 Känd webbläsare och Kom ihåg mig]]
                // § 7: också de ihågkomna webbläsarna glöms. En remember-kaka
                // hade annars öppnat en ny session åt ett konto som just
                // låsts — sessioner raderas, så token måste nollställas i
                // samma transaktion.
                DB::table('user')->whereIn('id', $userIds)->update(['remember_token' => null]);

                foreach ($users as $member) {
                    $member->tokens()->delete();
                    $this->revokeAgentTokens->forUser($member);
                }

                $agentIds = DB::table('agent')->whereIn('user_id', $userIds)->pluck('id')->all();

                if ($agentIds !== []) {
                    DB::table('agent_account_grant')->whereIn('agent_id', $agentIds)->delete();
                    DB::table('agent_container_grant')->whereIn('agent_id', $agentIds)->delete();
                }

                // Kalenderflöden: den ursprungliga tidsstämpeln är historien,
                // så bara de som lever återkallas.
                DB::table('calendar_feed')
                    ->whereIn('user_id', $userIds)
                    ->whereNull('revoked_at')
                    ->update(['revoked_at' => now()]);

                // Leveranser som redan väntade får inte gå ut efter
                // bekräftelsen: e-post i kön, veckosammanfattningens
                // digest-rader, rader uppskjutna av tysta timmar och
                // omförsök. Notisraden står kvar som händelselogg — bara
                // leveransen stängs. Kontonotiser utan mottagare räknas via
                // kontot, samma fallback som CreateNotification gör.
                $pendingNotificationIds = Notification::query()
                    ->where(fn ($query) => $query
                        ->whereIn('user_id', $userIds)
                        ->orWhere(fn ($konto) => $konto
                            ->whereNull('user_id')
                            ->where('account_id', $account->getKey())))
                    ->pluck('id');

                if ($pendingNotificationIds->isNotEmpty()) {
                    NotificationDelivery::query()
                        ->whereIn('notification_id', $pendingNotificationIds)
                        ->where('status', NotificationDelivery::STATUS_PENDING)
                        ->update([
                            'status' => NotificationDelivery::STATUS_SUPPRESSED,
                            'claimed_at' => null,
                            'last_error' => 'account_closed',
                        ]);
                }
            }

            // Väntande webhookleveranser hör till kontots egna endpoints och
            // skulle annars skickas efter bekräftelsen. Ingen endpoint har
            // fått dem, så det finns ingen leverans att bevara; raderna tas
            // bort i samma transaktion.
            WebhookDelivery::query()
                ->whereIn('webhook_endpoint_id', DB::table('webhook_endpoint')
                    ->where('account_id', $account->getKey())
                    ->select('id'))
                ->where('status', WebhookDelivery::STATUS_PENDING)
                ->delete();

            // Säkerhetsloggen och ärendets händelse, i samma transaktion.
            $this->recordSecurityEvent->handle(
                action: self::SECURITY_ACTION,
                account: $account,
                user: $user,
                // Handläggaren ur --by. Aldrig en e-postadress, ett dokument
                // eller något annat om den avlidne.
                meta: ['by' => $actor],
            );

            $this->recordEstateCaseEvent->handle(
                case: $lockedCase,
                type: self::EVENT_TYPE,
                actor: $actor,
            );

            return [$lockedCase, $account, $user];
        });

        // Efter commit: den levande får en väg tillbaka, och mottagarna får
        // veta att containern inte längre kan ändras — utan orsaken.
        if ($user !== null) {
            $user->notify(new DeceasedConfirmedNotification($this->objectionUrl($case)));
        }

        $this->notifyContainerLocked->handle($account, $case);

        return $case->refresh();
    }

    /**
     * Länken i mejlet. ULID:en är adressen och är tillräckligt slumpad för
     * att inte gå att gissa; rutten ger 404 när ärendet inte längre gäller.
     */
    private function objectionUrl(EstateCase $case): string
    {
        return route('estate.objection', ['estateCase' => $case->ulid]);
    }
}
