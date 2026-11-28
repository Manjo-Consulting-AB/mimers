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

it('grupperar nedbrytningen per container med två valda och per kategori med en', function () {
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
            ->where('report.filter.from', '2026-06-01')
            ->where('report.filter.to', '2026-06-30'));
});
