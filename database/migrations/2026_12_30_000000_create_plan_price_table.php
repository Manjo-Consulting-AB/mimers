<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Issue #2945 (M195) · Planernas belopp i kronor och dollar, i minsta enhet.
 * Se [[ADR-0141 Priser i kronor och dollar]] och [[Planer och kvoter]]
 * § plan_price. En plan som saknas hoppas över.
 */
return new class extends Migration
{
    /**
     * @var array<string, array<string, int>>
     */
    private const PRICES = [
        'pro_founder' => ['SEK' => 29900, 'USD' => 2900],
        'pro' => ['SEK' => 39900, 'USD' => 3900],
        'pro_plus_founder' => ['SEK' => 49900, 'USD' => 4900],
        'pro_plus' => ['SEK' => 69900, 'USD' => 6900],
    ];

    public function up(): void
    {
        Schema::create('plan_price', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('plan_id')->constrained('plan')->restrictOnDelete();
            $table->char('currency', 3);
            $table->bigInteger('amount');
            $table->timestamps();

            $table->unique(['plan_id', 'currency']);
        });

        foreach (self::PRICES as $code => $prices) {
            $planId = DB::table('plan')->where('code', $code)->value('id');

            if ($planId === null) {
                continue;
            }

            foreach ($prices as $currency => $amount) {
                DB::table('plan_price')->insert([
                    'plan_id' => $planId,
                    'currency' => $currency,
                    'amount' => $amount,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_price');
    }
};
