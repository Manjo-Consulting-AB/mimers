<?php

namespace App\Actions\Family;

use App\Actions\Plan\ReadPlanUsage;
use App\Models\Account;
use App\Models\FamilyInvitation;
use App\Models\UsageCounter;
use App\Support\Plan\FamilyPool;
use Illuminate\Support\Number;

/**
 * Underlaget till familjeavsnittet på plansidan — se [[ADR-0128 Pro+ Familj]]
 * och [[ADR-0135 Inställningarnas indelning]] § 2 (issue 862).
 *
 * Bygget flyttades hit ur Settings\FamilyController (issue 796). Avsnittet har
 * tre lägen, och servern väljer: betalaren är kontot vars egen plan har
 * `family_members` över 0, medlemmen är kontot som `FamilyPool::billingAccount()`
 * pekar mot en annan betalare för, och alla andra får `none`.
 *
 * **Siffrorna räknas inte här.** Pottens förbrukning och de färdigformaterade
 * bytena kommer ur ReadPlanUsage, familjens konton och taket ur FamilyPool.
 * En medlem får aldrig någon annans namn, e-postadress eller förbrukning.
 */
final class ReadFamilyView
{
    /**
     * Byte i takvalen — samma lista för en medlems tak och en ny inbjudans.
     *
     * @var list<int>
     */
    private const CAP_OPTION_BYTES = [
        1024 ** 3,
        5 * 1024 ** 3,
        10 * 1024 ** 3,
        25 * 1024 ** 3,
    ];

    public function __construct(
        private readonly ReadPlanUsage $readPlanUsage,
        private readonly FamilyPool $pool,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Account $account): array
    {
        $plan = $account->currentPlan();
        $familyMembersLimit = $plan->planLimit('family_members');
        $storageLimit = $plan->planLimit('storage_bytes');

        $limits = [
            'family_members' => is_int($familyMembersLimit) ? $familyMembersLimit : 0,
            'storage_bytes' => is_int($storageLimit) ? $storageLimit : null,
        ];

        $billingAccount = $this->pool->billingAccount($account);

        if (! $billingAccount->is($account)) {
            return $this->memberView($account, $billingAccount, $limits);
        }

        $ownFamilyLimit = $account->ownPlan()->planLimit('family_members');

        if (! is_int($ownFamilyLimit) || $ownFamilyLimit <= 0) {
            return [
                'view' => 'none',
                'limits' => $limits,
            ];
        }

        return $this->payerView($account, $limits);
    }

    /**
     * @param  array{family_members: int, storage_bytes: int|null}  $limits
     * @return array<string, mixed>
     */
    private function payerView(Account $account, array $limits): array
    {
        $storage = $this->readPlanUsage->handle($account)['usage']['storage'];

        $memberRows = $account->familyMembers()
            ->with('account')
            ->orderBy('id')
            ->get();

        $payerUsed = UsageCounter::usedBytes((int) $account->id);

        $members = [];
        $people = [[
            'key' => 'payer',
            'name' => $account->name,
            'usedBytes' => $payerUsed,
            'usedLabel' => Number::fileSize($payerUsed),
        ]];

        foreach ($memberRows as $row) {
            $memberAccount = $row->account;
            $used = UsageCounter::usedBytes((int) $memberAccount->id);
            $cap = $row->storage_cap_bytes === null ? null : (int) $row->storage_cap_bytes;

            $members[] = [
                'ulid' => $row->ulid,
                'name' => $memberAccount->name,
                'email' => $this->ownerEmail($memberAccount),
                'usedBytes' => $used,
                'usedLabel' => Number::fileSize($used),
                'capBytes' => $cap,
                'capLabel' => $cap === null ? null : Number::fileSize($cap),
            ];

            $people[] = [
                'key' => $row->ulid,
                'name' => $memberAccount->name,
                'usedBytes' => $used,
                'usedLabel' => Number::fileSize($used),
            ];
        }

        // Andelen av DET ANVÄNDA utrymmet, så att staplarna alltid fyller
        // pottens fyllda del även när potten är överfylld.
        $poolUsed = (int) $storage['usedBytes'];

        $people = array_map(static function (array $person) use ($poolUsed): array {
            $person['sharePercent'] = $poolUsed > 0
                ? round($person['usedBytes'] / $poolUsed * 100, 2)
                : 0;

            return $person;
        }, $people);

        $invitations = FamilyInvitation::query()
            ->where('payer_account_id', $account->id)
            ->outstanding()
            ->orderBy('expires_at')
            ->orderBy('id')
            ->get()
            ->map(static fn (FamilyInvitation $invitation): array => [
                'ulid' => $invitation->ulid,
                'email' => $invitation->email,
                'expiresAt' => $invitation->expires_at->toIso8601String(),
                'capBytes' => $invitation->storage_cap_bytes,
                'capLabel' => $invitation->storage_cap_bytes === null
                    ? null
                    : Number::fileSize($invitation->storage_cap_bytes),
            ])
            ->all();

        return [
            'view' => 'payer',
            'limits' => $limits,
            'pool' => [
                'usedBytes' => $poolUsed,
                'limitBytes' => $storage['limitBytes'],
                'usedLabel' => $storage['usedLabel'],
                'limitLabel' => $storage['limitLabel'],
                'percent' => $storage['percent'],
                'people' => $people,
            ],
            'members' => $members,
            'invitations' => $invitations,
            'capOptions' => $this->capOptions(),
        ];
    }

    /**
     * @param  array{family_members: int, storage_bytes: int|null}  $limits
     * @return array<string, mixed>
     */
    private function memberView(Account $account, Account $payer, array $limits): array
    {
        $storage = $this->readPlanUsage->handle($account)['usage']['storage'];
        $cap = $this->pool->memberCapBytes($account);

        return [
            'view' => 'member',
            'limits' => $limits,
            'pool' => [
                'usedBytes' => $storage['usedBytes'],
                'limitBytes' => $storage['limitBytes'],
                'usedLabel' => $storage['usedLabel'],
                'limitLabel' => $storage['limitLabel'],
                'percent' => $storage['percent'],
            ],
            'payer' => [
                'name' => $payer->name,
            ],
            'cap' => $cap === null ? null : [
                'bytes' => $cap,
                'label' => Number::fileSize($cap),
                'usedLabel' => Number::fileSize((int) ($storage['memberUsedBytes'] ?? 0)),
            ],
        ];
    }

    /**
     * Den e-postadress betalaren ser för en medlem: ägarens, och annars
     * kontots första användare.
     */
    private function ownerEmail(Account $account): string
    {
        $owner = $account->users()
            ->wherePivot('role', 'owner')
            ->orderBy('user.id')
            ->first()
            ?? $account->users()->orderBy('user.id')->first();

        return $owner === null ? '' : $owner->email;
    }

    /**
     * @return list<array{value: int|null, label: string}>
     */
    private function capOptions(): array
    {
        $options = [[
            'value' => null,
            'label' => (string) trans('ui.family.cap.none'),
        ]];

        foreach (self::CAP_OPTION_BYTES as $bytes) {
            $options[] = [
                'value' => $bytes,
                'label' => Number::fileSize($bytes),
            ];
        }

        return $options;
    }
}
