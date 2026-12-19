<?php

namespace App\Actions\Family;

use App\Actions\Notification\CreateNotification;
use App\Actions\Plan\StartDowngrade;
use App\Actions\Security\RecordSecurityEvent;
use App\Models\Account;
use App\Models\FamilyMember;
use App\Models\Notification as NotificationModel;
use App\Models\SecurityLog;
use App\Models\UsageCounter;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Avslutar ett familjemedlemskap — det ENDA stället där en `family_member`-rad
 * tas bort. Se [[ADR-0128 Pro+ Familj]] § Utformat av Claude och
 * [[Planer och kvoter]] § family_member (issue 794).
 *
 * **Fyra skäl, en väg:** medlemmen lämnar (`left`), betalaren tar bort
 * (`removed`), betalarens plan upphör (`plan_ended`) och ett konto raderas
 * (`account_deleted`). Alla tar bort raden, skriver `family.member_left` i
 * säkerhetsloggen med skälet i `meta.reason`, och — utom vid
 * `account_deleted` — skapar notisen `family.membership_ended` till
 * medlemmen.
 *
 * **Därefter läses medlemmens `currentPlan()` om.** Raden är borta, så
 * planen är medlemmens EGEN. Ligger förbrukningen över den planens
 * `storage_bytes` anropas StartDowngrade med `over_quota`; ingenting raderas,
 * och den vanliga nedgraderingsfristen gäller.
 *
 * Raden låses med `lockForUpdate()` och en redan borttagen rad är en no-op,
 * så en omkörd nattlig körning (issue 795) inte skriver två loggrader eller
 * två notiser.
 */
class EndFamilyMembership
{
    /** Medlemmen lämnade själv. */
    public const REASON_LEFT = 'left';

    /** Betalaren tog bort medlemmen. */
    public const REASON_REMOVED = 'removed';

    /** Betalarens plan har inte längre familjemedlemmar. */
    public const REASON_PLAN_ENDED = 'plan_ended';

    /** Ett av kontona raderas. */
    public const REASON_ACCOUNT_DELETED = 'account_deleted';

    /** @var list<string> */
    public const REASONS = [
        self::REASON_LEFT,
        self::REASON_REMOVED,
        self::REASON_PLAN_ENDED,
        self::REASON_ACCOUNT_DELETED,
    ];

    public function __construct(
        private readonly RecordSecurityEvent $recordSecurityEvent,
        private readonly CreateNotification $createNotification,
        private readonly StartDowngrade $startDowngrade,
    ) {}

    /**
     * @throws InvalidArgumentException okänt skäl
     */
    public function handle(
        FamilyMember $member,
        string $reason,
        ?User $actor = null,
        ?string $ip = null,
        ?string $userAgent = null,
    ): void {
        if (! in_array($reason, self::REASONS, true)) {
            throw new InvalidArgumentException("Okänt familjeskäl [{$reason}].");
        }

        DB::transaction(function () use ($member, $reason, $actor, $ip, $userAgent): void {
            $row = FamilyMember::query()
                ->whereKey($member->getKey())
                ->lockForUpdate()
                ->first();

            if (! $row instanceof FamilyMember) {
                return;
            }

            $payer = Account::query()->find($row->payer_account_id);
            $memberAccount = Account::query()->find($row->account_id);

            $row->delete();

            $this->recordSecurityEvent->handle(
                action: SecurityLog::ACTION_FAMILY_MEMBER_LEFT,
                account: $payer,
                user: $actor,
                ip: $ip,
                userAgent: $userAgent,
                meta: [
                    'member' => $member->ulid,
                    'payer' => $payer?->ulid,
                    'reason' => $reason,
                ],
            );

            if ($reason !== self::REASON_ACCOUNT_DELETED && $memberAccount instanceof Account) {
                $this->notifyMember($memberAccount, $payer->name ?? '', $reason);
            }

            if (! $memberAccount instanceof Account) {
                return;
            }

            // Läs om kontot utan den gamla relationen i minnet: raden är
            // borta, så currentPlan() svarar med medlemmens egen plan.
            $freshAccount = Account::query()->find($memberAccount->getKey());

            if (! $freshAccount instanceof Account) {
                return;
            }

            $limit = $freshAccount->currentPlan()->planLimit('storage_bytes');

            if ($limit === null) {
                return;
            }

            $used = UsageCounter::usedBytes((int) $freshAccount->getKey());

            if ($used > $limit) {
                $this->startDowngrade->handle($freshAccount, 'over_quota');
            }
        });
    }

    private function notifyMember(Account $memberAccount, string $payerName, string $reason): void
    {
        $recipients = $memberAccount->users()
            ->wherePivotIn('role', ['owner', 'admin'])
            ->get();

        foreach ($recipients as $recipient) {
            $this->createNotification->handle(
                type: NotificationModel::TYPE_FAMILY_MEMBERSHIP_ENDED,
                account: $memberAccount,
                user: $recipient,
                payload: [
                    'account' => $payerName,
                    'reason' => $reason,
                ],
            );
        }
    }
}
