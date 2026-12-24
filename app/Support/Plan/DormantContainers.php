<?php

namespace App\Support\Plan;

use App\Models\Account;
use App\Models\Container;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Vilka containrar som vilar — den enda platsen som formulerar regeln, se
 * [[ADR-0138 Vilande containrar]] § 1, 2 och 6. Vilan räknas fram och lagras
 * inte: planen löper ut med klockan utan att någon rad ändras, och en ny plan
 * väcker allt direkt.
 *
 * **Regeln, per ägarkonto.** Gränsen är `planLimit('containers')` på kontots
 * `currentPlan()`; `null` betyder att inget vilar. Bara levande containrar
 * räknas och en inbox räknas aldrig och vilar aldrig. Är antalet högst
 * gränsen vilar inget. Annars är den valda containern aktiv
 * (`account.active_container_id`, om den tillhör kontot och lever), och
 * återstående platser fylls med de äldsta (`created_at`, sedan `id`).
 *
 * **Ägarens plan avgör, för alla** (§ 6): `idsForUser()` prövar varje
 * container mot SITT ägarkonto, inte mot mottagarens plan.
 *
 * **Räknas på containerraderna** och inte på `usage_counter`, som kan ligga
 * fel fram till nattens avstämning. Frågorna är konstanta: en för ägarkontona
 * (med planerna inladdade), en för containrarna — aldrig en per container.
 *
 * **Minnet gäller en request.** Svaret sparas bara medan en HTTP-rutt körs
 * och bara för just den requesten; i konsol, jobb och prov räknas det om varje
 * gång. `flush()` tömmer det, till exempel efter ett val.
 */
final class DormantContainers
{
    /** @var array<int, list<int>> */
    private static array $memo = [];

    private static ?Request $memoFor = null;

    public function isDormant(Container $container): bool
    {
        if ($container->isInbox() || $container->trashed()) {
            return false;
        }

        return in_array($container->id, $this->forAccountIds([(int) $container->account_id])[(int) $container->account_id] ?? [], true);
    }

    /**
     * @return list<int>
     */
    public function idsForAccount(Account $account): array
    {
        return $this->compute([$account])[$account->id] ?? [];
    }

    /**
     * Vilande containrar bland alla som användaren når, också delade.
     *
     * @return list<int>
     */
    public function idsForUser(User $user): array
    {
        $accountIds = $user->accounts()->pluck('account.id')->map(fn ($id): int => (int) $id)->all();

        $reachable = Container::query()
            ->accessibleBy($user, $accountIds, true)
            ->listable()
            ->get(['container.id', 'container.account_id']);

        $owners = $this->forAccountIds($reachable->pluck('account_id')->map(fn ($id): int => (int) $id)->unique()->values()->all());

        $dormant = [];

        foreach ($reachable as $container) {
            if (in_array((int) $container->id, $owners[(int) $container->account_id] ?? [], true)) {
                $dormant[] = (int) $container->id;
            }
        }

        return $dormant;
    }

    public static function flush(): void
    {
        self::$memo = [];
        self::$memoFor = null;
    }

    /**
     * @param  list<int>  $accountIds
     * @return array<int, list<int>> vilande container-id per konto-id
     */
    private function forAccountIds(array $accountIds): array
    {
        $memoize = $this->memoizing();
        $result = [];
        $missing = [];

        foreach ($accountIds as $id) {
            if ($memoize && isset(self::$memo[$id])) {
                $result[$id] = self::$memo[$id];
            } else {
                $missing[] = $id;
            }
        }

        if ($missing !== []) {
            $accounts = Account::query()
                ->whereIn('id', $missing)
                ->with(['subscription.plan', 'familyMembership.payer.subscription.plan'])
                ->get();

            foreach ($this->compute($accounts->all()) as $id => $ids) {
                $result[$id] = $ids;
            }
        }

        return $result;
    }

    /**
     * @param  list<Account>  $accounts
     * @return array<int, list<int>>
     */
    private function compute(array $accounts): array
    {
        $result = [];
        $over = [];

        foreach ($accounts as $account) {
            $limit = $account->planLimit('containers');

            $result[$account->id] = [];

            if (is_int($limit)) {
                $over[$account->id] = $limit;
            }
        }

        if ($over !== []) {
            $rows = Container::query()
                ->whereIn('account_id', array_keys($over))
                ->whereNull('inbox_user_id')
                ->orderBy('created_at')
                ->orderBy('id')
                ->get(['id', 'account_id']);

            $byAccount = [];

            foreach ($rows as $row) {
                $byAccount[(int) $row->account_id][] = (int) $row->id;
            }

            $chosen = [];

            foreach ($accounts as $account) {
                $chosen[$account->id] = $account->active_container_id === null ? null : (int) $account->active_container_id;
            }

            foreach ($byAccount as $accountId => $ids) {
                $result[$accountId] = $this->dormantAmong($ids, $over[$accountId], $chosen[$accountId] ?? null);
            }
        }

        if ($this->memoizing()) {
            foreach ($result as $id => $ids) {
                self::$memo[$id] = $ids;
            }
        }

        return $result;
    }

    /**
     * @param  list<int>  $ids  levande containrar, äldst först
     * @return list<int>
     */
    private function dormantAmong(array $ids, int $limit, ?int $chosen): array
    {
        if (count($ids) <= $limit) {
            return [];
        }

        $active = [];

        if ($chosen !== null && $limit > 0 && in_array($chosen, $ids, true)) {
            $active[] = $chosen;
        }

        foreach ($ids as $id) {
            if (count($active) >= $limit) {
                break;
            }

            if (! in_array($id, $active, true)) {
                $active[] = $id;
            }
        }

        return array_values(array_diff($ids, $active));
    }

    /**
     * Minnet gäller bara en pågående HTTP-rutt, och bara för den requesten.
     */
    private function memoizing(): bool
    {
        $request = request();

        if ($request->route() === null) {
            return false;
        }

        if (self::$memoFor !== $request) {
            self::$memo = [];
            self::$memoFor = $request;
        }

        return true;
    }
}
