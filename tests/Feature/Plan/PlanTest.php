<?php

use App\Models\Account;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Subscription;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * Issue 25 · Planer och rättigheter.
 *
 * Direkt mot modellerna, ingen HTTP — det finns ingen API-yta i den här
 * issuen. Kontrollerna som läser gränserna är 27, förbrukningsräknaren 26.
 */

it('migrationen skapar planerna free, pro och de tre nya utan seeder', function () {
    expect(DB::table('plan')->count())->toBe(5);
    expect(DB::table('plan')->where('code', 'free')->exists())->toBeTrue();
    expect(DB::table('plan')->where('code', 'pro')->exists())->toBeTrue();
});

it('en omkörd migration dubblerar inte planraderna', function () {
    $migration = require database_path('migrations/2026_09_03_030000_create_plan_table.php');
    $migration->seedPlans();

    expect(DB::table('plan')->count())->toBe(5);
    expect(DB::table('plan')->where('code', 'free')->count())->toBe(1);
    expect(DB::table('plan')->where('code', 'pro')->count())->toBe(1);
});

it('limits bär de fjorton nycklarna i båda planerna', function () {
    // Den tionde, `pending_invitations`, backfillas av
    // 2026_09_10_010000_add_pending_invitations_limit_to_plan.php och hamnar
    // sist — create_plan_table.php rörs aldrig (issue 48 § Beslut 1 och 2).
    // Dokumentet räknar ännu nio; det uppdateras i en egen commit (issue 48
    // § Beslut 11). De tre följande läggs till av
    // 2026_12_17_000000_lower_free_storage_and_add_plan_gates.php (issue 2517)
    // och den fjortonde, `family_members`, av
    // 2026_12_19_000001_add_family_members_to_plans.php (issue #2557).
    $nycklar = [
        'containers',
        'storage_bytes',
        'max_file_bytes',
        'shared_users_per_container',
        'webhooks',
        'pdf_binder',
        'ownership_transfer',
        'loan_reminders',
        'cost_reports',
        'pending_invitations',
        'versioning_max_versions',
        'mcp_rate_factor',
        'priority_support',
        'family_members',
    ];

    foreach (['free', 'pro'] as $kod) {
        $plan = Plan::where('code', $kod)->firstOrFail();

        expect(array_keys($plan->limits))->toBe($nycklar);
    }
});

it('obegränsat uttrycks som null', function () {
    $pro = Plan::where('code', 'pro')->firstOrFail();

    expect($pro->limits)->toHaveKey('containers');
    expect($pro->limits)->toHaveKey('shared_users_per_container');
    expect($pro->planLimit('containers'))->toBeNull();
    expect($pro->planLimit('shared_users_per_container'))->toBeNull();
});

it('gränserna är exakt dokumentets tal', function () {
    $free = Plan::where('code', 'free')->firstOrFail();
    $pro = Plan::where('code', 'pro')->firstOrFail();

    expect($free->planLimit('containers'))->toBe(1);
    expect($free->planLimit('storage_bytes'))->toBe(500 * 1024 * 1024);
    expect($free->planLimit('max_file_bytes'))->toBe(10 * 1024 * 1024);
    expect($free->planLimit('shared_users_per_container'))->toBe(1);
    expect($free->planLimit('versioning_max_versions'))->toBe(3);
    expect($free->planLimit('mcp_rate_factor'))->toBe(0);
    expect($free->planLimit('priority_support'))->toBeFalse();
    expect($free->planLimit('family_members'))->toBe(0);

    expect($pro->planLimit('storage_bytes'))->toBe(5 * 1024 * 1024 * 1024);
    expect($pro->planLimit('max_file_bytes'))->toBe(64 * 1024 * 1024);
    expect($pro->planLimit('versioning_max_versions'))->toBe(10);
    expect($pro->planLimit('mcp_rate_factor'))->toBe(1);
    expect($pro->planLimit('priority_support'))->toBeFalse();
    expect($pro->planLimit('family_members'))->toBe(0);
});

/*
 * Issue #2120: migrationen skriver bara om `storage_bytes` på `pro` och
 * `pro_founder`. `down()` körs först för att få läget före, med en extra nyckel
 * i `limits` som visar att övriga nycklar överlever båda riktningarna.
 */
it('sänker Pro till 5 GB utan att röra övriga gränser eller priser, och backar till 10 GB', function () {
    $gb = 1024 * 1024 * 1024;
    $migration = require database_path('migrations/2026_12_06_000000_lower_pro_storage_to_5_gb.php');
    $planer = fn () => Plan::whereIn('code', ['pro', 'pro_founder', 'pro_plus', 'pro_plus_founder'])
        ->get()
        ->mapWithKeys(fn (Plan $plan) => [$plan->code => [
            'price' => $plan->price_amount,
            'limits' => $plan->limits,
        ]])
        ->all();

    foreach (Plan::whereIn('code', ['pro', 'pro_founder'])->get() as $plan) {
        $plan->update(['limits' => [...$plan->limits, 'framtida_nyckel' => 7]]);
    }

    $migration->down();
    $fore = $planer();

    expect($fore['pro']['limits']['storage_bytes'])->toBe(10 * $gb)
        ->and($fore['pro_founder']['limits']['storage_bytes'])->toBe(10 * $gb);

    $migration->up();
    $efter = $planer();

    $vantat = $fore;
    $vantat['pro']['limits']['storage_bytes'] = 5 * $gb;
    $vantat['pro_founder']['limits']['storage_bytes'] = 5 * $gb;

    expect($efter)->toEqual($vantat)
        ->and($efter['pro']['limits']['framtida_nyckel'])->toBe(7)
        ->and($efter['pro_plus']['limits']['storage_bytes'])->toBe(50 * $gb)
        ->and($efter['pro_plus_founder']['limits']['storage_bytes'])->toBe(50 * $gb)
        ->and(array_map(fn (array $plan) => $plan['price'], $efter))->toEqual([
            'pro' => 3900,
            'pro_founder' => 2900,
            'pro_plus' => 6900,
            'pro_plus_founder' => 4900,
        ]);
});

it('hoppar över en planrad som saknas när utrymmet ändras', function () {
    $migration = require database_path('migrations/2026_12_06_000000_lower_pro_storage_to_5_gb.php');
    PlanPrice::query()->delete();
    Plan::where('code', 'pro_founder')->delete();

    $migration->down();
    $migration->up();

    expect(Plan::where('code', 'pro_founder')->exists())->toBeFalse()
        ->and(Plan::where('code', 'pro')->firstOrFail()->planLimit('storage_bytes'))->toBe(5 * 1024 * 1024 * 1024);
});

/*
 * Issue #2517: Free sänks till 500 MB och de fem planraderna får tre nya
 * gränser. Övriga nycklar och priserna står kvar, och B2B-raderna rörs inte.
 * `down()` sätter tillbaka 1 GB på `free` och tar bort de tre nycklarna på
 * alla fem raderna.
 */
it('sänker Free till 500 MB och lägger till de tre gränserna, och backar till 1 GB', function () {
    $gb = 1024 * 1024 * 1024;
    $mb = 1024 * 1024;
    $koder = ['free', 'pro', 'pro_founder', 'pro_plus', 'pro_plus_founder'];
    $migration = require database_path('migrations/2026_12_17_000000_lower_free_storage_and_add_plan_gates.php');

    $planer = fn () => Plan::whereIn('code', $koder)
        ->get()
        ->mapWithKeys(fn (Plan $plan) => [$plan->code => [
            'price' => $plan->price_amount,
            'limits' => $plan->limits,
        ]])
        ->all();

    foreach (Plan::whereIn('code', $koder)->get() as $plan) {
        $plan->update(['limits' => [...$plan->limits, 'framtida_nyckel' => 7]]);
    }

    $b2b = Plan::factory()->create([
        'code' => 'broker',
        'limits' => [
            'containers' => 5,
            'storage_bytes' => 200 * $gb,
        ],
    ]);

    $migration->down();
    $fore = $planer();

    expect($fore['free']['limits']['storage_bytes'])->toBe($gb)
        ->and($fore['pro']['limits']['storage_bytes'])->toBe(5 * $gb)
        ->and($fore['pro_plus']['limits']['storage_bytes'])->toBe(50 * $gb);

    foreach ($koder as $kod) {
        expect($fore[$kod]['limits'])->not->toHaveKey('versioning_max_versions')
            ->and($fore[$kod]['limits'])->not->toHaveKey('mcp_rate_factor')
            ->and($fore[$kod]['limits'])->not->toHaveKey('priority_support')
            ->and($fore[$kod]['limits']['framtida_nyckel'])->toBe(7);
    }

    $migration->up();
    $efter = $planer();

    expect($efter['free']['limits']['storage_bytes'])->toBe(500 * $mb)
        ->and($efter['free']['limits']['versioning_max_versions'])->toBe(3)
        ->and($efter['free']['limits']['mcp_rate_factor'])->toBe(0)
        ->and($efter['free']['limits']['priority_support'])->toBeFalse();

    foreach (['pro', 'pro_founder'] as $kod) {
        expect($efter[$kod]['limits']['storage_bytes'])->toBe(5 * $gb)
            ->and($efter[$kod]['limits']['versioning_max_versions'])->toBe(10)
            ->and($efter[$kod]['limits']['mcp_rate_factor'])->toBe(1)
            ->and($efter[$kod]['limits']['priority_support'])->toBeFalse();
    }

    foreach (['pro_plus', 'pro_plus_founder'] as $kod) {
        expect($efter[$kod]['limits']['storage_bytes'])->toBe(50 * $gb)
            ->and($efter[$kod]['limits']['versioning_max_versions'])->toBe(20)
            ->and($efter[$kod]['limits']['mcp_rate_factor'])->toBe(2)
            ->and($efter[$kod]['limits']['priority_support'])->toBeTrue();
    }

    foreach ($koder as $kod) {
        $foreUtanGates = $fore[$kod]['limits'];
        unset(
            $foreUtanGates['storage_bytes'],
            $foreUtanGates['versioning_max_versions'],
            $foreUtanGates['mcp_rate_factor'],
            $foreUtanGates['priority_support'],
        );
        $efterUtanGates = $efter[$kod]['limits'];
        unset(
            $efterUtanGates['storage_bytes'],
            $efterUtanGates['versioning_max_versions'],
            $efterUtanGates['mcp_rate_factor'],
            $efterUtanGates['priority_support'],
        );

        expect($efterUtanGates)->toEqual($foreUtanGates)
            ->and($efter[$kod]['price'])->toBe($fore[$kod]['price']);
    }

    expect($efter['pro_plus_founder']['price'])->toBe(4900)
        ->and($efter['pro_plus']['price'])->toBe(6900)
        ->and($b2b->fresh()->limits)->toEqual([
            'containers' => 5,
            'storage_bytes' => 200 * $gb,
        ]);
});

it('hoppar över en planrad som saknas när Free och gränserna ändras', function () {
    $migration = require database_path('migrations/2026_12_17_000000_lower_free_storage_and_add_plan_gates.php');
    PlanPrice::query()->delete();
    Plan::where('code', 'pro_founder')->delete();

    $migration->down();
    $migration->up();

    expect(Plan::where('code', 'pro_founder')->exists())->toBeFalse()
        ->and(Plan::where('code', 'free')->firstOrFail()->planLimit('storage_bytes'))->toBe(500 * 1024 * 1024)
        ->and(Plan::where('code', 'pro')->firstOrFail()->planLimit('versioning_max_versions'))->toBe(10);
});

it('en fabriksplan bär de nya gränserna med Free:s värden', function () {
    $plan = Plan::factory()->create();

    expect($plan->planLimit('versioning_max_versions'))->toBe(3)
        ->and($plan->planLimit('mcp_rate_factor'))->toBe(0)
        ->and($plan->planLimit('priority_support'))->toBeFalse()
        ->and($plan->planLimit('family_members'))->toBe(0);
});

/*
 * Issue #2557: planerna får nyckeln `family_members` — 4 på Pro+, 0 på
 * övriga. Övriga nycklar och priser står kvar, B2B-raderna rörs inte, och
 * `down()` tar bort nyckeln.
 */
it('ger Pro+ familjemedlemmar och övriga planer noll, och backar', function () {
    $koder = ['free', 'pro', 'pro_founder', 'pro_plus', 'pro_plus_founder'];
    $migration = require database_path('migrations/2026_12_19_000001_add_family_members_to_plans.php');

    $planer = fn () => Plan::whereIn('code', $koder)
        ->get()
        ->mapWithKeys(fn (Plan $plan) => [$plan->code => [
            'price' => $plan->price_amount,
            'limits' => $plan->limits,
        ]])
        ->all();

    foreach (['pro_plus', 'pro_plus_founder'] as $kod) {
        expect(Plan::where('code', $kod)->firstOrFail()->planLimit('family_members'))->toBe(4);
    }

    foreach (['free', 'pro', 'pro_founder'] as $kod) {
        expect(Plan::where('code', $kod)->firstOrFail()->planLimit('family_members'))->toBe(0);
    }

    foreach (Plan::whereIn('code', $koder)->get() as $plan) {
        $plan->update(['limits' => [...$plan->limits, 'framtida_nyckel' => 7]]);
    }

    $b2b = Plan::factory()->create([
        'code' => 'broker',
        'limits' => [
            'containers' => 5,
            'storage_bytes' => 200 * 1024 * 1024 * 1024,
        ],
    ]);

    $migration->down();
    $fore = $planer();

    foreach ($koder as $kod) {
        expect($fore[$kod]['limits'])->not->toHaveKey('family_members')
            ->and($fore[$kod]['limits']['framtida_nyckel'])->toBe(7);
    }

    $migration->up();
    $efter = $planer();

    foreach ($koder as $kod) {
        $vantat = $fore[$kod]['limits'];
        $vantat['family_members'] = in_array($kod, ['pro_plus', 'pro_plus_founder'], true) ? 4 : 0;

        expect($efter[$kod]['limits'])->toEqual($vantat)
            ->and($efter[$kod]['price'])->toBe($fore[$kod]['price']);
    }

    expect($b2b->fresh()->limits)->toEqual([
        'containers' => 5,
        'storage_bytes' => 200 * 1024 * 1024 * 1024,
    ]);
});

it('hoppar över en planrad som saknas när family_members läggs till', function () {
    $migration = require database_path('migrations/2026_12_19_000001_add_family_members_to_plans.php');
    PlanPrice::query()->delete();
    Plan::where('code', 'pro_founder')->delete();

    $migration->down();
    $migration->up();

    expect(Plan::where('code', 'pro_founder')->exists())->toBeFalse()
        ->and(Plan::where('code', 'pro_plus')->firstOrFail()->planLimit('family_members'))->toBe(4)
        ->and(Plan::where('code', 'free')->firstOrFail()->planLimit('family_members'))->toBe(0);
});

/*
 * Issue #2303: `max_file_bytes` sattes först till 100 MB i
 * create_plan_table.php och rättades sedan i samma migration (PR #160), så
 * redan migrerade databaser behöll 100 MB — och pro_plus-varianterna ärvde
 * talet. Provet sätter felet och ser att bara den nyckeln skrivs om.
 */
it('sätter de fyra Pro-planernas största fil till 64 MB utan att röra något annat', function () {
    $mb = 1024 * 1024;
    $migration = require database_path('migrations/2026_12_11_000000_set_pro_max_file_to_64_mb.php');
    $koder = ['pro', 'pro_plus', 'pro_founder', 'pro_plus_founder'];
    $planer = fn () => Plan::whereIn('code', $koder)
        ->get()
        ->mapWithKeys(fn (Plan $plan) => [$plan->code => [
            'price' => $plan->price_amount,
            'limits' => $plan->limits,
        ]])
        ->all();

    foreach (Plan::whereIn('code', $koder)->get() as $plan) {
        $plan->update(['limits' => [
            ...$plan->limits,
            'max_file_bytes' => 100 * $mb,
            'framtida_nyckel' => 7,
        ]]);
    }

    $free = Plan::where('code', 'free')->firstOrFail()->limits;
    $fore = $planer();

    $migration->up();
    $efter = $planer();

    $vantat = $fore;
    foreach ($koder as $kod) {
        $vantat[$kod]['limits']['max_file_bytes'] = 64 * $mb;
    }

    expect($efter)->toEqual($vantat)
        ->and($efter['pro']['limits']['framtida_nyckel'])->toBe(7)
        ->and(Plan::where('code', 'free')->firstOrFail()->limits)->toEqual($free);
});

it('hoppar över en planrad som saknas när största filen ändras', function () {
    $migration = require database_path('migrations/2026_12_11_000000_set_pro_max_file_to_64_mb.php');
    PlanPrice::query()->delete();
    Plan::where('code', 'pro_plus_founder')->delete();

    $migration->up();

    expect(Plan::where('code', 'pro_plus_founder')->exists())->toBeFalse()
        ->and(Plan::where('code', 'pro_plus')->firstOrFail()->planLimit('max_file_bytes'))->toBe(64 * 1024 * 1024);
});

it('priset är minsta valutaenhet plus valutakod', function () {
    $free = Plan::where('code', 'free')->firstOrFail();
    $pro = Plan::where('code', 'pro')->firstOrFail();

    expect($free->price_amount)->toBeInt();
    expect($free->price_amount)->toBe(0);
    expect($free->price_currency)->toBe('EUR');
    expect($free->billing_period)->toBe('year');

    expect($pro->price_amount)->toBeInt();
    expect($pro->price_amount)->toBe(3900);
    expect($pro->price_currency)->toBe('EUR');
    expect($pro->billing_period)->toBe('year');
});

it('plankoden är unik', function () {
    Plan::factory()->create(['code' => 'prova']);

    expect(fn () => Plan::factory()->create(['code' => 'prova']))
        ->toThrow(QueryException::class);
});

it('ett konto utan prenumeration ligger på free', function () {
    $account = Account::factory()->create();

    expect($account->currentPlan()->code)->toBe('free');
});

it('en aktiv prenumeration ger sin plan', function () {
    $account = Account::factory()->create();
    $pro = Plan::where('code', 'pro')->firstOrFail();

    Subscription::factory()->for($account)->for($pro)->create();

    expect($account->currentPlan()->is($pro))->toBeTrue();
});

it('en past_due-prenumeration behåller planen', function () {
    $account = Account::factory()->create();
    $pro = Plan::where('code', 'pro')->firstOrFail();

    Subscription::factory()->for($account)->for($pro)->pastDue()->create();

    expect($account->currentPlan()->is($pro))->toBeTrue();
});

it('en cancelled prenumeration faller tillbaka på free', function () {
    $account = Account::factory()->create();
    $pro = Plan::where('code', 'pro')->firstOrFail();

    Subscription::factory()->for($account)->for($pro)->cancelled()->create();

    expect($account->currentPlan()->code)->toBe('free');
});

it('ett konto kan inte ha två prenumerationer', function () {
    $account = Account::factory()->create();
    $pro = Plan::where('code', 'pro')->firstOrFail();

    Subscription::factory()->for($account)->for($pro)->create();

    expect(fn () => Subscription::factory()->for($account)->for($pro)->create())
        ->toThrow(QueryException::class);
});

it('planLimit läser gränsen ur JSON', function () {
    $free = Plan::where('code', 'free')->firstOrFail();

    expect($free->planLimit('containers'))->toBe(1);
    expect($free->planLimit('webhooks'))->toBeFalse();

    $account = Account::factory()->create();

    expect($account->planLimit('containers'))->toBe(1);
    expect($account->planLimit('webhooks'))->toBeFalse();
});

it('planLimit kastar på en okänd nyckel', function () {
    $free = Plan::where('code', 'free')->firstOrFail();

    expect(fn () => $free->planLimit('containrar'))
        ->toThrow(InvalidArgumentException::class);
});

it('subscription bär en ulid och aldrig ett löpnummer utåt', function () {
    $subscription = Subscription::factory()->create();

    expect($subscription->id)->toBeInt();
    expect($subscription->ulid)->toBeString();
    expect(strlen($subscription->ulid))->toBe(26);
    expect($subscription->getRouteKeyName())->toBe('ulid');
});

const PRO_PLUS_KODER = [
    'pro_plus' => ['Pro+', 50, 6900, true],
    'pro_founder' => ['Pro', 5, 2900, false],
    'pro_plus_founder' => ['Pro+', 50, 4900, false],
];

it('de tre nya planraderna har lagring, pris och synlighet enligt ADR-0086', function () {
    foreach (PRO_PLUS_KODER as $kod => [$namn, $gb, $pris, $publik]) {
        $plan = Plan::where('code', $kod)->firstOrFail();

        expect($plan->name)->toBe($namn)
            ->and($plan->planLimit('storage_bytes'))->toBe($gb * 1024 * 1024 * 1024)
            ->and($plan->price_amount)->toBe($pris)
            ->and($plan->price_currency)->toBe('EUR')
            ->and($plan->billing_period)->toBe('year')
            ->and((bool) $plan->is_public)->toBe($publik);
    }
});

it('de tre nya raderna har samma limits som pro utom de fem egna gränserna', function () {
    $pro = Plan::where('code', 'pro')->firstOrFail()->limits;

    foreach (['storage_bytes', 'versioning_max_versions', 'mcp_rate_factor', 'priority_support', 'family_members'] as $nyckel) {
        unset($pro[$nyckel]);
    }

    expect($pro)->toHaveKey('pending_invitations');

    foreach (array_keys(PRO_PLUS_KODER) as $kod) {
        $limits = Plan::where('code', $kod)->firstOrFail()->limits;

        foreach (['storage_bytes', 'versioning_max_versions', 'mcp_rate_factor', 'priority_support', 'family_members'] as $nyckel) {
            unset($limits[$nyckel]);
        }

        expect($limits)->toEqual($pro);
    }
});

it('down återställer pro och tar bort de tre raderna, och up ger samma resultat igen', function () {
    $migration = require database_path('migrations/2026_11_17_000000_add_pro_plus_and_founder_plans.php');
    $fore = DB::table('plan')->orderBy('code')->get(['code', 'price_amount', 'limits'])->toArray();

    // Vid en riktig återställning har `plan_price` redan tagits bort.
    PlanPrice::query()->delete();
    $migration->down();

    $pro = Plan::where('code', 'pro')->firstOrFail();
    expect($pro->planLimit('storage_bytes'))->toBe(25 * 1024 * 1024 * 1024)
        ->and($pro->price_amount)->toBe(4900)
        ->and(DB::table('plan')->count())->toBe(2);

    $migration->up();
    // Den gamla migrationen ger 10 GB; M129:s migration kommer efter den,
    // M171:s migration lägger till de tre gränserna och M177:s lägger till
    // `family_members`.
    (require database_path('migrations/2026_12_06_000000_lower_pro_storage_to_5_gb.php'))->up();
    (require database_path('migrations/2026_12_17_000000_lower_free_storage_and_add_plan_gates.php'))->up();
    (require database_path('migrations/2026_12_19_000001_add_family_members_to_plans.php'))->up();
    // M187:s migration sätter grundarpriserna, som den gamla migrationen lägger på 19 och 39.
    (require database_path('migrations/2026_12_23_000000_set_founder_prices_to_29_and_49.php'))->up();

    expect(DB::table('plan')->orderBy('code')->get(['code', 'price_amount', 'limits'])->toArray())->toEqual($fore);
});

it('sätter grundarpriserna till 29 och 49 euro och återställer dem', function () {
    $migration = require database_path('migrations/2026_12_23_000000_set_founder_prices_to_29_and_49.php');
    $priser = fn () => DB::table('plan')->pluck('price_amount', 'code')->all();
    $fore = $priser();

    $migration->up();
    $efter = $priser();

    expect($efter['pro_founder'])->toBe(2900)
        ->and($efter['pro_plus_founder'])->toBe(4900)
        ->and($efter['pro'])->toBe($fore['pro'])
        ->and($efter['pro_plus'])->toBe($fore['pro_plus'])
        ->and($efter['free'])->toBe($fore['free']);

    $migration->down();

    expect($priser()['pro_founder'])->toBe(1900)
        ->and($priser()['pro_plus_founder'])->toBe(3900);

    PlanPrice::query()->delete();
    DB::table('plan')->whereIn('code', ['pro_founder', 'pro_plus_founder'])->delete();
    $migration->up();
    $migration->down();
});
