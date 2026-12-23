<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Issue #2751 (M187) · Grundarpriset blir 29 € för Pro och 49 € för Pro+. Se
 * [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-23.
 *
 * Bara `price_amount` (och `updated_at`) skrivs om på `pro_founder` och
 * `pro_plus_founder`; ordinarie priser och `limits` står kvar. Saknas en rad
 * hoppas den över.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->setPrices(['pro_founder' => 2900, 'pro_plus_founder' => 4900]);
    }

    public function down(): void
    {
        $this->setPrices(['pro_founder' => 1900, 'pro_plus_founder' => 3900]);
    }

    /**
     * @param  array<string, int>  $prices
     */
    private function setPrices(array $prices): void
    {
        foreach ($prices as $code => $amount) {
            DB::table('plan')->where('code', $code)->update([
                'price_amount' => $amount,
                'updated_at' => now(),
            ]);
        }
    }
};
