<?php

use App\Models\Account;
use App\Models\Category;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\ItemTransaction;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Transaction\ReportRange;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\withoutVite;

/*
 * M182 · ADR-0131 § En period för hela sidan. ReportRange, parametern `range`
 * och de tal Finances behöver (`totals`, `items`, `parent`), på containerns
 * flik och på /finances. Hjälparna har prefixet `period`.
 */

beforeEach(function () {
    withoutVite();
    // 00:30 den 1 januari i Stockholm, men fortfarande 2026 i UTC.
    Carbon::setTestNow(Carbon::parse('2026-12-31 23:30:00', 'UTC'));
});

afterEach(fn () => Carbon::setTestNow());

function periodAnvandare(string $tz = 'UTC', bool $pro = true): array
{
    $konto = Account::factory()->create();
    $user = User::factory()->create(['timezone' => $tz]);
    $konto->users()->attach($user, ['role' => 'owner']);

    if ($pro) {
        Subscription::factory()->for($konto)->for(Plan::where('code', 'pro')->firstOrFail())->create();
    }

    return [$user, $konto, Container::factory()->for($konto, 'account')->create()];
}

function periodItem(Container $container, User $user, ?Category $kategori = null): Item
{
    return Item::factory()->for($container, 'container')->create([
        'category_id' => $kategori?->id,
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $container->account_id,
    ]);
}

function periodRad(Item $item, int $belopp, string $datum, string $kind = 'expense', string $valuta = 'SEK'): ItemTransaction
{
    return ItemTransaction::factory()->for($item, 'item')->create([
        'kind' => $kind,
        'amount' => $belopp,
        'currency' => $valuta,
        'incurred_on' => $datum,
        'created_by_user_id' => $item->created_by_user_id,
        'created_by_account_id' => $item->created_by_account_id,
    ]);
}

function periodProps($response): array
{
    return $response->assertOk()->viewData('page')['props'];
}

it('ger rätt gränser för varje range i användarens tidszon, även runt ett årsskifte', function () {
    $stockholm = User::factory()->create(['timezone' => 'Europe/Stockholm']);
    $utc = User::factory()->create(['timezone' => 'UTC']);

    expect(ReportRange::resolve(['range' => 'month'], $stockholm))->toBe(['range' => 'month', 'from' => '2027-01-01', 'to' => '2027-01-01'])
        ->and(ReportRange::resolve(['range' => 'year'], $stockholm))->toBe(['range' => 'year', 'from' => '2027-01-01', 'to' => '2027-01-01'])
        ->and(ReportRange::resolve(['range' => '12m'], $stockholm))->toBe(['range' => '12m', 'from' => '2026-02-01', 'to' => '2027-01-01'])
        ->and(ReportRange::resolve(['range' => 'all'], $stockholm))->toBe(['range' => 'all', 'from' => null, 'to' => null])
        ->and(ReportRange::resolve(['range' => 'month'], $utc))->toBe(['range' => 'month', 'from' => '2026-12-01', 'to' => '2026-12-31'])
        ->and(ReportRange::resolve(['range' => 'year'], $utc))->toBe(['range' => 'year', 'from' => '2026-01-01', 'to' => '2026-12-31'])
        ->and(ReportRange::resolve(['range' => '12m'], $utc))->toBe(['range' => '12m', 'from' => '2026-01-01', 'to' => '2026-12-31']);
});

it('låter from och to vinna över range och lämnar en utelämnad gräns öppen', function () {
    $user = User::factory()->create(['timezone' => 'UTC']);

    expect(ReportRange::resolve(['range' => 'year', 'from' => '2025-03-01', 'to' => '2025-03-31'], $user))
        ->toBe(['range' => 'custom', 'from' => '2025-03-01', 'to' => '2025-03-31'])
        ->and(ReportRange::resolve(['range' => 'all', 'to' => '2024-12-31'], $user))
        ->toBe(['range' => 'custom', 'from' => null, 'to' => '2024-12-31'])
        ->and(ReportRange::resolve(['from' => '2025-03-01'], $user))
        ->toBe(['range' => 'custom', 'from' => '2025-03-01', 'to' => null]);
});

it('ger tolv månader utan parametrar på båda sidorna', function () {
    [$user, , $container] = periodAnvandare();
    $item = periodItem($container, $user);
    periodRad($item, 100, '2026-01-01');
    periodRad($item, 900, '2025-12-31');

    $flik = periodProps(actingAs($user)->get("/containers/{$container->ulid}/costs"));
    $finances = periodProps(actingAs($user)->get('/finances'));

    foreach ([$flik, $finances] as $props) {
        expect($props['report']['filter']['range'])->toBe('12m')
            ->and($props['report']['filter']['from'])->toBe('2026-01-01')
            ->and($props['report']['filter']['to'])->toBe('2026-12-31');
    }

    expect($flik['rows']['total'])->toBe(1)
        ->and($finances['rows']['total'])->toBe(1);
});

it('avvisar ett okänt range på fliken och gör det till inget filter på /finances', function () {
    [$user, , $container] = periodAnvandare();

    actingAs($user)->get("/containers/{$container->ulid}/costs?range=forever")->assertSessionHasErrors('range');

    $props = periodProps(actingAs($user)->get('/finances?range=forever'));
    expect($props['report']['filter']['range'])->toBe('12m');
});

it('låter totals vara oberoende av kind men följa övriga filter, och items summera till utgifterna', function () {
    [$user, , $container] = periodAnvandare();
    $a = periodItem($container, $user);
    $b = periodItem($container, $user);
    periodRad($a, 500, '2026-06-01');
    periodRad($b, 300, '2026-06-02');
    periodRad($b, 200, '2026-06-03', 'expense', 'EUR');
    periodRad($a, 1000, '2026-06-04', 'income');
    periodRad($a, 7000, '2025-01-01');

    $urls = [
        'flik' => "/containers/{$container->ulid}/costs?kind=income",
        'finances' => '/finances?kind=income',
    ];

    foreach ($urls as $url) {
        $report = periodProps(actingAs($user)->get($url))['report'];

        $totals = collect($report['totals'])->keyBy('currency');
        expect($totals['SEK']['expense'])->toBe(800)
            ->and($totals['SEK']['income'])->toBe(1000)
            ->and($totals['SEK']['net'])->toBe(200)
            ->and($totals['EUR']['expense'])->toBe(200);

        $perValuta = [];

        foreach ($report['items']['groups'] as $group) {
            foreach ($group['totals'] as $total) {
                $perValuta[$total['currency']] = ($perValuta[$total['currency']] ?? 0) + $total['amount'];
            }
        }

        ksort($perValuta);

        expect($perValuta)->toBe(['EUR' => 200, 'SEK' => 800]);
    }

    // Övriga filter följer: ett datumfilter flyttar totals.
    $finances = periodProps(actingAs($user)->get('/finances?from=2025-01-01&to=2025-01-31'))['report'];
    expect(collect($finances['totals'])->firstWhere('currency', 'SEK')['expense'])->toBe(7000);
});

it('räknar inte rader på items utanför omfånget i totals eller items', function () {
    [$user, , $container] = periodAnvandare();
    $utanfor = periodItem($container, $user);
    $innanfor = periodItem($container, $user);
    periodRad($innanfor, 111, '2026-06-01');
    periodRad($utanfor, 99999, '2026-06-02');

    $gast = User::factory()->create(['timezone' => 'UTC']);
    ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'item_id' => $innanfor->id,
        'grantee_type' => 'user',
        'grantee_id' => $gast->id,
        'level' => 'read',
        'kind' => 'guest',
        'granted_by_user_id' => $user->id,
    ]);

    $report = periodProps(actingAs($gast)->get("/containers/{$container->ulid}/costs"))['report'];

    expect($report['totals'][0]['expense'])->toBe(111)
        ->and($report['items']['groups'])->toHaveCount(1)
        ->and($report['items']['groups'][0]['totals'][0]['amount'])->toBe(111);
});

it('ger kategorierna i webbens rapport parent men API:ets svar inte', function () {
    [$user, , $container] = periodAnvandare();
    $motor = Category::factory()->for($container, 'container')->create(['name' => 'Motor']);
    $kyl = Category::factory()->for($container, 'container')->create(['name' => 'Kyl', 'parent_id' => $motor->id]);
    $item = periodItem($container, $user, $kyl);
    periodRad($item, 1000, '2026-06-01');

    foreach (["/containers/{$container->ulid}/costs", '/finances?container[]='.$container->ulid] as $url) {
        $keys = collect(periodProps(actingAs($user)->get($url))['report'][str_contains($url, 'finances') ? 'breakdown' : 'category']['groups'])
            ->keyBy('key.name');

        expect($keys['Kyl']['key']['parent'])->toBe($motor->ulid)
            ->and($keys['Motor']['key']['parent'])->toBeNull();
    }

    // Föräldern raderad: parent är null.
    $motor->delete();
    $grupper = collect(periodProps(actingAs($user)->get("/containers/{$container->ulid}/costs"))['report']['category']['groups'])->keyBy('key.name');
    expect($grupper['Kyl']['key']['parent'])->toBeNull();

});

it('ger inte API:ets category-grupper någon parent, inte ens med tree i frågan', function () {
    [$account, $apiUser, $headers, $apiContainer] = rapportProKontext();
    $apiMotor = Category::factory()->for($apiContainer, 'container')->create(['name' => 'Motor']);
    $apiKyl = Category::factory()->for($apiContainer, 'container')->create(['name' => 'Kyl', 'parent_id' => $apiMotor->id]);
    rapportKostnad(rapportItem($apiContainer, $account, $apiUser, ['category_id' => $apiKyl->id]), ['amount' => 5]);

    $api = getJson("/api/containers/{$apiContainer->ulid}/costs/report?group_by=category&tree=1", $headers)->assertOk();

    foreach ($api->json('data.groups') as $group) {
        expect($group['key'])->not->toHaveKey('parent');
    }
});

it('ger en gratisanvändare report null, alla rader och inget fel vid range', function () {
    [$user, , $container] = periodAnvandare('UTC', false);
    $item = periodItem($container, $user);
    periodRad($item, 100, '2020-01-01');

    foreach (['year', 'nonsense'] as $range) {
        $flik = periodProps(actingAs($user)->get("/containers/{$container->ulid}/costs?range={$range}"));
        $finances = periodProps(actingAs($user)->get("/finances?range={$range}"));

        expect($flik['report'])->toBeNull()
            ->and($flik['rows']['total'])->toBe(1)
            ->and($finances['report'])->toBeNull()
            ->and($finances['rows']['total'])->toBe(1);
    }
});

it('visar på /finances utan filter rader ur containrar utanför rapporten, men bara rapportens med range=year', function () {
    [$user, $konto, $pro] = periodAnvandare();
    $fri = Account::factory()->create();
    $fri->users()->attach($user, ['role' => 'member']);
    $gratis = Container::factory()->for($fri, 'account')->create();

    periodRad(periodItem($pro, $user), 100, '2026-06-01');
    periodRad(periodItem($gratis, $user), 200, '2026-06-02');
    periodRad(periodItem($gratis, $user), 300, '2025-01-01');

    $utan = periodProps(actingAs($user)->get('/finances'));
    $aret = periodProps(actingAs($user)->get('/finances?range=year'));

    expect($utan['rows']['total'])->toBe(2)
        ->and($aret['rows']['total'])->toBe(1)
        ->and($aret['rows']['data'][0]['container']['ulid'])->toBe($pro->ulid);
});

it('ger raderna item.category och ökar inte frågorna med antalet rader', function () {
    [$user, , $container] = periodAnvandare();
    $kategori = Category::factory()->for($container, 'container')->create(['name' => 'Motor']);
    $raderad = Category::factory()->for($container, 'container')->create(['name' => 'Gammal']);
    $med = periodItem($container, $user, $kategori);
    $utan = periodItem($container, $user, $raderad);
    periodRad($med, 100, '2026-06-01');
    periodRad($utan, 100, '2026-06-02');
    $raderad->delete();

    $frågor = static function (string $url) use ($user): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        periodProps(actingAs($user)->get($url));

        return count(DB::getQueryLog());
    };

    foreach (["/containers/{$container->ulid}/costs", '/finances'] as $url) {
        $rader = collect(periodProps(actingAs($user)->get($url))['rows']['data'])->keyBy(fn ($r) => $r['item']['ulid']);

        expect($rader[$med->ulid]['item']['category'])->toBe('Motor')
            ->and($rader[$utan->ulid]['item']['category'])->toBeNull();

        $få = $frågor($url);

        foreach (range(1, 10) as $i) {
            periodRad(periodItem($container, $user, $kategori), 5, '2026-06-03');
        }

        expect($frågor($url))->toBe($få);
    }
});

it('behåller perioden på sida två', function () {
    [$user, , $container] = periodAnvandare();
    $item = periodItem($container, $user);

    foreach (range(1, 60) as $i) {
        periodRad($item, 10, '2026-06-01');
    }

    $finances = periodProps(actingAs($user)->get('/finances?range=year'));
    expect($finances['rows']['next_page_url'])->toContain('range=year');

    $flik = periodProps(actingAs($user)->get("/containers/{$container->ulid}/costs?range=year&page=2"));
    expect($flik['report']['filter']['range'])->toBe('year')
        ->and($flik['rows']['current_page'])->toBe(2);

    $vy = File::get(resource_path('js/pages/Containers/Costs.vue'));
    expect($vy)->toContain("params.set('range', range)")
        ->toContain("range !== 'custom' && range !== '12m'");
});
