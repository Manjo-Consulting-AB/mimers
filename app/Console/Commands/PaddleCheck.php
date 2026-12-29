<?php

namespace App\Console\Commands;

use App\Models\Plan;
use App\Support\Paddle\PaddleClient;
use App\Support\Paddle\PaddleConfig;
use App\Support\Paddle\PaddleException;
use App\Support\Plan\PriceCurrency;
use Illuminate\Console\Command;

/**
 * Kontrollerar att betalningen är rätt uppsatt ([[ADR-0139 Betalningen genom
 * Paddle]]). Skriver aldrig ut nycklarna, bara vad som saknas.
 */
class PaddleCheck extends Command
{
    protected $signature = 'paddle:check';

    protected $description = 'Kontrollera Paddle-uppsättningen och de fyra priserna';

    public function handle(PaddleClient $client): int
    {
        $ok = true;

        $this->line('Betalningen är '.(PaddleConfig::enabled() ? 'på' : 'av'));
        $this->line('Miljö: '.PaddleConfig::environment());

        $missing = PaddleConfig::missing();

        if ($missing !== []) {
            $ok = false;
            $this->error('Saknas: '.implode(', ', $missing));
        }

        if (! config('paddle.enabled')) {
            $ok = false;
            $this->error('PADDLE_ENABLED är inte på.');
        }

        if (app()->environment('production') && PaddleConfig::environment() === 'sandbox') {
            $ok = false;
            $this->error('Sandlådan kan inte användas i production.');
        }

        if ($missing !== []) {
            return self::FAILURE;
        }

        foreach (PaddleConfig::PLAN_CODES as $code) {
            $ok = $this->checkPrice($client, $code) && $ok;
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    private function checkPrice(PaddleClient $client, string $code): bool
    {
        $plan = Plan::where('code', $code)->first();

        if ($plan === null) {
            $this->error("{$code}: planen finns inte i databasen.");

            return false;
        }

        $priceId = PaddleConfig::priceIdFor($code);

        try {
            $price = $client->price((string) $priceId);
        } catch (PaddleException $e) {
            $this->error("{$code}: priset hittades inte hos Paddle (status {$e->status}).");

            return false;
        }

        $amount = $price['unit_price']['amount'] ?? null;
        $currency = $price['unit_price']['currency_code'] ?? null;
        $interval = $price['billing_cycle']['interval'] ?? null;
        $frequency = $price['billing_cycle']['frequency'] ?? null;

        $problems = [];

        if ((string) $amount !== (string) $plan->price_amount) {
            $problems[] = 'beloppet';
        }

        if (strtoupper((string) $currency) !== strtoupper((string) $plan->price_currency)) {
            $problems[] = 'valutan';
        }

        if ($interval !== $plan->billing_period || (int) $frequency !== 1) {
            $problems[] = 'perioden';
        }

        $errors = $problems === [] ? [] : ['fel '.implode(', ', $problems)];
        $errors = [...$errors, ...$this->overrideProblems($plan, $price['unit_price_overrides'] ?? [])];

        foreach ($errors as $error) {
            $this->error("{$code}: {$error} hos Paddle.");
        }

        if ($errors !== []) {
            return false;
        }

        $this->info("{$code}: stämmer.");

        return true;
    }

    /**
     * Landsbeloppen mot `plan_price` ([[ADR-0141 Priser i kronor och
     * dollar]]): exakt ett undantag per land i `PriceCurrency::COUNTRIES`, och
     * inget för andra länder.
     *
     * @param  array<int, array{country_codes?: list<string>, unit_price?: array{amount?: string, currency_code?: string}}>  $overrides
     * @return list<string>
     */
    private function overrideProblems(Plan $plan, array $overrides): array
    {
        $problems = [];

        foreach (PriceCurrency::COUNTRIES as $currency => $country) {
            $matches = array_values(array_filter(
                $overrides,
                static fn (array $override): bool => in_array($country, $override['country_codes'] ?? [], true),
            ));

            if (count($matches) !== 1) {
                $problems[] = $matches === [] ? "landet {$country} saknas" : "landet {$country} har flera undantag";

                continue;
            }

            $unitPrice = $matches[0]['unit_price'] ?? [];

            if ((string) ($unitPrice['amount'] ?? '') !== (string) $plan->priceIn($currency)) {
                $problems[] = "fel beloppet för landet {$country}";
            }

            if (strtoupper((string) ($unitPrice['currency_code'] ?? '')) !== $currency) {
                $problems[] = "fel valutan för landet {$country}";
            }
        }

        $countries = array_merge([], ...array_column($overrides, 'country_codes'));

        foreach (array_unique(array_diff($countries, PriceCurrency::COUNTRIES)) as $country) {
            $problems[] = "okänt land {$country}";
        }

        return $problems;
    }
}
