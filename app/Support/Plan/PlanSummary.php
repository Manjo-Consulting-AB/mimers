<?php

namespace App\Support\Plan;

use App\Models\Plan;
use App\Support\Agent\AgentLevels;
use App\Support\Paddle\PaddleConfig;
use RuntimeException;

/**
 * Planinformationen som prissidan och startsidan delar — [[ADR-0119
 * Startsidan och prissidan]] § 7.
 *
 * **En källa.** Listpriserna och gränserna kommer ur raderna `free`, `pro`
 * och `pro_plus` i tabellen `plan`, grundarpriserna ur `pro_founder` och
 * `pro_plus_founder` ([[Planer och kvoter]] § plan). Inget belopp, ingen
 * gräns och ingen planlista skrivs i en vy eller i en språkfil, så att en
 * ändring i planerna — som Pro med 5 GB i M129 — syns på båda sidorna utan
 * ny kod.
 *
 * **Beloppen per valuta** (`prices`, `founder_prices`) kommer ur
 * `Plan::priceIn()` för valutorna i `PriceCurrency::CURRENCIES`
 * ([[ADR-0141 Priser i kronor och dollar]]). Ett saknat belopp kastar.
 *
 * **Grundarpriset är en egen rad.** Det står bredvid listpriset, aldrig i
 * stället för det, och bara när `config('pricing.show_founder_price')` är
 * sant ([[ADR-0119 Startsidan och prissidan]] § 8). Saknas grundarraden
 * visas inget grundarpris för den planen.
 *
 * **AI-assistenter följer `AgentLevels::PLAN_CODES`** ([[ADR-0087 MCP-server
 * för agenter]] Riktning 4), inte en egen lista i den här klassen. Påminnelser
 * och ICS, export och registrering av kostnader är fria på alla nivåer
 * ([[Planer och kvoter]] § Gränserna i MVP), så de finns inte i `limits` och
 * skrivs aldrig ur en rad.
 *
 * **`fromRows()` är ren och publik** så att enhetsprovet kan bygga listan ur
 * råa rader utan databas. `plans()` är den väg applikationen går: den läser
 * raderna och skickar dem vidare.
 *
 * **De nya gränserna** ([[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg
 * 2026-12-17): `versioning_max_versions` och `mcp_rate_factor` är heltal som
 * aldrig är `null`, och `priority_support` är sant eller falskt. Ytterligare en
 * sådan heltalsgräns är `family_members` ([[ADR-0128 Pro+ Familj]]). En
 * saknad eller feltypad nyckel kastar, som de andra gränserna gör.
 */
final class PlanSummary
{
    /**
     * Listplanerna, i visningsordning. Ordningen är sidans, inte databasens.
     */
    public const CODES = ['free', 'pro', 'pro_plus'];

    /**
     * Grundarraden per listplan ([[ADR-0086 Pro, Pro+ och grundarpris]] § 4).
     */
    public const FOUNDER_CODES = [
        'pro' => 'pro_founder',
        'pro_plus' => 'pro_plus_founder',
    ];

    /**
     * De numeriska gränserna i `limits`; `null` är obegränsat.
     *
     * @var list<string>
     */
    private const NUMERIC_LIMITS = [
        'containers',
        'storage_bytes',
        'max_file_bytes',
        'shared_users_per_container',
    ];

    /**
     * Heltalsgränserna i `limits` som aldrig är `null` — ett saknat eller
     * `null`-värde kastar.
     *
     * @var list<string>
     */
    private const REQUIRED_INT_LIMITS = [
        'versioning_max_versions',
        'mcp_rate_factor',
        'family_members',
    ];

    /**
     * Funktionsgränserna i `limits`, i jämförelsens ordning.
     *
     * @var list<string>
     */
    private const BOOLEAN_LIMITS = [
        'cost_reports',
        'pdf_binder',
        'ownership_transfer',
        'loan_reminders',
        'webhooks',
        'priority_support',
    ];

    /**
     * Planerna med pris, grundarpris och gränser, i `CODES` ordning.
     *
     * @return list<array{
     *     code: string,
     *     name: string,
     *     price: array{amount: int, currency: string},
     *     founder_price: array{amount: int, currency: string}|null,
     *     prices: array<string, int>,
     *     founder_prices: array<string, int>|null,
     *     limits: array<string, int|bool|null>
     * }>
     */
    public function plans(?bool $showFounderPrice = null): array
    {
        $rows = Plan::query()
            ->with('prices')
            ->whereIn('code', [...self::CODES, ...array_values(self::FOUNDER_CODES)])
            ->get()
            ->mapWithKeys(static fn (Plan $plan): array => [$plan->code => [
                'code' => $plan->code,
                'name' => $plan->name,
                'price_amount' => (int) $plan->price_amount,
                'price_currency' => $plan->price_currency,
                'prices' => array_combine(
                    PriceCurrency::CURRENCIES,
                    array_map($plan->priceIn(...), PriceCurrency::CURRENCIES),
                ),
                'limits' => $plan->limits ?? [],
            ]])
            ->all();

        // Plansidan ber om grundarraderna oavsett PRICING_SHOW_FOUNDER, som
        // bara styr de öppna sidorna; servern avgör själv vem som får dem.
        // Efter slutdatumet visas inget grundarpris på de öppna sidorna, men en
        // uttrycklig begäran vinner.
        return $this->fromRows($rows, $showFounderPrice ?? ((bool) config('pricing.show_founder_price', true) && ! $this->founderPeriodOver()));
    }

    /**
     * Slutdatumet för grundarpriset som `YYYY-MM-DD`, eller null när inget är
     * satt eller datumet har passerat ([[ADR-0139 Betalningen genom Paddle]]).
     */
    public function founderUntil(): ?string
    {
        $until = PaddleConfig::founderUntil();

        return $until === null || $this->founderPeriodOver() ? null : $until->format('Y-m-d');
    }

    private function founderPeriodOver(): bool
    {
        $until = PaddleConfig::founderUntil();

        return $until !== null && now()->greaterThan($until);
    }

    /**
     * Bygger listan ur råa planrader. `plans()` är den enda anroparen i
     * applikationen; enhetsprovet anropar metoden direkt med rader i samma
     * form som `plans()` skickar.
     *
     * @param  array<string, array{
     *     code: string,
     *     name: string,
     *     price_amount: int,
     *     price_currency: string,
     *     prices: array<string, int|null>,
     *     limits: array<string, mixed>
     * }>  $rows
     * @return list<array{
     *     code: string,
     *     name: string,
     *     price: array{amount: int, currency: string},
     *     founder_price: array{amount: int, currency: string}|null,
     *     prices: array<string, int>,
     *     founder_prices: array<string, int>|null,
     *     limits: array<string, int|bool|null>
     * }>
     */
    public function fromRows(array $rows, bool $showFounderPrice): array
    {
        $plans = [];

        foreach (self::CODES as $code) {
            $row = $rows[$code] ?? throw new RuntimeException("Planen [{$code}] saknas.");

            $founderCode = self::FOUNDER_CODES[$code] ?? null;
            $founder = $showFounderPrice && $founderCode !== null ? ($rows[$founderCode] ?? null) : null;

            $plans[] = [
                'code' => $row['code'],
                'name' => $row['name'],
                'price' => [
                    'amount' => $row['price_amount'],
                    'currency' => $row['price_currency'],
                ],
                'founder_price' => $founder === null ? null : [
                    'amount' => $founder['price_amount'],
                    'currency' => $founder['price_currency'],
                ],
                'prices' => $this->prices($row),
                'founder_prices' => $founder === null ? null : $this->prices($founder),
                'limits' => $this->limits($row),
            ];
        }

        return $plans;
    }

    /**
     * Beloppet i varje valuta. Ett saknat belopp kastar, som en saknad gräns.
     *
     * @param  array{code: string, prices: array<string, int|null>}  $row
     * @return array<string, int>
     */
    private function prices(array $row): array
    {
        $prices = [];

        foreach (PriceCurrency::CURRENCIES as $currency) {
            $prices[$currency] = $row['prices'][$currency]
                ?? throw new RuntimeException("Beloppet i [{$currency}] saknas på [{$row['code']}].");
        }

        return $prices;
    }

    /**
     * Gränserna och funktionerna i jämförelsens ordning.
     *
     * @param  array{code: string, limits: array<string, mixed>}  $row
     * @return array<string, int|bool|null>
     */
    private function limits(array $row): array
    {
        $raw = $row['limits'];
        $limits = [];

        foreach (self::NUMERIC_LIMITS as $key) {
            $limits[$key] = $this->numericLimit($key, $raw, $row['code']);
        }

        foreach (self::REQUIRED_INT_LIMITS as $key) {
            $limits[$key] = $this->requiredIntLimit($key, $raw, $row['code']);
        }

        // Påminnelser och ICS, export och registrering av kostnader är fria
        // på alla nivåer ([[Planer och kvoter]] § Gränserna i MVP), så de
        // finns inte i `limits` och skrivs aldrig ur en rad.
        $limits['reminders_ics'] = true;
        $limits['export'] = true;
        $limits['cost_registration'] = true;

        foreach (self::BOOLEAN_LIMITS as $key) {
            $limits[$key] = $this->booleanLimit($key, $raw, $row['code']);
        }

        $limits['ai_assistants'] = in_array($row['code'], AgentLevels::PLAN_CODES, true);

        return $limits;
    }

    /**
     * En numerisk gräns som `int` eller `null` (obegränsat). En saknad eller
     * feltypade nyckel kastar, som `Plan::planLimit()` gör — en tyst `null`
     * hade betytt "obegränsat" för en trasig planrad.
     *
     * @param  array<string, mixed>  $limits
     */
    private function numericLimit(string $key, array $limits, string $code): ?int
    {
        if (! array_key_exists($key, $limits)) {
            throw new RuntimeException("Plangränsen [{$key}] saknas på [{$code}].");
        }

        $value = $limits[$key];

        if ($value === null || is_int($value)) {
            return $value;
        }

        throw new RuntimeException("Plangränsen [{$key}] på [{$code}] är inte ett tal.");
    }

    /**
     * En heltalsgräns som aldrig får vara `null`. En saknad, `null` eller
     * feltypade nyckel kastar — de nya gränserna har ingen obegränsad form.
     *
     * @param  array<string, mixed>  $limits
     */
    private function requiredIntLimit(string $key, array $limits, string $code): int
    {
        if (! array_key_exists($key, $limits)) {
            throw new RuntimeException("Plangränsen [{$key}] saknas på [{$code}].");
        }

        $value = $limits[$key];

        if (is_int($value)) {
            return $value;
        }

        throw new RuntimeException("Plangränsen [{$key}] på [{$code}] är inte ett tal.");
    }

    /**
     * En funktionsgräns som `bool`. Samma hållning som `numericLimit()`.
     *
     * @param  array<string, mixed>  $limits
     */
    private function booleanLimit(string $key, array $limits, string $code): bool
    {
        if (! array_key_exists($key, $limits)) {
            throw new RuntimeException("Plangränsen [{$key}] saknas på [{$code}].");
        }

        $value = $limits[$key];

        if (! is_bool($value)) {
            throw new RuntimeException("Plangränsen [{$key}] på [{$code}] är inte sant eller falskt.");
        }

        return $value;
    }
}
