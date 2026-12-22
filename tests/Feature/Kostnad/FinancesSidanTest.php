<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemTransaction;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;

/*
 * Issue 1806 · GET /finances — ADR-0103 Riktning 1–5. Hjälparna har prefixet
 * `finsida` (Pest delar namnrymd mellan testfilerna).
 */

beforeEach(function () {
    withoutVite();
    Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00', 'UTC'));
});

afterEach(fn () => Carbon::setTestNow());

function finsidaAnvandare(bool $pro): array
{
    $konto = Account::factory()->create();
    $user = User::factory()->create(['timezone' => 'UTC']);
    $konto->users()->attach($user, ['role' => 'owner']);

    if ($pro) {
        Subscription::factory()->for($konto)->for(Plan::where('code', 'pro')->firstOrFail())->create();
    }

    return [$user, $konto];
}

function finsidaRad(Container $container, User $user, array $attr = []): ItemTransaction
{
    $item = Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $container->account_id,
    ]);

    return ItemTransaction::factory()->for($item, 'item')->create(array_merge([
        'kind' => 'expense',
        'amount' => 1000,
        'currency' => 'SEK',
        'incurred_on' => '2026-06-10',
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $container->account_id,
    ], $attr));
}

it('omdirigerar en gäst och ger en användare utan containrar tomma summor', function () {
    get('/finances')->assertRedirect('/login');

    [$user] = finsidaAnvandare(false);

    actingAs($user)->get('/finances')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('Finances/Index')
        ->where('totals', [])
        ->where('yearTotals', [])
        ->where('byContainer', [])
        ->where('rows.data', [])
        ->where('report', null));
});

it('ger report null för gratiskonton och ignorerar filtret utan fel', function () {
    [$user, $konto] = finsidaAnvandare(false);
    $c = Container::factory()->for($konto, 'account')->create();
    finsidaRad($c, $user);

    actingAs($user)->get('/finances?from=2020-01-01&to=2019-01-01&container[]='.$c->ulid)
        ->assertOk()
        ->assertInertia(fn (Assert $p) => $p
            ->where('report', null)
            ->has('rows.data', 1)
            ->where('rows.data.0.container.ulid', $c->ulid));
});

it('håller brickorna och donuten lika med och utan filter', function () {
    [$user, $konto] = finsidaAnvandare(true);
    $a = Container::factory()->for($konto, 'account')->create();
    $b = Container::factory()->for($konto, 'account')->create();
    finsidaRad($a, $user);
    finsidaRad($b, $user, ['amount' => 500]);

    $utan = actingAs($user)->get('/finances')->viewData('page')['props'];
    $med = actingAs($user)->get('/finances?container[]='.$a->ulid.'&from=2026-01-01')->viewData('page')['props'];

    expect($med['totals'])->toBe($utan['totals'])
        ->and($med['yearTotals'])->toBe($utan['yearTotals'])
        ->and($med['byContainer'])->toBe($utan['byContainer'])
        ->and($utan['year'])->toBe(2026)
        ->and($utan['rows']['data'])->toHaveCount(2)
        ->and($med['rows']['data'])->toHaveCount(1);
});

it('räknar excluded och släpper aldrig in gratiscontainern när ett filter är satt', function () {
    [$user, $konto] = finsidaAnvandare(true);
    $fri = Account::factory()->create();
    $fri->users()->attach($user, ['role' => 'member']);
    $pro = Container::factory()->for($konto, 'account')->create();
    $gratis = Container::factory()->for($fri, 'account')->create();
    finsidaRad($pro, $user);
    finsidaRad($gratis, $user, ['amount' => 777]);

    actingAs($user)->get('/finances')->assertInertia(fn (Assert $p) => $p
        ->where('report.excluded', 1)
        ->has('rows.data', 2));

    actingAs($user)->get('/finances?from=2026-01-01')->assertInertia(fn (Assert $p) => $p
        ->where('report.excluded', 1)
        ->has('rows.data', 1)
        ->where('rows.data.0.container.ulid', $pro->ulid));

    actingAs($user)->get('/finances?container[]='.$gratis->ulid)->assertOk()->assertInertia(fn (Assert $p) => $p
        ->has('rows.data', 0));
});

it('grupperar nedbrytningen per container med två valda och per kategori med en, och förvalet är tolv månader', function () {
    [$user, $konto] = finsidaAnvandare(true);
    $a = Container::factory()->for($konto, 'account')->create();
    $b = Container::factory()->for($konto, 'account')->create();
    finsidaRad($a, $user);
    finsidaRad($b, $user);

    actingAs($user)->get('/finances?container[]='.$a->ulid.'&container[]='.$b->ulid)
        ->assertInertia(fn (Assert $p) => $p->where('report.breakdown.group_by', 'container'));

    actingAs($user)->get('/finances?container[]='.$a->ulid)
        ->assertInertia(fn (Assert $p) => $p->where('report.breakdown.group_by', 'category'));

    actingAs($user)->get('/finances')
        ->assertInertia(fn (Assert $p) => $p
            ->where('report.filter.range', '12m')
            ->where('report.filter.from', '2025-07-01')
            ->where('report.filter.to', '2026-06-15'));
});

it('låter sida 2 utan filter ha samma summor och hela all, utan from i länken', function () {
    [$user, $konto] = finsidaAnvandare(true);
    $fri = Account::factory()->create();
    $fri->users()->attach($user, ['role' => 'member']);
    $pro = Container::factory()->for($konto, 'account')->create();
    $gratis = Container::factory()->for($fri, 'account')->create();

    foreach (range(1, 60) as $i) {
        finsidaRad($pro, $user, ['incurred_on' => '2026-01-10']);
    }

    foreach (range(1, 30) as $i) {
        finsidaRad($gratis, $user, ['incurred_on' => '2026-01-10']);
    }

    $sida1 = actingAs($user)->get('/finances')->viewData('page')['props'];
    $sida2 = actingAs($user)->get('/finances?page=2')->viewData('page')['props'];

    expect($sida1['rows']['total'])->toBe(90)
        ->and($sida2['rows']['total'])->toBe(90)
        ->and($sida2['rows']['data'])->toHaveCount(40)
        ->and($sida2['totals'])->toBe($sida1['totals'])
        ->and($sida1['rows']['next_page_url'])->toContain('page=2')
        ->and($sida1['rows']['next_page_url'])->not->toContain('from')
        ->and($sida2['rows']['prev_page_url'])->not->toContain('from');

    $med = actingAs($user)->get('/finances?from=2026-01-01&to=2026-01-31')->viewData('page')['props'];

    expect($med['rows']['total'])->toBe(60)
        ->and($med['rows']['next_page_url'])->toContain('from=2026-01-01');
});

it('ritar sidlänkarna ur paginatorn och markerar Finances i menyn', function () {
    $sida = file_get_contents(resource_path('js/pages/Finances/Index.vue'));
    $meny = file_get_contents(resource_path('js/components/ShellSections.vue'));

    expect($sida)->toContain('rows.prev_page_url')->toContain('rows.next_page_url');
    expect(str_contains($sida, 'pageUrl'))->toBeFalse();

    // Markeringen: aria-current och aktiv bakgrund följer isCurrent, som
    // jämför sektionens href med sökvägen — /finances är alltså markerad där.
    expect($meny)->toContain("href: '/finances'")
        ->toContain('currentPath.value === section.href')
        ->toContain("aria-current=\"isCurrent(section) ? 'page' : undefined\"");
});

it('ritar containerns flik oförändrad och bryter långa namn på 375 px', function () {
    $tabell = file_get_contents(resource_path('js/components/TransactionTable.vue'));
    $sida = file_get_contents(resource_path('js/pages/Finances/Index.vue'));
    $flik = file_get_contents(resource_path('js/pages/Containers/Costs.vue'));

    // Utan show-container är wrap tom sträng: inga nya klasser på fliken.
    expect($tabell)->toContain("props.showContainer ? '[overflow-wrap:anywhere]' : ''")
        ->toContain('<td v-if="showContainer"');
    // Rubrikcellerna bryts också, annars rullar sexkolumnstabellen på 375 px.
    expect(preg_match_all('/<th [^>]*:class="\[[^"]*, wrap\]"/', $tabell))->toBe(6);
    expect(str_contains($flik, 'show-container'))->toBeFalse();

    // Sidan använder tabellen med kolumnen men inget overflow-x (GenomgangTest).
    expect($sida)->toMatch('/<TransactionTable\s+v-else\s+:rows="rows\.data"\s+show-container\s/');
    expect(str_contains($sida, 'overflow-x'))->toBeFalse();
});
