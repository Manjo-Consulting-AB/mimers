<?php

namespace App\Actions\Billing;

use App\Support\Paddle\PaddleClient;
use App\Support\Paddle\PaddleConfig;
use App\Support\Paddle\PaddleException;
use App\Support\Plan\PriceCurrency;

/**
 * Vad planerna kostar med rabattkoden i en kampanjlänk —
 * [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-25. Alla belopp
 * kommer från Paddle; Mimers räknar inget. Bara för visningen: köpet avgör
 * priset på nytt i CreatePaddleCheckout.
 *
 * **En valuta i taget** ([[ADR-0141 Priser i kronor och dollar]]). Euro frågas
 * med `currency_code`, kronor och dollar med landets adress: med en valuta
 * skulle Paddle räkna om eurobeloppet efter kursen i stället för att ta det
 * fasta beloppet.
 *
 * `type` och `amount` är rabattens storlek som Paddle skriver den, och radens
 * `discount` är det avdragna beloppet i minsta enhet, som kunden ser det.
 *
 * Svaret `null` betyder att Paddle inte gick att fråga, och då säger sidan
 * ingenting om koden. Tomma `amounts` betyder att koden inte gäller någon plan.
 */
class ReadDiscountedPrices
{
    public function __construct(private readonly PaddleClient $client) {}

    /**
     * @param  array<string, int>  $planPrices  planerna sidan visar, utan `_founder`,
     *                                          med det pris kontot betalar i `$currency`
     * @return array{discount: array{code: string, recurs: bool, intervals: int|null, type: string|null, amount: string|null}, amounts: array<string, array{discount: int, total: int}>}|null
     */
    public function handle(string $code, bool $founder, array $planPrices, string $currency): ?array
    {
        $priceIds = [];

        foreach (array_keys($planPrices) as $planCode) {
            $priceId = PaddleConfig::priceIdFor($founder ? $planCode.'_founder' : $planCode);

            if ($priceId !== null) {
                $priceIds[$planCode] = $priceId;
            }
        }

        if ($priceIds === []) {
            return null;
        }

        $none = ['discount' => ['code' => $code, 'recurs' => false, 'intervals' => null, 'type' => null, 'amount' => null], 'amounts' => []];

        try {
            $discount = $this->client->findDiscountByCode($code);
            $id = $discount['id'] ?? null;

            if ($discount === null || ! is_string($id) || ($discount['status'] ?? 'active') !== 'active') {
                return $none;
            }

            // Paddle delar ett fast belopp mellan raderna i samma fråga, och
            // kunden köper bara en plan. En procentsats ger samma svar hur man
            // än frågar, så då räcker en fråga.
            $groups = ($discount['type'] ?? null) === 'percentage'
                ? [array_values($priceIds)]
                : array_map(fn (string $priceId): array => [$priceId], array_values($priceIds));

            $lines = [];

            foreach ($groups as $group) {
                try {
                    $answer = $this->previewLines($group, $id, $currency);
                } catch (PaddleException $e) {
                    // Gäller koden inget av priserna i frågan svarar Paddle
                    // med ett fel, inte med noll.
                    if ($e->paddleCode === 'transaction_discount_not_eligible') {
                        continue;
                    }

                    throw $e;
                }

                // Ett svar i en annan valuta, eller utan någon av raderna, är
                // inget besked om koden.
                if ($answer === null || array_intersect_key($answer, array_flip($group)) === []) {
                    return null;
                }

                $lines += $answer;
            }
        } catch (PaddleException) {
            return null;
        }

        $amounts = [];

        foreach ($priceIds as $planCode => $priceId) {
            if (isset($lines[$priceId]) && $lines[$priceId]['discount'] > 0) {
                $line = $lines[$priceId];

                // Med en adress är `totals.discount` utan moms men
                // `totals.total` med, så avdraget räknas ur totalsumman.
                if ($currency !== PriceCurrency::DEFAULT) {
                    $line['discount'] = $planPrices[$planCode] - $line['total'];
                }

                $amounts[$planCode] = $line;
            }
        }

        $intervals = $discount['maximum_recurring_intervals'] ?? null;
        $written = $discount['code'] ?? null;
        $type = $discount['type'] ?? null;
        $amount = $discount['amount'] ?? null;

        return [
            'discount' => [
                'code' => is_string($written) && $written !== '' ? $written : $code,
                'recurs' => ($discount['recur'] ?? false) === true,
                'intervals' => is_int($intervals) ? $intervals : null,
                'type' => is_string($type) ? $type : null,
                'amount' => is_string($amount) ? $amount : null,
            ],
            'amounts' => $amounts,
        ];
    }

    /**
     * En `pricing-preview` för priserna, eller `null` när Paddle svarar i en
     * annan valuta än den begärda. Euro frågas utan adress, eftersom beloppet
     * då är det kunden ser.
     *
     * @param  list<string>  $priceIds
     * @return array<string, array{discount: int, total: int}>|null
     *
     * @throws PaddleException
     */
    private function previewLines(array $priceIds, string $discountId, string $currency): ?array
    {
        $preview = $this->client->pricingPreview([
            'items' => array_map(
                fn (string $priceId): array => ['price_id' => $priceId, 'quantity' => 1],
                $priceIds,
            ),
            ...($currency === PriceCurrency::DEFAULT
                ? ['currency_code' => $currency]
                : ['address' => ['country_code' => PriceCurrency::COUNTRIES[$currency]]]),
            'discount_id' => $discountId,
        ]);

        if (($preview['currency_code'] ?? null) !== $currency) {
            return null;
        }

        return $this->totalsByPrice($preview);
    }

    /**
     * Radernas rabatt och summa i minsta enhet, nycklade på pris-id.
     *
     * @param  array<string, mixed>  $preview
     * @return array<string, array{discount: int, total: int}>
     */
    private function totalsByPrice(array $preview): array
    {
        $lines = [];

        foreach ((array) data_get($preview, 'details.line_items', []) as $line) {
            $priceId = data_get($line, 'price.id');
            $discount = data_get($line, 'totals.discount');
            $total = data_get($line, 'totals.total');

            if (is_string($priceId) && is_numeric($discount) && is_numeric($total)) {
                $lines[$priceId] = ['discount' => (int) $discount, 'total' => (int) $total];
            }
        }

        return $lines;
    }
}
