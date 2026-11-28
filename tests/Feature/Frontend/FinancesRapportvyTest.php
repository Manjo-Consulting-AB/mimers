<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemTransaction;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

/*
 * Issue 1807 · Rapportvyn på /finances (ADR-0103 Riktning 4, 5 och 7), se
 * resources/js/pages/Finances/Index.vue och
 * resources/js/components/TransactionFilterBar.vue. Källkodsprov på vyn och
 * Inertia-rendering av `/finances` med och utan rapport. Hjälparna har
 * prefixet `finrapport` (Pest delar namnrymd mellan testfilerna).
 */

function finrapportSida(): string
{
    return File::get(resource_path('js/pages/Finances/Index.vue'));
}

function finrapportAnvandare(bool $pro): User
{
    $konto = Account::factory()->create();
    $user = User::factory()->create(['timezone' => 'UTC']);
    $konto->users()->attach($user, ['role' => 'owner']);

    if ($pro) {
        Subscription::factory()->for($konto)->for(Plan::where('code', 'pro')->firstOrFail())->create();
    }

    $container = Container::factory()->for($konto, 'account')->create();
    $item = Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $konto->id,
    ]);
    ItemTransaction::factory()->for($item, 'item')->create([
        'kind' => 'expense',
        'amount' => 1000,
        'currency' => 'SEK',
        'incurred_on' => '2026-06-10',
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $konto->id,
    ]);

    return $user;
}

it('ritar filterraden, grafen, nedbrytningen och jämförelsen med rapport och uppgraderingsytan utan', function () {
    $sida = finrapportSida();

    foreach (['TransactionFilterBar', 'TransactionTimeChart', 'TransactionCategoryBreakdown', 'report.comparison'] as $nal) {
        expect($sida)->toContain($nal);
    }

    expect($sida)->toContain('v-if="report === null"')
        ->toContain("t('container.costs.upgrade')")
        ->toContain('<TransactionFilterBar :filter="report.filter"');
});

it('läser filtret ur report.filter och aldrig ur adressen', function () {
    $sida = finrapportSida();

    expect($sida)->toContain('report.filter');
    expect(str_contains($sida, 'window.location'))->toBeFalse();
    expect(str_contains($sida, 'usePage().url'))->toBeFalse();
});

it('rubricerar nedbrytningen efter report.breakdown.group_by', function () {
    $sida = finrapportSida();

    expect($sida)->toContain("group_by === 'container'")
        ->toContain('finances.breakdown_container')
        ->toContain('finances.breakdown_category');

    $lang = File::get(base_path('lang/en/ui.php'));

    expect($lang)->toContain("'breakdown_container' => 'By container'")
        ->toContain("'breakdown_category' => 'By category'");
});

it('visar raden om containrar utanför rapporten bara när excluded är över noll, med enkel och pluralform', function () {
    $sida = finrapportSida();

    expect($sida)->toContain('report && report.excluded > 0')
        ->toContain('finances.excluded_one')
        ->toContain("'finances.excluded'");

    $lang = File::get(base_path('lang/en/ui.php'));

    expect($lang)->toContain(":count container isn\\'t in the report because its owner doesn\\'t have Pro")
        ->toContain(":count containers aren\\'t in the report because their owner doesn\\'t have Pro");
});

it('länkar tårtbiten till /finances?container[]= bara med rapport', function () {
    $sida = finrapportSida();

    expect($sida)->toContain('props.report === null')
        ->toContain('? null')
        ->toContain('`/finances?container[]=${ulid}`')
        ->toContain(':slice-href="sliceHref"');
});

it('har ett containerfält som skickar container[] och visar kategorin bara med exakt en container', function () {
    $filterrad = File::get(resource_path('js/components/TransactionFilterBar.vue'));

    expect($filterrad)->toContain('name="container[]"')
        ->toContain('multiple')
        ->toContain('params.container = containers.value')
        ->toContain('containers.value.length === 1')
        ->toContain('v-if="showCategory"')
        ->toContain("props.containerUlid === null ? '/finances'");
});

it('ritar riktning och period på /finances utan alternativ från servern', function () {
    $filterrad = File::get(resource_path('js/components/TransactionFilterBar.vue'));

    // Arkitektsvaret på #1807: FinanceController skickar ingen filterOptions än,
    // så riktning (`kind`) och period (`from`, `to`) måste ritas utan villkor.
    foreach (['<label for="cost-filter-from"', '<label for="cost-filter-to"', '<label for="cost-filter-kind"'] as $tagg) {
        $start = strpos($filterrad, $tagg);
        expect($start)->not->toBeFalse();
        $slut = strpos($filterrad, '>', (int) $start);
        expect(substr($filterrad, (int) $start, (int) $slut - (int) $start))->not->toContain('v-if');
    }
});

it('är sidan utan vågrät rullning på smal skärm', function () {
    $sida = finrapportSida();
    $filterrad = File::get(resource_path('js/components/TransactionFilterBar.vue'));

    expect(str_contains($sida, 'overflow-x'))->toBeFalse();
    expect(str_contains($filterrad, 'overflow-x'))->toBeFalse();
    expect($filterrad)->toContain('max-w-full');
});

it('skickar report med filter, jämförelse och excluded för en Pro-användare', function () {
    withoutVite();
    Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00', 'UTC'));

    actingAs(finrapportAnvandare(true))->get('/finances')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('Finances/Index')
        ->has('report.filter')
        ->has('report.comparison')
        ->where('report.excluded', 0)
        ->where('report.breakdown.group_by', 'category'));

    Carbon::setTestNow();
});

it('skickar report null utan Pro så att uppgraderingsytan ritas', function () {
    withoutVite();

    actingAs(finrapportAnvandare(false))->get('/finances')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('Finances/Index')
        ->where('report', null));
});
