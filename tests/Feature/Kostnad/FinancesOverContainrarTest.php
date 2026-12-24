<?php

use App\Actions\Transaction\ListAccessibleTransactions;
use App\Actions\Transaction\ResolveFinanceScopes;
use App\Http\Requests\Transaction\FinanceFilterRequest;
use App\Models\Account;
use App\Models\Category;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\ItemTransaction;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Transaction\CostReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Issue 1805 · Finances över hela kontot, backend — ADR-0103. Hjälparna är
 * namnrymda (`fin*`) eftersom Pest delar global namnrymd mellan testfilerna.
 */

beforeEach(fn () => Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00', 'UTC')));

afterEach(fn () => Carbon::setTestNow());

function finContainer(Account $konto, string $namn = 'C'): Container
{
    return Container::factory()->for($konto, 'account')->create(['name' => $namn]);
}

function finRad(Container $container, User $user, array $attribut = [], ?Item $item = null): ItemTransaction
{
    $item ??= Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $container->account_id,
    ]);

    return ItemTransaction::factory()->for($item, 'item')->create(array_merge([
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $container->account_id,
    ], $attribut));
}

function finPro(Account $konto): void
{
    Subscription::factory()->for($konto)->for(Plan::where('code', 'pro')->firstOrFail())->create();
}

function finDela(Container $container, User $user): void
{
    beviljaAccess($container, $user, 'read', 'guest');
}

function finScopes(User $user): array
{
    return app()->build(ResolveFinanceScopes::class)->handle($user->fresh());
}

it('räknar två valutor över två containrar och nedbrytningen summerar till utgiftstotalen', function () {
    [$konto, $user] = kontoMedMedlem();
    viloGePro($konto);
    $a = finContainer($konto, 'Alfa');
    $b = finContainer($konto, 'Beta');
    finRad($a, $user, ['kind' => 'expense', 'amount' => 1000, 'currency' => 'SEK']);
    finRad($a, $user, ['kind' => 'income', 'amount' => 400, 'currency' => 'SEK']);
    finRad($b, $user, ['kind' => 'expense', 'amount' => 700, 'currency' => 'EUR']);

    $svar = app(CostReport::class)->financesForContainers(finScopes($user)['all']);

    expect($svar['totals'])->toBe([
        ['currency' => 'EUR', 'amount' => 700, 'count' => 1, 'income' => 0, 'net' => -700],
        ['currency' => 'SEK', 'amount' => 1000, 'count' => 1, 'income' => 400, 'net' => -600],
    ]);

    $perValuta = [];
    foreach ($svar['breakdown'] as $grupp) {
        expect($grupp['key'])->toHaveKeys(['ulid', 'name']);
        foreach ($grupp['totals'] as $t) {
            $perValuta[$t['currency']] = ($perValuta[$t['currency']] ?? 0) + $t['amount'];
        }
    }
    ksort($perValuta);
    expect($perValuta)->toBe(['EUR' => 700, 'SEK' => 1000]);
    expect(array_column(array_column($svar['breakdown'], 'key'), 'name'))->toBe(['Alfa', 'Beta']);
});

it('ger I år i samma form och bara årets rader', function () {
    [$konto, $user] = kontoMedMedlem();
    $a = finContainer($konto);
    finRad($a, $user, ['kind' => 'expense', 'amount' => 100, 'currency' => 'SEK', 'incurred_on' => '2026-03-01']);
    finRad($a, $user, ['kind' => 'expense', 'amount' => 900, 'currency' => 'SEK', 'incurred_on' => '2025-03-01']);

    $svar = app(CostReport::class)->yearForContainers(finScopes($user)['all'], '2026');

    expect($svar['totals'][0]['amount'])->toBe(100);
    expect($svar['breakdown'])->toHaveCount(1);
});

it('delad container från gratiskonto är med i all men inte i reportable, även när användaren har Pro', function () {
    [$eget, $user] = kontoMedMedlem();
    finPro($eget);
    [$ägare] = kontoMedMedlem();
    $delad = finContainer($ägare, 'Delad');
    finDela($delad, $user);
    finContainer($eget, 'Egen');

    $s = finScopes($user);

    expect($s['all'])->toHaveCount(2);
    expect($s['reportable'])->toHaveCount(1);
    expect($s['reportable'])->not->toHaveKey($delad->id);
    expect($s['excluded'])->toBe(1);
});

it('delad container från Pro-konto är med i reportable när användarens konto är gratis', function () {
    [$eget, $user] = kontoMedMedlem();
    [$ägare] = kontoMedMedlem();
    finPro($ägare);
    $delad = finContainer($ägare);
    finDela($delad, $user);
    finContainer($eget);

    $s = finScopes($user);

    expect($s['reportable'])->toHaveKey($delad->id);
    expect($s['reportable'])->toHaveCount(1);
    expect($s['excluded'])->toBe(1);
});

it('räknar och listar inte en rad på ett item användaren saknar åtkomst till', function () {
    [$ägare, $ägarAnv] = kontoMedMedlem();
    [, $gäst] = kontoMedMedlem();
    $container = finContainer($ägare);
    $synligt = Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $ägarAnv->id, 'created_by_account_id' => $ägare->id,
    ]);
    $dolt = Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $ägarAnv->id, 'created_by_account_id' => $ägare->id,
    ]);
    ContainerAccess::factory()->create([
        'container_id' => $container->id, 'item_id' => $synligt->id,
        'grantee_type' => 'user', 'grantee_id' => $gäst->id, 'level' => 'read', 'kind' => 'guest',
        'granted_by_user_id' => $ägarAnv->id,
    ]);
    finRad($container, $ägarAnv, ['kind' => 'expense', 'amount' => 100], $synligt);
    finRad($container, $ägarAnv, ['kind' => 'expense', 'amount' => 5000], $dolt);

    $scopes = finScopes($gäst)['all'];

    expect(app(CostReport::class)->financesForContainers($scopes)['totals'][0]['amount'])->toBe(100);
    $sida = app(ListAccessibleTransactions::class)->handle($gäst, $scopes);
    expect($sida->total())->toBe(1);
    expect($sida->items()[0]['amount'])->toBe(100);
});

it('en container-ULID utanför omfången ger en tom rapport utan fel', function () {
    [$konto, $user] = kontoMedMedlem();
    finContainer($konto);
    finRad(Container::first(), $user, ['amount' => 100]);
    [$annat, $annan] = kontoMedMedlem();
    $främmande = finContainer($annat);
    finRad($främmande, $annan, ['amount' => 999]);

    $rapport = app(CostReport::class)->buildForContainers(
        finScopes($user)['all'],
        ['group_by' => 'container', 'container' => [$främmande->ulid]],
    );

    expect($rapport['groups'])->toBe([]);
    expect($rapport['totals'])->toBe([]);
    expect(app(ListAccessibleTransactions::class)->handle($user, finScopes($user)['all'], ['container' => [$främmande->ulid]])->total())->toBe(0);
});

it('ignorerar kategorifiltret med två containrar och group_by=category blir container', function () {
    [$konto, $user] = kontoMedMedlem();
    viloGePro($konto);
    $a = finContainer($konto, 'Alfa');
    $b = finContainer($konto, 'Beta');
    $kategori = Category::factory()->for($a, 'container')->create();
    $item = Item::factory()->for($a, 'container')->create([
        'category_id' => $kategori->id, 'created_by_user_id' => $user->id, 'created_by_account_id' => $konto->id,
    ]);
    finRad($a, $user, ['kind' => 'expense', 'amount' => 100], $item);
    finRad($b, $user, ['kind' => 'expense', 'amount' => 200]);
    $scopes = finScopes($user)['all'];

    $rapport = app(CostReport::class)->buildForContainers($scopes, ['group_by' => 'category', 'category' => $kategori->ulid]);

    expect($rapport['group_by'])->toBe('container');
    expect($rapport['totals'][0]['amount'])->toBe(300);
    expect(app(ListAccessibleTransactions::class)->handle($user, $scopes, ['category' => $kategori->ulid])->total())->toBe(2);

    // Med exakt en container kvar gäller kategorin.
    $en = app(CostReport::class)->buildForContainers($scopes, [
        'group_by' => 'category', 'category' => $kategori->ulid, 'container' => [$a->ulid],
    ]);
    expect($en['group_by'])->toBe('category');
    expect($en['totals'][0]['amount'])->toBe(100);
});

it('comparisonForContainers jämför mot lika lång föregående period', function () {
    [$konto, $user] = kontoMedMedlem();
    viloGePro($konto);
    $a = finContainer($konto);
    $b = finContainer($konto);
    finRad($a, $user, ['kind' => 'expense', 'amount' => 150, 'currency' => 'SEK', 'incurred_on' => '2026-04-10']);
    finRad($b, $user, ['kind' => 'expense', 'amount' => 50, 'currency' => 'SEK', 'incurred_on' => '2026-04-20']);
    finRad($a, $user, ['kind' => 'expense', 'amount' => 100, 'currency' => 'SEK', 'incurred_on' => '2026-03-10']);

    $jämförelse = app(CostReport::class)->comparisonForContainers(finScopes($user)['all'], [
        'from' => '2026-04-01', 'to' => '2026-04-30', 'kind' => 'expense',
    ]);

    expect($jämförelse)->toBe([['currency' => 'SEK', 'current' => 200, 'previous' => 100, 'percent' => 100]]);
});

it('build och comparison för en container ger samma svar som buildForContainers med en container', function () {
    [$konto, $user] = kontoMedMedlem();
    $a = finContainer($konto);
    finRad($a, $user, ['kind' => 'expense', 'amount' => 150, 'incurred_on' => '2026-04-10']);
    finRad($a, $user, ['kind' => 'income', 'amount' => 20, 'incurred_on' => '2026-03-10']);
    $scopes = finScopes($user)['all'];
    $params = ['group_by' => 'item', 'from' => '2026-03-01', 'to' => '2026-04-30'];
    $rapport = app(CostReport::class);

    expect($rapport->build($a, $params, $scopes[$a->id]))->toBe($rapport->buildForContainers($scopes, $params));
    expect($rapport->comparison($a, $params, $scopes[$a->id]))->toBe($rapport->comparisonForContainers($scopes, $params));
});

it('antalet frågor för ResolveFinanceScopes växer inte med antalet containrar', function () {
    [$eget, $user] = kontoMedMedlem();
    [$ägare] = kontoMedMedlem();
    finPro($ägare);
    finContainer($eget);
    finDela(finContainer($ägare), $user);

    $räkna = function () use ($user): int {
        $u = $user->fresh();
        $u->load('accounts');
        app()->forgetScopedInstances();
        app(ResolveFinanceScopes::class)->handle($u);
        app()->forgetScopedInstances();
        $n = 0;
        DB::listen(function () use (&$n): void {
            $n++;
        });
        app(ResolveFinanceScopes::class)->handle($u);

        return $n;
    };

    $före = $räkna();

    foreach (range(1, 4) as $i) {
        finContainer($eget);
        finDela(finContainer($ägare), $user);
    }

    expect($räkna())->toBe($före);
});

it('FinanceFilterRequest släpper oläsbara värden i stället för att ge fel', function () {
    [, $user] = kontoMedMedlem();
    $ulid = (string) Str::ulid();

    $request = FinanceFilterRequest::create('/finances', 'GET', [
        'from' => 'inte-ett-datum', 'category' => 'x', 'container' => ['x', $ulid, 5],
    ]);
    $request->setContainer(app())->setRedirector(app('redirect'));
    $request->validateResolved();

    $data = $request->validated();
    expect($data['container'])->toBe([$ulid]);
    expect($data['from'])->toBeNull();
    expect($data['category'])->toBeNull();
});
