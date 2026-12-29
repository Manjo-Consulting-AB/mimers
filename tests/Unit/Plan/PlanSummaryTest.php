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
 * @return array{code: string, name: string, price_amount: int, price_currency: string, prices: array<string, int>, limits: array<string, mixed>}
 */
function planSammanfattningRad(string $code, string $name, int $price, array $limits): array
{
    return [
        'code' => $code,
        'name' => $name,
        'price_amount' => $price,
        'price_currency' => 'EUR',
        'prices' => ['EUR' => $price, 'SEK' => $price * 10 + ($price > 0 ? 900 : 0), 'USD' => $price],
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
            default => 500 * 1024 ** 2,
        },
        'max_file_bytes' => $code === 'free' ? 10 * 1024 ** 2 : 64 * 1024 ** 2,
        'shared_users_per_container' => $code === 'free' ? 1 : null,
        'webhooks' => $code !== 'free',
        'pdf_binder' => $code !== 'free',
        'ownership_transfer' => $code !== 'free',
        'loan_reminders' => $code !== 'free',
        'cost_reports' => $code !== 'free',
        'versioning_max_versions' => match ($code) {
            'pro' => 10,
            'pro_plus' => 20,
            default => 3,
        },
        'mcp_rate_factor' => match ($code) {
            'pro' => 1,
            'pro_plus' => 2,
            default => 0,
        },
        'priority_support' => $code === 'pro_plus',
        'family_members' => $code === 'pro_plus' ? 4 : 0,
    ];

    return $granser;
}

/**
 * Listplanerna, grundarpriserna och gränserna.
 *
 * @return array<string, array{code: string, name: string, price_amount: int, price_currency: string, prices: array<string, int>, limits: array<string, mixed>}>
 */
function planSammanfattningRader(): array
{
    return [
        'free' => planSammanfattningRad('free', 'Free', 0, planSammanfattningGranser('free')),
        'pro' => planSammanfattningRad('pro', 'Pro', 3900, planSammanfattningGranser('pro')),
        'pro_plus' => planSammanfattningRad('pro_plus', 'Pro+', 6900, planSammanfattningGranser('pro_plus')),
        'pro_founder' => planSammanfattningRad('pro_founder', 'Pro', 2900, planSammanfattningGranser('pro')),
        'pro_plus_founder' => planSammanfattningRad('pro_plus_founder', 'Pro+', 4900, planSammanfattningGranser('pro_plus')),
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
    expect($planer[1]['founder_price'])->toBe(['amount' => 2900, 'currency' => 'EUR']);
    expect($planer[2]['price']['amount'])->toBe(6900);
    expect($planer[2]['founder_price'])->toBe(['amount' => 4900, 'currency' => 'EUR']);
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
    expect($planer[2]['founder_price'])->toBe(['amount' => 4900, 'currency' => 'EUR']);
});

it('läser gränserna ur limits och låter null vara obegränsat', function () {
    $planer = (new PlanSummary)->fromRows(planSammanfattningRader(), true);

    expect($planer[0]['limits']['containers'])->toBe(1);
    expect($planer[0]['limits']['storage_bytes'])->toBe(500 * 1024 ** 2);
    expect($planer[0]['limits']['max_file_bytes'])->toBe(10 * 1024 ** 2);
    expect($planer[0]['limits']['shared_users_per_container'])->toBe(1);

    expect($planer[1]['limits']['containers'])->toBeNull();
    expect($planer[1]['limits']['storage_bytes'])->toBe(5 * 1024 ** 3);
    expect($planer[1]['limits']['shared_users_per_container'])->toBeNull();
});

it('bär de tre nya gränserna som heltal och boolesk för free, pro och pro_plus', function () {
    $planer = (new PlanSummary)->fromRows(planSammanfattningRader(), true);

    expect($planer[0]['limits']['versioning_max_versions'])->toBe(3)
        ->and($planer[0]['limits']['mcp_rate_factor'])->toBe(0)
        ->and($planer[0]['limits']['priority_support'])->toBeFalse();

    expect($planer[1]['limits']['versioning_max_versions'])->toBe(10)
        ->and($planer[1]['limits']['mcp_rate_factor'])->toBe(1)
        ->and($planer[1]['limits']['priority_support'])->toBeFalse();

    expect($planer[2]['limits']['versioning_max_versions'])->toBe(20)
        ->and($planer[2]['limits']['mcp_rate_factor'])->toBe(2)
        ->and($planer[2]['limits']['priority_support'])->toBeTrue();
});

it('bär family_members som heltal — 4 för pro_plus och 0 för övriga', function () {
    $planer = (new PlanSummary)->fromRows(planSammanfattningRader(), true);

    expect($planer[0]['limits']['family_members'])->toBe(0)
        ->and($planer[1]['limits']['family_members'])->toBe(0)
        ->and($planer[2]['limits']['family_members'])->toBe(4);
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

it('kastar när versioning_max_versions, mcp_rate_factor eller family_members saknas eller inte är heltal', function () {
    foreach (['versioning_max_versions', 'mcp_rate_factor', 'family_members'] as $nyckel) {
        $rader = planSammanfattningRader();
        unset($rader['free']['limits'][$nyckel]);

        expect(fn () => (new PlanSummary)->fromRows($rader, true))
            ->toThrow(RuntimeException::class);

        foreach ([null, '3', 3.0, true] as $värde) {
            $rader = planSammanfattningRader();
            $rader['free']['limits'][$nyckel] = $värde;

            expect(fn () => (new PlanSummary)->fromRows($rader, true))
                ->toThrow(RuntimeException::class);
        }
    }
});

it('kastar när priority_support saknas eller inte är boolesk', function () {
    $rader = planSammanfattningRader();
    unset($rader['free']['limits']['priority_support']);

    expect(fn () => (new PlanSummary)->fromRows($rader, true))
        ->toThrow(RuntimeException::class);

    $rader = planSammanfattningRader();
    $rader['free']['limits']['priority_support'] = 1;

    expect(fn () => (new PlanSummary)->fromRows($rader, true))
        ->toThrow(RuntimeException::class);
});

it('ger alla tre beloppen för listpris och grundarpris', function () {
    $planer = (new PlanSummary)->fromRows(planSammanfattningRader(), true);

    expect($planer[0]['prices'])->toBe(['EUR' => 0, 'SEK' => 0, 'USD' => 0])
        ->and($planer[0]['founder_prices'])->toBeNull()
        ->and($planer[1]['prices'])->toBe(['EUR' => 3900, 'SEK' => 39900, 'USD' => 3900])
        ->and($planer[1]['founder_prices'])->toBe(['EUR' => 2900, 'SEK' => 29900, 'USD' => 2900])
        ->and($planer[2]['prices'])->toBe(['EUR' => 6900, 'SEK' => 69900, 'USD' => 6900])
        ->and($planer[2]['founder_prices'])->toBe(['EUR' => 4900, 'SEK' => 49900, 'USD' => 4900]);

    expect((new PlanSummary)->fromRows(planSammanfattningRader(), false)[1]['founder_prices'])->toBeNull();
});

it('kastar när ett belopp saknas för en plan som kostar pengar', function () {
    foreach (['pro', 'pro_founder'] as $kod) {
        $rader = planSammanfattningRader();
        unset($rader[$kod]['prices']['SEK']);

        expect(fn () => (new PlanSummary)->fromRows($rader, true))
            ->toThrow(RuntimeException::class);
    }
});
