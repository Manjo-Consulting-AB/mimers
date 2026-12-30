<?php

use App\Models\Plan;
use App\Models\PlanPrice;
use App\Support\Plan\PlanSummary;
use App\Support\Plan\PriceCurrency;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/*
 * Issue #2945 · M195: beloppen i kronor och dollar —
 * [[ADR-0141 Priser i kronor och dollar]].
 */

it('lägger in de åtta beloppen med migreringen', function () {
    $rader = DB::table('plan_price')
        ->join('plan', 'plan.id', '=', 'plan_price.plan_id')
        ->get(['plan.code', 'plan_price.currency', 'plan_price.amount'])
        ->map(fn ($r) => "{$r->code} {$r->currency} {$r->amount}")
        ->sort()->values()->all();

    expect($rader)->toBe([
        'pro SEK 39900',
        'pro USD 3900',
        'pro_founder SEK 29900',
        'pro_founder USD 2900',
        'pro_plus SEK 69900',
        'pro_plus USD 6900',
        'pro_plus_founder SEK 49900',
        'pro_plus_founder USD 4900',
    ]);
});

it('släpper inte in två rader för samma plan och valuta', function () {
    $plan = Plan::where('code', 'pro')->firstOrFail();

    expect(fn () => PlanPrice::create(['plan_id' => $plan->id, 'currency' => 'SEK', 'amount' => 1]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('ger priceIn för euro, kronor, dollar, gratisplanen och en saknad valuta', function () {
    $pro = Plan::where('code', 'pro')->firstOrFail();
    $free = Plan::where('code', 'free')->firstOrFail();

    expect($pro->priceIn('EUR'))->toBe($pro->price_amount)
        ->and($pro->priceIn('SEK'))->toBe(39900)
        ->and($pro->priceIn('USD'))->toBe(3900)
        ->and($pro->priceIn('NOK'))->toBeNull()
        ->and($free->priceIn('SEK'))->toBe(0)
        ->and($free->priceIn('NOK'))->toBe(0)
        ->and($pro->prices)->toHaveCount(2);
});

it('ger tidszonerna för kronor och dollar', function () {
    $zoner = PriceCurrency::zones();

    expect(array_keys($zoner))->toBe(['SEK', 'USD'])
        ->and($zoner['SEK'])->toContain('Europe/Stockholm')
        ->and($zoner['USD'])->toContain('America/New_York', 'Pacific/Honolulu', 'America/Indianapolis', 'America/Louisville', 'America/Fort_Wayne')
        ->and($zoner['USD'])->not->toContain('America/Toronto');
});

it('ger beloppen ur databasen i PlanSummary', function () {
    $planer = (new PlanSummary)->plans(true);

    expect($planer[0]['prices'])->toBe(['EUR' => 0, 'SEK' => 0, 'USD' => 0])
        ->and($planer[1]['prices']['SEK'])->toBe(39900)
        ->and($planer[1]['founder_prices']['SEK'] ?? null)->toBe(29900)
        ->and($planer[2]['prices']['USD'])->toBe(6900)
        ->and($planer[2]['founder_prices']['USD'] ?? null)->toBe(4900);
});
