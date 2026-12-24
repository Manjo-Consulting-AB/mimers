<?php

namespace App\Support\Paddle;

use Carbon\CarbonImmutable;

/**
 * Den enda platsen som svarar på om betalningen är på
 * ([[ADR-0139 Betalningen genom Paddle]] § Beslut 2).
 */
final class PaddleConfig
{
    /** @var list<string> De fyra planerna som kan köpas. */
    public const PLAN_CODES = ['pro', 'pro_founder', 'pro_plus', 'pro_plus_founder'];

    /**
     * Sant när flaggan är på, alla nycklar och alla fyra pris-id:n finns, och
     * miljön inte är sandlådan i production.
     */
    public static function enabled(): bool
    {
        if (! config('paddle.enabled')) {
            return false;
        }

        if (self::missing() !== []) {
            return false;
        }

        return ! (app()->environment('production') && self::environment() === 'sandbox');
    }

    /** `sandbox` eller `live`; allt annat räknas som sandlådan. */
    public static function environment(): string
    {
        return config('paddle.environment') === 'live' ? 'live' : 'sandbox';
    }

    public static function baseUrl(): string
    {
        return self::environment() === 'live' ? 'https://api.paddle.com' : 'https://sandbox-api.paddle.com';
    }

    /**
     * Namnen — aldrig värdena — på det som saknas.
     *
     * @return list<string>
     */
    public static function missing(): array
    {
        $names = [
            'PADDLE_API_KEY' => 'paddle.api_key',
            'PADDLE_CLIENT_TOKEN' => 'paddle.client_token',
            'PADDLE_WEBHOOK_SECRET' => 'paddle.webhook_secret',
            'PADDLE_PRICE_PRO' => 'paddle.prices.pro',
            'PADDLE_PRICE_PRO_FOUNDER' => 'paddle.prices.pro_founder',
            'PADDLE_PRICE_PRO_PLUS' => 'paddle.prices.pro_plus',
            'PADDLE_PRICE_PRO_PLUS_FOUNDER' => 'paddle.prices.pro_plus_founder',
        ];

        $missing = [];

        foreach ($names as $env => $key) {
            $value = config($key);

            if (! is_string($value) || trim($value) === '') {
                $missing[] = $env;
            }
        }

        return $missing;
    }

    public static function webhookSecret(): string
    {
        return (string) config('paddle.webhook_secret');
    }

    public static function apiKey(): string
    {
        return (string) config('paddle.api_key');
    }

    /** Slutdatumet för grundarpriset, eller null när inget är satt. */
    public static function founderUntil(): ?CarbonImmutable
    {
        $value = config('paddle.founder_until');

        return is_string($value) && trim($value) !== '' ? CarbonImmutable::parse($value)->endOfDay() : null;
    }

    /** Plankoden för ett pris-id, eller null när id:t inte är ett av våra. */
    public static function planCodeFor(string $priceId): ?string
    {
        foreach (self::PLAN_CODES as $code) {
            $id = config("paddle.prices.{$code}");

            if (is_string($id) && $id !== '' && hash_equals($id, $priceId)) {
                return $code;
            }
        }

        return null;
    }

    /** Pris-id:t för en plankod, eller null när planen inte kan köpas. */
    public static function priceIdFor(string $planCode): ?string
    {
        if (! in_array($planCode, self::PLAN_CODES, true)) {
            return null;
        }

        $id = config("paddle.prices.{$planCode}");

        return is_string($id) && $id !== '' ? $id : null;
    }
}
