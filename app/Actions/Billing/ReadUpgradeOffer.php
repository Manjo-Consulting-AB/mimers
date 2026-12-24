<?php

namespace App\Actions\Billing;

use App\Models\Account;
use App\Models\FamilyMember;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Paddle\PaddleConfig;
use App\Support\Plan\FounderPrice;
use App\Support\Plan\PlanSummary;
use Illuminate\Support\Number;

/**
 * Avsnittet *Upgrade* på plansidan — [[ADR-0139 Betalningen genom Paddle]]
 * § Köpet. Svarar `null` när köpet inte ska synas: betalningen är av,
 * användaren får inte betala, kontot är medlem i någon annans familj eller
 * har redan ett gällande betalt abonnemang.
 *
 * Alla belopp och gränser formuleras här; vyn räknar ingenting.
 */
class ReadUpgradeOffer
{
    /** Planerna som går att köpa, i visningsordning. */
    public const PLAN_CODES = ['pro', 'pro_plus'];

    public function __construct(private readonly PlanSummary $summary) {}

    /**
     * Får kontot köpa något alls? Delas med köpet själv, så att ett köp som
     * sidan inte hade visat också nekas.
     */
    public function canPurchase(User $user, Account $account): bool
    {
        if (! PaddleConfig::enabled()) {
            return false;
        }

        if (! $user->can('manageBilling', $account)) {
            return false;
        }

        if (FamilyMember::query()->where('account_id', $account->id)->exists()) {
            return false;
        }

        $subscription = $account->subscription;

        return ! ($subscription !== null && $subscription->source === 'paid' && $subscription->isCurrent());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function handle(User $user, Account $account, ?string $discount): ?array
    {
        if (! $this->canPurchase($user, $account)) {
            return null;
        }

        $founder = FounderPrice::appliesTo($account);
        $locale = app()->getLocale();
        $plans = [];

        foreach ($this->summary->plans(true) as $plan) {
            if (! in_array($plan['code'], self::PLAN_CODES, true)) {
                continue;
            }

            $founderPrice = $founder ? $plan['founder_price'] : null;

            $plans[] = [
                'code' => $plan['code'],
                'price' => $this->money($plan['price'], $locale),
                'founderPrice' => $founderPrice === null ? null : $this->money($founderPrice, $locale),
                'highlights' => $this->highlights($plan['limits']),
            ];
        }

        return [
            'plans' => $plans,
            'replaces' => $this->replaces($account->subscription),
            'discount' => $discount,
            'clientToken' => (string) config('paddle.client_token'),
            'environment' => PaddleConfig::environment(),
            'locale' => $locale,
        ];
    }

    /**
     * Pro från en kod eller ett ägarbyte: planen och dagen den tar slut.
     *
     * @return array{plan: string, until: string, untilLabel: string}|null
     */
    private function replaces(?Subscription $subscription): ?array
    {
        if ($subscription === null || $subscription->source === 'paid' || ! $subscription->isCurrent()) {
            return null;
        }

        $code = $subscription->plan?->code;

        if (! is_string($code) || $code === 'free') {
            return null;
        }

        return [
            'plan' => $code,
            'until' => $subscription->current_period_end->toDateString(),
            'untilLabel' => $subscription->current_period_end->copy()->locale(app()->getLocale())->isoFormat('LL'),
        ];
    }

    /**
     * @param  array{amount: int, currency: string}  $price
     */
    private function money(array $price, string $locale): string
    {
        return (string) Number::currency($price['amount'] / 100, $price['currency'], $locale);
    }

    /**
     * De viktigaste skillnaderna, färdigformulerade: rubrikens nyckel under
     * `plan.limits` och värdet.
     *
     * @param  array<string, int|bool|null>  $limits
     * @return list<array{key: string, value: string}>
     */
    private function highlights(array $limits): array
    {
        $rows = [];

        $storage = $limits['storage_bytes'] ?? null;
        $rows[] = [
            'key' => 'storage_bytes',
            'value' => is_int($storage) ? Number::fileSize($storage) : (string) trans('ui.plan.unlimited'),
        ];

        $containers = $limits['containers'] ?? null;
        $rows[] = [
            'key' => 'containers',
            'value' => is_int($containers) ? (string) $containers : (string) trans('ui.plan.unlimited'),
        ];

        $versions = $limits['versioning_max_versions'] ?? null;

        if (is_int($versions)) {
            $rows[] = ['key' => 'versioning_max_versions', 'value' => (string) trans('ui.plan.limits.per_item', ['count' => $versions])];
        }

        $family = $limits['family_members'] ?? null;

        if (is_int($family) && $family > 0) {
            $rows[] = ['key' => 'family_members', 'value' => (string) trans('ui.plan.limits.family_people', ['count' => $family])];
        }

        $factor = $limits['mcp_rate_factor'] ?? null;

        if (is_int($factor) && $factor > 1) {
            $rows[] = ['key' => 'mcp_rate_factor', 'value' => (string) trans('ui.plan.limits.times_standard', ['factor' => $factor])];
        }

        return $rows;
    }
}
