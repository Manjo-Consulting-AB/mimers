<?php

namespace App\Support\Plan;

use App\Models\Account;
use App\Models\FamilyMember;
use App\Models\UsageCounter;
use Illuminate\Support\Collection;

/**
 * Familjens pott och medlemmens tak — se [[ADR-0128 Pro+ Familj]] § Utformat
 * av Claude och [[Planer och kvoter]] § family_member.
 *
 * Ett konto är med i en familj när det har en `family_member`-rad där
 * `account_id` är kontot och betalarens egen plan har `family_members` över 0,
 * eller när det är betalaren och har medlemmar och samma planvillkor gäller.
 * En familj vars betalare inte längre har Pro+ är inte verksam: då gäller
 * kontots egen plan och kontots eget utrymme, precis som före medlemskapet.
 *
 * `accountIds()` svarar på vilka konton som hör till potten och
 * `usedBytes()` på summan av deras `usage_counter`. `memberCapBytes()` och
 * `billingAccount()` är familjens övriga svar till kvotprövningen och
 * kvotvarningarna; de läser samma upplösning som de två andra metoderna.
 *
 * Upplösningen memoiseras per instans och konto-id. En instans lever för ett
 * anrop eller en request — den ska inte delas mellan två olika beslut där
 * medlemskapet kan ha ändrats mellan dem.
 */
final class FamilyPool
{
    /**
     * Upplösta familjer per konto-id.
     *
     * @var array<int, array{payer: Account, ids: list<int>, isMember: bool, cap: int|null}|null>
     */
    private array $resolved = [];

    /**
     * Kontona vars `usage_counter` hör till potten: betalaren och alla
     * medlemmar om kontot är med i en verksam familj, annars kontots eget id.
     *
     * Betalaren står först och medlemmarna i stigande id-ordning.
     *
     * @return list<int>
     */
    public function accountIds(Account $account): array
    {
        $family = $this->resolve($account);

        return $family === null ? [(int) $account->id] : $family['ids'];
    }

    /**
     * Summan av `usage_counter` över kontona i potten, filer och text
     * tillsammans (UsageCounter::usedBytes()).
     *
     * Med `$lock` låses betalarens räknarrad först och därefter de övriga i
     * stigande id-ordning, så att två skrivningar i samma familj inte kan
     * dödlåsa varandra. För ett konto utan familj är själva summan exakt
     * dagens UsageCounter::usedBytes() — samma låsning på kontots rad. Med
     * förladdade relationer (de delade propsen) kostar upplösningen ingen
     * fråga; utan förladdning tillkommer en familjefråga.
     */
    public function usedBytes(Account $account, bool $lock): int
    {
        $family = $this->resolve($account);

        if ($family === null) {
            return UsageCounter::usedBytes((int) $account->id, $lock);
        }

        if (! $lock) {
            return (int) UsageCounter::query()
                ->whereIn('account_id', $family['ids'])
                ->selectRaw('COALESCE(SUM(storage_bytes), 0) + COALESCE(SUM(metadata_bytes), 0) as used')
                ->value('used');
        }

        $payerId = (int) $family['payer']->id;
        $others = array_values(array_filter(
            $family['ids'],
            static fn (int $id): bool => $id !== $payerId,
        ));
        sort($others);

        $used = 0;

        foreach ([$payerId, ...$others] as $id) {
            $used += UsageCounter::usedBytes($id, lock: true);
        }

        return $used;
    }

    /**
     * Medlemmens tak i byte, eller `null` när kontot inte är medlem i en
     * verksam familj eller familjen saknar tak för henne.
     */
    public function memberCapBytes(Account $account): ?int
    {
        $family = $this->resolve($account);

        if ($family === null || ! $family['isMember']) {
            return null;
        }

        return $family['cap'];
    }

    /**
     * Kontot som betalar familjen: betalaren för en medlem i en verksam
     * familj, annars kontot självt. Kvotvarningarna använder den för att
     * räkna på potten och varna betalaren.
     */
    public function billingAccount(Account $account): Account
    {
        $family = $this->resolve($account);

        return $family === null ? $account : $family['payer'];
    }

    /**
     * @return array{payer: Account, ids: list<int>, isMember: bool, cap: int|null}|null
     */
    private function resolve(Account $account): ?array
    {
        $id = (int) $account->id;

        if (array_key_exists($id, $this->resolved)) {
            return $this->resolved[$id];
        }

        return $this->resolved[$id] = $this->build($account);
    }

    /**
     * @return array{payer: Account, ids: list<int>, isMember: bool, cap: int|null}|null
     */
    private function build(Account $account): ?array
    {
        // Förladdade relationer (de delade propsen och kvotvarningarna):
        // inga egna frågor alls för ett konto utan familj.
        if ($account->relationLoaded('familyMembership')) {
            $membership = $account->getRelation('familyMembership');

            if ($membership !== null) {
                return $this->fromMembership($account, $membership);
            }

            if ($account->relationLoaded('familyMembers')) {
                /** @var Collection<int, FamilyMember> $rows */
                $rows = $account->getRelation('familyMembers');

                return $this->fromPayerRows($account, $rows);
            }

            return $this->fromPayerQuery($account);
        }

        // Utan förladdning: en enda fråga avgör både medlemskap och egna
        // medlemmar, så att ett konto utan familj inte kostar två frågor.
        $payerSubquery = FamilyMember::query()
            ->where('account_id', $account->id)
            ->select('payer_account_id');

        /** @var Collection<int, FamilyMember> $rows */
        $rows = FamilyMember::query()
            ->where('payer_account_id', $account->id)
            ->orWhereIn('payer_account_id', $payerSubquery)
            ->orderBy('account_id')
            ->get();

        if ($rows->isEmpty()) {
            return null;
        }

        $own = $rows->firstWhere('account_id', $account->id);

        if ($own instanceof FamilyMember) {
            return $this->fromMembership($account, $own, $rows);
        }

        return $this->fromPayerRows($account, $rows);
    }

    /**
     * Kontot är medlem enligt en `family_member`-rad.
     *
     * @param  Collection<int, FamilyMember>|null  $familyRows
     * @return array{payer: Account, ids: list<int>, isMember: bool, cap: int|null}|null
     */
    private function fromMembership(Account $account, FamilyMember $membership, ?Collection $familyRows = null): ?array
    {
        $payer = $membership->relationLoaded('payer')
            ? $membership->getRelation('payer')
            : $membership->payer;

        if (! $payer instanceof Account || ! $this->planAllowsFamily($payer)) {
            return null;
        }

        if ($familyRows === null) {
            $memberIds = $payer->relationLoaded('familyMembers')
                ? $payer->getRelation('familyMembers')->pluck('account_id')->map(static fn ($id): int => (int) $id)->all()
                : FamilyMember::query()
                    ->where('payer_account_id', $payer->id)
                    ->orderBy('account_id')
                    ->pluck('account_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();
        } else {
            $memberIds = $familyRows->pluck('account_id')->map(static fn ($id): int => (int) $id)->all();
        }

        sort($memberIds);

        return [
            'payer' => $payer,
            'ids' => array_values(array_unique([(int) $payer->id, ...$memberIds])),
            'isMember' => true,
            'cap' => $membership->storage_cap_bytes === null ? null : (int) $membership->storage_cap_bytes,
        ];
    }

    /**
     * Kontot är betalare enligt en mängd `family_member`-rader.
     *
     * @param  Collection<int, FamilyMember>  $rows
     * @return array{payer: Account, ids: list<int>, isMember: bool, cap: int|null}|null
     */
    private function fromPayerRows(Account $account, Collection $rows): ?array
    {
        if ($rows->isEmpty() || ! $this->planAllowsFamily($account)) {
            return null;
        }

        $memberIds = $rows->pluck('account_id')->map(static fn ($id): int => (int) $id)->all();
        sort($memberIds);

        return [
            'payer' => $account,
            'ids' => array_values(array_unique([(int) $account->id, ...$memberIds])),
            'isMember' => false,
            'cap' => null,
        ];
    }

    /**
     * @return array{payer: Account, ids: list<int>, isMember: bool, cap: int|null}|null
     */
    private function fromPayerQuery(Account $account): ?array
    {
        if (! $this->planAllowsFamily($account)) {
            return null;
        }

        /** @var Collection<int, FamilyMember> $rows */
        $rows = FamilyMember::query()
            ->where('payer_account_id', $account->id)
            ->orderBy('account_id')
            ->get();

        return $this->fromPayerRows($account, $rows);
    }

    /**
     * Har betalarens EGEN plan `family_members` över 0? Läses med ownPlan(),
     * aldrig currentPlan(), så att upplösningen inte går i ring.
     */
    private function planAllowsFamily(Account $payer): bool
    {
        $limit = $payer->ownPlan()->planLimit('family_members');

        return is_int($limit) && $limit > 0;
    }
}
