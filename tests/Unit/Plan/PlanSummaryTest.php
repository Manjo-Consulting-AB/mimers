<?php

use App\Support\Agent\AgentLevels;
use App\Support\Plan\PlanSummary;

/*
 * M131 · issue #2134: planinformationen som prissidan och startsidan delar —
 * [[ADR-0119 Startsidan och prissidan]] § 7 och 8.
 *
 * Klassen läses ur tabellen `plan` av `plans()`; det provet ligger i
 * tests/Feature/Pricing/PricingPageTest.php, där databasen finns. Här prövas
 * `fromRows()`, som är ren: den bygger listan ur råa rader utan databas, så
 * enhetsprovet behöver ingen applikation (tests/Pest.php binder bara Feature
 * till Laravel).
 *
 * Hjälparna har prefixet `planSammanfattning` — Pest lägger alla testfiler i
 * samma namnrymd.
 */

/**
 * En planrad i den form `PlanSummary::plans()` skickar vidare.
 *
 * @param  array<string, mixed>  $limits
 * @return array{code: string, name: string, price_amount: int, price_currency: string, limits: array<string, mixed>}
 */
function planSammanfattningRad(string $code, string $name, int $price, array $limits): array
{
    return [
        'code' => $code,
        'name' => $name,
        'price_amount' => $price,
        'price_currency' => 'EUR',
        'limits' => $limits,
    ];
}

/**
 * Gränserna ur [[Planer och kvoter]] § Gränserna i MVP, som de ligger i
 * `limits` efter migrationerna.
 *
 * @return array<string, int|bool|null>
 */
function planSammanfattningGranser(string $code): array
{
    $granser = [
        'containers' => $code === 'free' ? 1 : null,
        'storage_bytes' => match ($code) {
            'pro' => 5 * 1024 ** 3,
            'pro_plus' => 50 * 1024 ** 3,
            default => 1024 ** 3,
        },
        'max_file_bytes' => $code === 'free' ? 10 * 1024 ** 2 : 64 * 1024 ** 2,
        'shared_users_per_container' => $code === 'free' ? 1 : null,
        'webhooks' => $code !== 'free',
        'pdf_binder' => $code !== 'free',
        'ownership_transfer' => $code !== 'free',
        'loan_reminders' => $code !== 'free',
        'cost_reports' => $code !== 'free',
    ];

    return $granser;
}

/**
 * Listplanerna, grundarpriserna och gränserna.
 *
 * @return array<string, array{code: string, name: string, price_amount: int, price_currency: string, limits: array<string, mixed>}>
 */
function planSammanfattningRader(): array
{
    return [
        'free' => planSammanfattningRad('free', 'Free', 0, planSammanfattningGranser('free')),
        'pro' => planSammanfattningRad('pro', 'Pro', 3900, planSammanfattningGranser('pro')),
        'pro_plus' => planSammanfattningRad('pro_plus', 'Pro+', 6900, planSammanfattningGranser('pro_plus')),
        'pro_founder' => planSammanfattningRad('pro_founder', 'Pro', 1900, planSammanfattningGranser('pro')),
        'pro_plus_founder' => planSammanfattningRad('pro_plus_founder', 'Pro+', 3900, planSammanfattningGranser('pro_plus')),
    ];
}

it('bygger en rad per listplan i ordningen free, pro och pro_plus', function () {
    $planer = (new PlanSummary)->fromRows(planSammanfattningRader(), true);

    expect(array_column($planer, 'code'))->toBe(['free', 'pro', 'pro_plus']);
    expect(array_column($planer, 'name'))->toBe(['Free', 'Pro', 'Pro+']);
});

it('tar listpriset och valutan ur listraden', function () {
    $planer = (new PlanSummary)->fromRows(planSammanfattningRader(), true);

    expect($planer[0]['price'])->toBe(['amount' => 0, 'currency' => 'EUR']);
    expect($planer[1]['price'])->toBe(['amount' => 3900, 'currency' => 'EUR']);
    expect($planer[2]['price'])->toBe(['amount' => 6900, 'currency' => 'EUR']);
});

it('lägger grundarpriset bredvid listpriset, aldrig i stället för det', function () {
    $planer = (new PlanSummary)->fromRows(planSammanfattningRader(), true);

    // Free har ingen grundarrad.
    expect($planer[0]['founder_price'])->toBeNull();

    // Listpriset står kvar, grundarpriset står bredvid.
    expect($planer[1]['price']['amount'])->toBe(3900);
    expect($planer[1]['founder_price'])->toBe(['amount' => 1900, 'currency' => 'EUR']);
    expect($planer[2]['price']['amount'])->toBe(6900);
    expect($planer[2]['founder_price'])->toBe(['amount' => 3900, 'currency' => 'EUR']);
});

it('visar inget grundarpris när inställningen är av', function () {
    $planer = (new PlanSummary)->fromRows(planSammanfattningRader(), false);

    foreach ($planer as $plan) {
        expect($plan['founder_price'])->toBeNull();
    }
});

it('visar inget grundarpris för en plan som saknar grundarrad', function () {
    $rader = planSammanfattningRader();
    unset($rader['pro_founder']);

    $planer = (new PlanSummary)->fromRows($rader, true);

    expect($planer[1]['founder_price'])->toBeNull();

    // Den andra planens grundarrad finns kvar.
    expect($planer[2]['founder_price'])->toBe(['amount' => 3900, 'currency' => 'EUR']);
});

it('läser gränserna ur limits och låter null vara obegränsat', function () {
    $planer = (new PlanSummary)->fromRows(planSammanfattningRader(), true);

    expect($planer[0]['limits']['containers'])->toBe(1);
    expect($planer[0]['limits']['storage_bytes'])->toBe(1024 ** 3);
    expect($planer[0]['limits']['max_file_bytes'])->toBe(10 * 1024 ** 2);
    expect($planer[0]['limits']['shared_users_per_container'])->toBe(1);

    expect($planer[1]['limits']['containers'])->toBeNull();
    expect($planer[1]['limits']['storage_bytes'])->toBe(5 * 1024 ** 3);
    expect($planer[1]['limits']['shared_users_per_container'])->toBeNull();
});

it('gör påminnelser och ICS, export och kostnadsregistrering sanna på alla planer', function () {
    $planer = (new PlanSummary)->fromRows(planSammanfattningRader(), true);

    foreach ($planer as $plan) {
        expect($plan['limits']['reminders_ics'])->toBeTrue();
        expect($plan['limits']['export'])->toBeTrue();
        expect($plan['limits']['cost_registration'])->toBeTrue();
    }
});

it('gör AI-assistenter sant enligt AgentLevels::PLAN_CODES', function () {
    $planer = (new PlanSummary)->fromRows(planSammanfattningRader(), true);

    expect($planer[0]['limits']['ai_assistants'])->toBeFalse();
    expect($planer[1]['limits']['ai_assistants'])->toBeTrue();
    expect($planer[2]['limits']['ai_assistants'])->toBeTrue();

    expect(AgentLevels::PLAN_CODES)->toContain('pro');
    expect(AgentLevels::PLAN_CODES)->toContain('pro_plus');
    expect(AgentLevels::PLAN_CODES)->not->toContain('free');
});

it('kastar på en gräns som saknas eller har fel typ', function () {
    $rader = planSammanfattningRader();
    unset($rader['free']['limits']['containers']);

    expect(fn () => (new PlanSummary)->fromRows($rader, true))
        ->toThrow(RuntimeException::class);

    $rader = planSammanfattningRader();
    $rader['free']['limits']['webhooks'] = 1;

    expect(fn () => (new PlanSummary)->fromRows($rader, true))
        ->toThrow(RuntimeException::class);
});
