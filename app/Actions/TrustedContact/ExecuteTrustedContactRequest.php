<?php

namespace App\Actions\TrustedContact;

use App\Actions\Estate\EstateRequirements;
use App\Actions\Export\RequestAccountExport;
use App\Actions\OwnershipTransfer\AcceptOwnershipTransfer;
use App\Actions\Security\RecordSecurityEvent;
use App\Exceptions\Api\ApiException;
use App\Models\Account;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\OwnershipTransfer;
use App\Models\SecurityLog;
use App\Models\TrustedContact;
use App\Models\TrustedContactRequest;
use App\Models\User;
use App\Notifications\TrustedContactRequestDecidedNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Verkställer en begäran från en betrodd kontakt, se [[ADR-0112 Konto efter
 * dödsfall]] § 4–5 och § 8 samt [[Konton och åtkomst]]
 * § trusted_contact_request (issue 589).
 *
 * **Aktivitet stoppar automatiken, inte ett uttryckligt svar.** En öppen
 * begäran som prövas utan ett svar — `pending` när jobbet plockar den, eller
 * `blocked_by_quota` när kontakten försöker igen — verkställs bara om
 * användarens `last_active_at` ligger mer än ACTIVITY_RESOLUTION_HOURS före
 * `requested_at`. Kolumnen skrivs strypt till ett dygn, så en aktivitet strax
 * efter begäran kan stå kvar med ett värde strax före den. Ett ägarbyte går
 * inte att ångra (§ 5): vid osäkerhet slår spärren till för mycket, aldrig
 * för lite. Har hon varit aktiv går begäran till `awaiting_approval` i stället. Ett godkännande från
 * säkerhetssidan eller mejlet (`$explicit = true`) hoppar över den
 * prövningen — det är svaret prövningen väntade på. Ett nytt försök efter
 * kvotstopp är inte ett sådant svar: `explicit` sätts bara när `decided_at`
 * finns.
 *
 * **En öppen invändning stoppar allt.** Frågan ställs över alla kontots öppna
 * `estate_case` genom App\Actions\Estate\EstateRequirements, samma
 * formulering som dödsboets egna kommandon använder. Begäran står kvar och
 * prövas igen nästa gång; en hävd invändning släpper igenom den.
 *
 * **Kvoten prövas av ägarbytet självt.** `transfer` går genom samma
 * App\Actions\OwnershipTransfer\AcceptOwnershipTransfer som ett vanligt
 * ägarbyte, utan bonus (`grants_bonus = false`) och med
 * `meta.via = 'trusted_contact'`. Ryms inte containern i kontaktens konto
 * kastar accepten en `quota.*`-kod; den fångas här och begäran blir
 * `blocked_by_quota`, så kontakten kan frigöra utrymme och försöka igen.
 *
 * **Andra hinder i ägarbytet håller kvar begäran.** Saknar kontakten TOTP,
 * är hennes konto fryst eller står containern under rättslig spärr kastar
 * accepten en av HELD_CODES. Den fångas som kvoten men blir OUTCOME_HELD:
 * begäran står kvar i sin status (`pending` eller `approved`) och jobbet
 * prövar den igen varje timme, precis som vid en invändning. En rad som
 * var `blocked_by_quota` — kontakten försökte igen — flyttas till `approved`
 * när `decided_at` finns, annars till `pending`: jobbet plockar bara de två,
 * och kvotstoppet är ändå borta när bytet nått hindret. Det är ett
 * väntat hinder, inget fel, så ingenting loggas. Allt annat rullar tillbaka
 * och lämnar begäran orörd — ett fel som inte är en kvot ska inte se ut som
 * en kvot.
 *
 * **Läsrätten lever så länge kontot lever.** `read` skapar en
 * `container_access` med nivån `read` och ägaren som `granted_by_user_id`.
 * Mottagaren är kontaktens person. Åtkomsten följer containern, inte
 * begäran: raderas kontot försvinner den med containern.
 */
class ExecuteTrustedContactRequest
{
    /** Begäran verkställdes. */
    public const OUTCOME_EXECUTED = 'executed';

    /** Användaren hade varit aktiv; begäran väntar på ett uttryckligt svar. */
    public const OUTCOME_AWAITING_APPROVAL = 'awaiting_approval';

    /** Kontaktens konto rymde inte innehållet. */
    public const OUTCOME_BLOCKED_BY_QUOTA = 'blocked_by_quota';

    /** En invändning i ett dödsboärende stoppade verkställigheten. */
    public const OUTCOME_OBJECTION = 'objection';

    /**
     * Ägarbytet stoppades av ett hinder som inte är en kvot (HELD_CODES).
     * Begäran står kvar i `pending` eller `approved` och prövas igen nästa
     * körning; en rad som var `blocked_by_quota` flyttas dit, se
     * releaseBlocked().
     */
    public const OUTCOME_HELD = 'held';

    /**
     * Felkoderna från App\Actions\OwnershipTransfer\AcceptOwnershipTransfer
     * som håller kvar begäran i stället för att rulla tillbaka den. De två
     * första kan kontakten häva själv (slå på TOTP, låsa upp kontot); spärren
     * hävs av personalen.
     */
    public const HELD_CODES = [
        'transfer.recipient_two_factor_required',
        'transfer.account_frozen',
        'transfer.legal_hold',
    ];

    /**
     * Upplösningen i `user.last_active_at`. Kolumnen skrivs strypt — högst en
     * gång per App\Actions\User\RecordActivity `WRITE_INTERVAL_HOURS` — så
     * värdet kan ligga upp till så många timmar efter den senaste verkliga
     * aktiviteten. Användaren räknas som aktiv efter begäran när
     * `last_active_at > requested_at − ACTIVITY_RESOLUTION_HOURS`
     * ([[ADR-0112 Konto efter dödsfall]] § 4).
     */
    public const ACTIVITY_RESOLUTION_HOURS = 24;

    /** Raden är inte längre öppen, eller kontakten har återkallats. */
    public const OUTCOME_SKIPPED = 'skipped';

    /** Mottagaren eller ägaren saknas, så ingenting kunde verkställas. */
    public const OUTCOME_UNAVAILABLE = 'unavailable';

    /**
     * Värdet i `audit_log.meta.via` — [[ADR-0112 Konto efter dödsfall]] § 11.
     */
    public const VIA = 'trusted_contact';

    public function __construct(
        private readonly AcceptOwnershipTransfer $acceptTransfer,
        private readonly RecordSecurityEvent $recordSecurityEvent,
    ) {}

    /**
     * @param  bool  $explicit  Sant när användaren godkänt begäran; då
     *                          prövas inte aktiviteten.
     */
    public function handle(TrustedContactRequest $request, bool $explicit = false): string
    {
        // Id:na läses FÖRE transaktionen. Under MariaDB:s REPEATABLE READ
        // fastställer den första icke-låsande läsningen inne i transaktionen
        // dess ögonblicksbild. Stod den före låsen skulle omfånget, ägaren och
        // aktiviteten läsas som de såg ut innan en väntan på kontolåset — och
        // en container ägaren just tagit bort ur omfånget kunde överlåtas.
        // Samma fälla kommenteras i
        // App\Actions\OwnershipTransfer\AcceptOwnershipTransfer.
        $contactId = (int) TrustedContactRequest::query()
            ->whereKey($request->getKey())
            ->firstOrFail()
            ->trusted_contact_id;

        $accountId = (int) TrustedContact::query()
            ->whereKey($contactId)
            ->firstOrFail()
            ->account_id;

        try {
            $outcome = DB::transaction(fn (): string => $this->run($request, $contactId, $accountId, $explicit));
        } catch (ApiException $exception) {
            if (str_starts_with($exception->errorCode(), 'quota.')) {
                $this->markBlocked($request);

                return self::OUTCOME_BLOCKED_BY_QUOTA;
            }

            // Transaktionen har rullats tillbaka, så raden står kvar i den
            // status den hade. Inget Log::error: hindret är väntat.
            if (in_array($exception->errorCode(), self::HELD_CODES, true)) {
                $this->releaseBlocked($request);

                return self::OUTCOME_HELD;
            }

            throw $exception;
        }

        // Verkställigheten är klar och committad. Kontakten får beskedet
        // efter transaktionen — ett mejl som hann gå för en rad som rullats
        // tillbaka vore ett besked om något som inte hände.
        if ($outcome === self::OUTCOME_EXECUTED) {
            $this->notifyExecuted($request);
        }

        return $outcome;
    }

    private function run(TrustedContactRequest $request, int $contactId, int $accountId, bool $explicit): string
    {
        // Lås i ordningen account → trusted_contact →
        // trusted_contact_request. Ordningen är grannarnas:
        // UpdateTrustedContact låser kontot före kontakten, och
        // RevokeTrustedContact uppdaterar kontakten före begäran. Låste vi
        // begäran först kunde en samtidig återkallelse och det här jobbet
        // bilda en cykel (begäran → kontakt mot kontakt → begäran) och
        // MariaDB döda den ena. Den första läsningen här inne ska vara den
        // låsande, se handle().
        $account = Account::query()
            ->whereKey($accountId)
            ->lockForUpdate()
            ->firstOrFail();

        $contact = TrustedContact::query()
            ->whereKey($contactId)
            ->lockForUpdate()
            ->firstOrFail();

        // Statusen prövas först nu, under låset: en rad som besvarats eller
        // avbrutits medan vi väntade på låsen ska inte verkställas.
        $locked = TrustedContactRequest::query()
            ->whereKey($request->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        $allowed = $explicit
            ? [
                TrustedContactRequest::STATUS_PENDING,
                TrustedContactRequest::STATUS_AWAITING_APPROVAL,
                TrustedContactRequest::STATUS_APPROVED,
                TrustedContactRequest::STATUS_BLOCKED_BY_QUOTA,
            ]
            : [
                TrustedContactRequest::STATUS_PENDING,
                TrustedContactRequest::STATUS_APPROVED,
                TrustedContactRequest::STATUS_BLOCKED_BY_QUOTA,
            ];

        if (! in_array($locked->status, $allowed, true)) {
            return self::OUTCOME_SKIPPED;
        }

        if ($contact->accepted_at === null || $contact->revoked_at !== null) {
            $locked->status = TrustedContactRequest::STATUS_CANCELLED;
            $locked->save();

            return self::OUTCOME_SKIPPED;
        }

        // § 4: har användaren varit aktiv efter begäran? Frågan gäller varje
        // väg utan ett uttryckligt svar — också ett nytt försök sedan kvoten
        // strypt begäran, som inte är användarens ja. Ett uttryckligt
        // godkännande är svaret.
        if (! $explicit && in_array($locked->status, [
            TrustedContactRequest::STATUS_PENDING,
            TrustedContactRequest::STATUS_BLOCKED_BY_QUOTA,
        ], true)) {
            $lastActive = $this->ownerActivity($account);

            // Strypningen gör värdet upp till ett dygn för gammalt, se
            // ACTIVITY_RESOLUTION_HOURS.
            $threshold = $locked->requested_at->copy()->subHours(self::ACTIVITY_RESOLUTION_HOURS);

            if ($lastActive !== null && $lastActive->gt($threshold)) {
                $locked->status = TrustedContactRequest::STATUS_AWAITING_APPROVAL;
                $locked->save();

                return self::OUTCOME_AWAITING_APPROVAL;
            }
        }

        // § 8: en öppen invändning i något av kontots öppna dödsboärenden
        // stoppar verkställigheten. Raden låses av anropet.
        if (EstateRequirements::hasOpenObjection($account)) {
            return self::OUTCOME_OBJECTION;
        }

        $contactUser = User::query()->find($contact->contact_user_id);

        if ($contactUser === null) {
            return $this->markUnavailable($locked);
        }

        $containers = $contact->containersInScope()
            ->filter(fn (Container $container): bool => (int) $container->account_id === (int) $account->id)
            ->values();

        if ($containers->isEmpty()) {
            return $this->markUnavailable($locked);
        }

        if ($contact->permission === TrustedContact::PERMISSION_TRANSFER) {
            $toAccount = RequestAccountExport::personalAccountFor($contactUser);

            if ($toAccount === null || (int) $toAccount->getKey() === (int) $account->getKey()) {
                return $this->markUnavailable($locked);
            }

            // Ett konto med bekräftat dödsfall kan inte logga in, bytet kan
            // inte ångras och containern skulle sedan raderas med det kontots
            // tak ([[ADR-0112 Konto efter dödsfall]] § 9). Samma nej som i
            // App\Actions\Estate\TransferEstateContainer.
            if ($toAccount->isDeceasedConfirmed()) {
                return $this->markUnavailable($locked);
            }

            $this->transferContainers($account, $toAccount, $containers);
        } else {
            $owner = $this->ownerOf($account);

            if ($owner === null) {
                return $this->markUnavailable($locked);
            }

            $this->grantRead($contactUser, $owner, $containers);
        }

        $locked->status = TrustedContactRequest::STATUS_EXECUTED;
        $locked->executed_at = now();
        $locked->save();

        $this->recordSecurityEvent->handle(
            action: SecurityLog::ACTION_TRUSTED_CONTACT_EXECUTED,
            account: $account,
            user: $contactUser,
            meta: [
                'trusted_contact' => $contact->ulid,
                'request' => $locked->ulid,
                'permission' => $contact->permission,
                'containers' => $containers->pluck('ulid')->values()->all(),
            ],
        );

        return self::OUTCOME_EXECUTED;
    }

    /**
     * Ägarbytet, container för container, genom samma action som ett vanligt
     * ägarbyte. Ett väntande ägarbyte på containern återkallas först — annars
     * kunde det accepteras efter det här bytet och flytta containern tillbaka.
     *
     * @param  Collection<int, Container>  $containers
     */
    private function transferContainers(Account $fromAccount, Account $toAccount, Collection $containers): void
    {
        foreach ($containers as $container) {
            OwnershipTransfer::query()
                ->where('container_id', $container->getKey())
                ->where('status', 'pending')
                ->update(['status' => 'revoked']);

            $transfer = new OwnershipTransfer;
            $transfer->container_id = $container->getKey();
            $transfer->from_account_id = $fromAccount->getKey();
            $transfer->to_account_id = $toAccount->getKey();
            $transfer->to_email = null;
            $transfer->excluded_item_ids = [];
            $transfer->retain_access_level = null;
            $transfer->status = 'pending';
            $transfer->grants_bonus = false;
            $transfer->initiated_by_user_id = null;
            $transfer->save();

            $this->acceptTransfer->handle($transfer, $toAccount, self::VIA);
        }
    }

    /**
     * Läsrätten, en `container_access` per container som ännu inte har en
     * giltig CONTAINERBRED rad för personen. En itemgrant (ADR-0028) eller en
     * tidsbegränsad rad ger inte den läsrätt begäran gäller, så frågan
     * filtrerar på `item_id` och `expires_at` — annars kunde begäran bli
     * `executed` utan att någon containerbred rätt skapats. `guest` är
     * presentationsslaget: kontakten är inte medlem i kontot, och nivån
     * `read` är det som avgör behörigheten.
     *
     * @param  Collection<int, Container>  $containers
     */
    private function grantRead(User $contactUser, User $owner, Collection $containers): void
    {
        foreach ($containers as $container) {
            $exists = ContainerAccess::query()
                ->where('container_id', $container->getKey())
                ->where('grantee_type', 'user')
                ->where('grantee_id', $contactUser->getKey())
                // Containerbred och utan utgång: en itemgrant och en
                // tidsbegränsad rad är inte den rätt begäran gäller.
                ->whereNull('item_id')
                ->whereNull('expires_at')
                ->valid()
                ->exists();

            if ($exists) {
                continue;
            }

            $access = new ContainerAccess;
            $access->container_id = $container->getKey();
            $access->grantee_type = 'user';
            $access->grantee_id = $contactUser->getKey();
            $access->level = 'read';
            $access->kind = 'guest';
            $access->expires_at = null;
            $access->granted_by_user_id = $owner->getKey();
            $access->save();
        }
    }

    /**
     * Ägarens senaste aktivitet — samma mått som livscykeln använder, läst på
     * personen i stället för på kontot: `account` har ingen egen kolumn.
     * Attributet läses med `getAttribute()` av samma skäl som i
     * App\Actions\User\RecordActivity.
     */
    private function ownerActivity(Account $account): ?Carbon
    {
        $lastActiveAt = $this->ownerOf($account)?->getAttribute('last_active_at');

        return $lastActiveAt instanceof Carbon ? $lastActiveAt : null;
    }

    private function ownerOf(Account $account): ?User
    {
        return $account->users()
            ->wherePivot('role', 'owner')
            ->orderBy('user.id')
            ->first();
    }

    /**
     * Beskedet till kontakten att begäran verkställdes. Skickas efter
     * transaktionen, se handle().
     */
    private function notifyExecuted(TrustedContactRequest $request): void
    {
        $contact = TrustedContact::query()->with(['account', 'contactUser'])->find($request->trusted_contact_id);

        $contact?->contactUser?->notify(new TrustedContactRequestDecidedNotification(
            TrustedContactRequestDecidedNotification::EXECUTED,
            $contact->account->name,
            $contact->permission,
        ));
    }

    /**
     * Begäran kan inte verkställas och kan inte bli det av att tiden går —
     * mottagaren, containrarna eller ett målkonto saknas. Raden stängs i
     * stället för att ligga kvar som `approved` och prövas varje dag utan att
     * något händer: en öppen rad blockerar nya begäranden, och kontakten kan
     * göra en ny när hindret är borta.
     */
    private function markUnavailable(TrustedContactRequest $request): string
    {
        $request->status = TrustedContactRequest::STATUS_CANCELLED;
        $request->save();

        return self::OUTCOME_UNAVAILABLE;
    }

    /**
     * Efter en kvotnekad verkställighet. Transaktionen har redan rullats
     * tillbaka, så statusen skrivs i en ny och begäran står kvar som öppen:
     * kontakten kan frigöra utrymme och försöka igen.
     */
    private function markBlocked(TrustedContactRequest $request): void
    {
        TrustedContactRequest::query()
            ->whereKey($request->getKey())
            ->whereIn('status', [
                TrustedContactRequest::STATUS_PENDING,
                TrustedContactRequest::STATUS_APPROVED,
                TrustedContactRequest::STATUS_AWAITING_APPROVAL,
                TrustedContactRequest::STATUS_BLOCKED_BY_QUOTA,
            ])
            ->update([
                'status' => TrustedContactRequest::STATUS_BLOCKED_BY_QUOTA,
                'updated_at' => now(),
            ]);
    }

    /**
     * Efter ett hinder ur HELD_CODES på en rad som stod som `blocked_by_quota`.
     * Jobbet prövar bara `pending` och `approved`, så raden flyttas dit —
     * `approved` när användaren har svarat (`decided_at`), annars `pending`
     * (aktivitetsprövningen gäller då som vanligt). `due_at` har redan
     * passerat för en rad som kommit så långt. Transaktionen har rullats
     * tillbaka, så uppdateringen görs i en ny och bara om raden fortfarande
     * är `blocked_by_quota`.
     */
    private function releaseBlocked(TrustedContactRequest $request): void
    {
        $row = TrustedContactRequest::query()->whereKey($request->getKey())->first();

        if ($row === null || $row->status !== TrustedContactRequest::STATUS_BLOCKED_BY_QUOTA) {
            return;
        }

        TrustedContactRequest::query()
            ->whereKey($row->getKey())
            ->where('status', TrustedContactRequest::STATUS_BLOCKED_BY_QUOTA)
            ->update([
                'status' => $row->decided_at !== null
                    ? TrustedContactRequest::STATUS_APPROVED
                    : TrustedContactRequest::STATUS_PENDING,
                'updated_at' => now(),
            ]);
    }
}
