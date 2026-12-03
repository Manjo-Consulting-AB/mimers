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
 * **Aktivitet stoppar automatiken, inte ett uttryckligt svar.** En `pending`
 * begäran som jobbet plockar när `due_at` passerats verkställs bara om
 * användarens `last_active_at` inte är senare än `requested_at`. Har hon varit
 * aktiv går begäran till `awaiting_approval` i stället. Ett godkännande från
 * säkerhetssidan eller mejlet (`$explicit = true`) hoppar över den
 * prövningen — det är svaret prövningen väntade på.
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
 * Allt annat rullar tillbaka och lämnar begäran orörd — ett fel som inte är
 * en kvot ska inte se ut som en kvot.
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
        try {
            $outcome = DB::transaction(fn (): string => $this->run($request, $explicit));
        } catch (ApiException $exception) {
            if (str_starts_with($exception->errorCode(), 'quota.')) {
                $this->markBlocked($request);

                return self::OUTCOME_BLOCKED_BY_QUOTA;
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

    private function run(TrustedContactRequest $request, bool $explicit): string
    {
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
            ];

        if (! in_array($locked->status, $allowed, true)) {
            return self::OUTCOME_SKIPPED;
        }

        $contact = TrustedContact::query()
            ->whereKey($locked->trusted_contact_id)
            ->lockForUpdate()
            ->firstOrFail();

        if ($contact->accepted_at === null || $contact->revoked_at !== null) {
            $locked->status = TrustedContactRequest::STATUS_CANCELLED;
            $locked->save();

            return self::OUTCOME_SKIPPED;
        }

        $account = Account::query()
            ->whereKey($contact->account_id)
            ->lockForUpdate()
            ->firstOrFail();

        // § 4: har användaren varit aktiv efter begäran? Frågan gäller bara
        // den automatiska vägen. Ett uttryckligt godkännande är svaret.
        if (! $explicit && $locked->status === TrustedContactRequest::STATUS_PENDING) {
            $lastActive = $this->ownerActivity($account);

            if ($lastActive !== null && $lastActive->gt($locked->requested_at)) {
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
            return self::OUTCOME_UNAVAILABLE;
        }

        $containers = $contact->containersInScope()
            ->filter(fn (Container $container): bool => (int) $container->account_id === (int) $account->id)
            ->values();

        if ($containers->isEmpty()) {
            return self::OUTCOME_UNAVAILABLE;
        }

        if ($contact->permission === TrustedContact::PERMISSION_TRANSFER) {
            $toAccount = RequestAccountExport::personalAccountFor($contactUser);

            if ($toAccount === null || (int) $toAccount->getKey() === (int) $account->getKey()) {
                return self::OUTCOME_UNAVAILABLE;
            }

            $this->transferContainers($account, $toAccount, $containers);
        } else {
            $owner = $this->ownerOf($account);

            if ($owner === null) {
                return self::OUTCOME_UNAVAILABLE;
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
     * giltig rad för personen. `guest` är presentationsslaget: kontakten är
     * inte medlem i kontot, och nivån `read` är det som avgör behörigheten.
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
        ));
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
}
