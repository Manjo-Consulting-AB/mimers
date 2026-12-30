<?php

namespace App\Actions\Billing;

use App\Models\Account;
use App\Models\FamilyMember;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Paddle\PaddleConfig;
use App\Support\Plan\FounderPrice;
use App\Support\Plan\PlanSummary;
use App\Support\Plan\PriceCurrency;
use Illuminate\Support\Number;

/**
 * Avsnittet *Upgrade* på plansidan — [[ADR-0139 Betalningen genom Paddle]]
 * § Köpet. Svarar `null` när köpet inte ska synas: betalningen är av,
 * användaren får inte betala, kontot är medlem i någon annans familj eller
 * har redan ett gällande betalt abonnemang.
 *
 * Alla belopp och gränser formuleras här; vyn räknar ingenting. Priserna
 * skickas i alla valutorna och vyn väljer ([[ADR-0141 Priser i kronor och
 * dollar]]). Rabatten frågas bara för `$currency`, och `discountCurrency` säger
 * vilken valuta svaret gäller.
 *
 * Rabattkoden är länkens, annars den sparade på kontot ([[ADR-0086 Pro, Pro+
 * och grundarpris]] § Tillägg 2026-12-30). En sparad kod som inte gäller tas
 * bort ur svaret utan meddelande.
 */
class ReadUpgradeOffer
{
    /** Planerna som går att köpa, i visningsordning. */
    public const PLAN_CODES = ['pro', 'pro_plus'];

    public function __construct(
        private readonly PlanSummary $summary,
        private readonly ReadDiscountedPrices $discountedPrices,
    ) {}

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
     * `$priceDiscount` är falskt när svaret inte ska visa några kort, och då
     * frågas Paddle inte om rabatten. `$discount` är koden i länken; utan den
     * gäller kontots sparade kod, som läses först när köpet syns.
     *
     * @return array<string, mixed>|null
     */
    public function handle(
        User $user,
        Account $account,
        ?string $discount,
        bool $priceDiscount = true,
        string $currency = PriceCurrency::DEFAULT,
    ): ?array {
        if (! $this->canPurchase($user, $account)) {
            return null;
        }

        $founder = FounderPrice::appliesTo($account);
        $locale = app()->getLocale();
        $plans = [];
        $regular = [];

        foreach ($this->summary->plans(true) as $plan) {
            if (! in_array($plan['code'], self::PLAN_CODES, true)) {
                continue;
            }

            $founderPrices = $founder ? $plan['founder_prices'] : null;

            $regular[$plan['code']] = ($founderPrices ?? $plan['prices'])[$currency];

            $plans[] = [
                'code' => $plan['code'],
                'price' => $this->allCurrencies($plan['prices'], $locale),
                'founderPrice' => $founderPrices === null ? null : $this->allCurrencies($founderPrices, $locale),
                'highlights' => $this->highlights($plan['limits']),
                'discounted' => null,
            ];
        }

        $saved = $discount === null;
        $discount ??= $account->discount_code;
        $discountUnknown = false;

        if ($discount !== null && $priceDiscount) {
            $prices = $this->discountedPrices->handle($discount, $founder, $regular, $currency);

            if ($prices !== null) {
                if ($prices['amounts'] === []) {
                    $discountUnknown = ! $saved;
                    $discount = $saved ? null : $discount;
                }

                foreach ($plans as $i => $plan) {
                    $line = $prices['amounts'][$plan['code']] ?? null;

                    if ($line !== null) {
                        $plans[$i]['discounted'] = [
                            'price' => $this->money(['amount' => $line['total'], 'currency' => $currency], $locale),
                            'size' => $this->discountSize($prices['discount'], $line['discount'], $currency, $locale),
                            'note' => $this->discountNote(
                                $prices['discount'],
                                $this->money(['amount' => $regular[$plan['code']], 'currency' => $currency], $locale),
                            ),
                        ];
                    }
                }
            }
        }

        return [
            'plans' => $plans,
            'replaces' => $this->replaces($account->subscription),
            'discount' => $discount,
            'discountUnknown' => $discountUnknown,
            'discountCurrency' => $currency,
            'currency_zones' => PriceCurrency::zones(),
            // Priset webbläsaren frågar Paddle om för att få valutan.
            'previewPriceId' => PaddleConfig::priceIdFor($founder ? 'pro_founder' : 'pro'),
            'clientToken' => (string) config('paddle.client_token'),
            'environment' => PaddleConfig::environment(),
            'locale' => $locale,
        ];
    }

    /**
     * Raden under det nedsatta priset: hur länge rabatten gäller och vad
     * planen kostar utan den.
     *
     * @param  array{code: string, recurs: bool, intervals: int|null, type: string|null, amount: string|null}  $discount
     */
    private function discountNote(array $discount, string $regularPrice): string
    {
        $key = match (true) {
            ! $discount['recurs'], $discount['intervals'] === 1 => 'discount_first',
            $discount['intervals'] !== null => 'discount_years',
            default => 'discount_always',
        };

        return (string) trans("ui.plan.upgrade.{$key}", [
            'code' => $discount['code'],
            'price' => $regularPrice,
            'count' => (string) $discount['intervals'],
        ]);
    }

    /**
     * Hur stor rabatten är: Paddles procentsats när den är ett heltal, annars
     * radens avdragna belopp, liksom för en rabatt på ett fast belopp. `null` när typen är okänd eller
     * procentsatsen inte går att läsa; någon procent räknas aldrig ur priserna.
     *
     * @param  array{type: string|null, amount: string|null}  $discount
     */
    private function discountSize(array $discount, int $deducted, string $currency, string $locale): ?string
    {
        $amount = $this->money(['amount' => $deducted, 'currency' => $currency], $locale);
        $percent = is_numeric($discount['amount']) ? (float) $discount['amount'] : null;

        $size = match ($discount['type']) {
            'percentage' => match (true) {
                $percent === null => null,
                floor($percent) === $percent => (string) Number::percentage($percent, locale: $locale),
                default => $amount,
            },
            'flat', 'flat_per_seat' => $amount,
            default => null,
        };

        return $size === null ? null : (string) trans('ui.plan.upgrade.discount_size', ['discount' => $size]);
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
     * @param  array<string, int>  $amounts  beloppet i minsta enhet per valuta
     * @return array<string, string>
     */
    private function allCurrencies(array $amounts, string $locale): array
    {
        $prices = [];

        foreach ($amounts as $currency => $amount) {
            $prices[$currency] = $this->money(['amount' => $amount, 'currency' => $currency], $locale);
        }

        return $prices;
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
