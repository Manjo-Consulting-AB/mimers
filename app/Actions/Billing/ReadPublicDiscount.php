<?php

namespace App\Actions\Billing;

use App\Support\Paddle\PaddleConfig;
use App\Support\Plan\PlanSummary;
use App\Support\Plan\PriceCurrency;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Vad en gäst med en sparad rabattkod ska se på de öppna sidorna —
 * [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-30 (2). Alla belopp
 * kommer från Paddle genom ReadDiscountedPrices; `then` är priset kortet annars
 * visar, alltså vad planen kostar därefter.
 *
 * Tre lägen: `active` med belopp per plan och valuta, `invalid` (koden gäller
 * inte) och `unknown` (Paddle svarade inte, betalningen är av, taket är nått,
 * eller rabatten återkommer mer än en gång). Koden står aldrig i svaret.
 *
 * Bara koden och landet når Paddle. IP-adressen används enbart till taket.
 */
class ReadPublicDiscount
{
    private const ANSWER_SECONDS = 600;

    private const UNKNOWN_SECONDS = 60;

    /** Nya uppslag per minut; ett svar ur cachen räknas inte. */
    private const PER_IP = 10;

    private const TOTAL = 60;

    public function __construct(
        private readonly ReadDiscountedPrices $prices,
        private readonly PlanSummary $summary,
    ) {}

    /**
     * @return array{state: 'active'|'invalid'|'unknown', plans?: array<string, array{name: string, prices: array<string, array{total: int, discount: int, then: int}>}>}
     */
    public function handle(string $code, string $ip): array
    {
        if (! PaddleConfig::enabled()) {
            return ['state' => 'unknown'];
        }

        $plans = array_values(array_filter(
            $this->summary->plans(),
            static fn (array $plan): bool => $plan['code'] !== 'free',
        ));

        // Grundarpriset frågas bara när varje betalt kort visar det.
        $founder = ! in_array(null, array_column($plans, 'founder_prices'), true);

        $key = implode(':', ['public-discount', PaddleConfig::environment(), $founder ? 'founder' : 'list', strtoupper($code)]);

        /** @var array{state: 'active'|'invalid'|'unknown', plans?: array<string, array{name: string, prices: array<string, array{total: int, discount: int, then: int}>}>}|null $cached */
        $cached = Cache::get($key);

        if ($cached !== null) {
            return $cached;
        }

        // IP-taket räknas först, så att en avvisad adress inte äter av det gemensamma.
        if (RateLimiter::hit('public-discount-ip:'.$ip) > self::PER_IP
            || RateLimiter::hit('public-discount-total') > self::TOTAL) {
            return ['state' => 'unknown'];
        }

        try {
            $answer = $this->ask($code, $founder, $plans);
        } catch (Throwable $e) {
            report($e);
            $answer = ['state' => 'unknown'];
        }

        Cache::put($key, $answer, $answer['state'] === 'unknown' ? self::UNKNOWN_SECONDS : self::ANSWER_SECONDS);

        return $answer;
    }

    /**
     * En omgång frågor, en valuta i taget. Första `unknown` avbryter.
     *
     * @param  list<array{code: string, name: string, prices: array<string, int>, founder_prices: array<string, int>|null}>  $plans
     * @return array{state: 'active'|'invalid'|'unknown', plans?: array<string, array{name: string, prices: array<string, array{total: int, discount: int, then: int}>}>}
     */
    private function ask(string $code, bool $founder, array $plans): array
    {
        $found = [];

        foreach (PriceCurrency::CURRENCIES as $currency) {
            $planPrices = [];

            foreach ($plans as $plan) {
                $planPrices[$plan['code']] = ($founder ? $plan['founder_prices'] : $plan['prices'])[$currency];
            }

            $result = $this->prices->handle($code, $founder, $planPrices, $currency);

            // Bara en rabatt på en enda betalning visas.
            if ($result === null || ($result['discount']['recurs'] && $result['discount']['intervals'] !== 1)) {
                return ['state' => 'unknown'];
            }

            foreach ($plans as $plan) {
                $line = $result['amounts'][$plan['code']] ?? null;

                if ($line !== null) {
                    $found[$plan['code']]['name'] = $plan['name'];
                    $found[$plan['code']]['prices'][$currency] = [
                        'total' => $line['total'],
                        'discount' => $line['discount'],
                        'then' => $planPrices[$plan['code']],
                    ];
                }
            }
        }

        return $found === [] ? ['state' => 'invalid'] : ['state' => 'active', 'plans' => $found];
    }
}
