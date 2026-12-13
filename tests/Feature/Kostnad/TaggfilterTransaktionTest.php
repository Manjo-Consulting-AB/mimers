<?php

use App\Actions\Transaction\SyncTransactionTags;
use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemTransaction;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\withoutVite;

/*
 * Issue 715 · M155 Taggar på transaktioner · [[ADR-0124 Taggar på
 * transaktioner]] § 4 och 5: taggfiltret träffar transaktionen eller itemet,
 * och grupperingen per tagg räknar transaktionen en gång i varje tagg.
 * Prefixet är `tft`.
 */

beforeEach(function () {
    withoutVite();
    Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00', 'UTC'));
});

afterEach(fn () => Carbon::setTestNow());

/**
 * @return array{0: Account, 1: User, 2: array<string, string>, 3: Container}
 */
function tftMiljo(bool $pro = true): array
{
    [$account, $user, $headers] = kontoMedMedlem();

    if ($pro) {
        Subscription::factory()->for($account)->for(Plan::where('code', 'pro')->firstOrFail())->create();
    }

    $container = Container::factory()->for($account, 'account')->create();

    return [$account, $user, $headers, $container];
}

function tftTagg(Container $container, string $namn, ?string $color = null): Tag
{
    return Tag::factory()->for($container, 'container')->create(['name' => $namn, 'color' => $color]);
}

/**
 * En transaktion på 1000 öre med egna taggar, på ett nytt item med egna taggar.
 *
 * @param  list<Tag>  $egna
 * @param  list<Tag>  $itemets
 */
function tftRad(Container $container, User $user, string $namn, array $egna = [], array $itemets = []): ItemTransaction
{
    $item = Item::factory()->for($container, 'container')->create([
        'name' => $namn,
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $container->account_id,
    ]);
    $item->tags()->attach(array_map(fn (Tag $tagg): int => $tagg->id, $itemets));

    $rad = ItemTransaction::factory()->for($item, 'item')->create([
        'container_id' => $container->id,
        'description' => $namn,
        'kind' => 'expense',
        'amount' => 1000,
        'currency' => 'SEK',
        'incurred_on' => '2026-06-10',
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $container->account_id,
    ]);
    app(SyncTransactionTags::class)->handle($rad, array_map(fn (Tag $tagg): string => $tagg->ulid, $egna));

    return $rad;
}

/**
 * @param  list<Tag>  $taggar
 */
function tftQuery(array $taggar): string
{
    return implode('&', array_map(fn (Tag $tagg): string => 'tags[]='.$tagg->ulid, $taggar));
}

/**
 * @return array<string, mixed>
 */
function tftProps(User $user, string $url): array
{
    return actingAs($user)->get($url)->assertOk()->viewData('page')['props'];
}

/**
 * @param  array<string, mixed>  $props
 * @return list<string>
 */
function tftNamn(array $props): array
{
    $namn = array_column($props['rows']['data'], 'description');
    sort($namn);

    return $namn;
}

it('träffar en transaktion som själv bär taggen eller vars item gör det', function () {
    [, $user, $headers, $container] = tftMiljo();
    $a = tftTagg($container, 'A');
    tftRad($container, $user, 'Egen', [$a]);
    tftRad($container, $user, 'Itemets', [], [$a]);
    tftRad($container, $user, 'Ingen');

    $svar = getJson("/api/containers/{$container->ulid}/costs/report?group_by=item&".tftQuery([$a]), $headers)->assertOk();

    expect(collect($svar->json('data.groups'))->pluck('key.name')->sort()->values()->all())->toBe(['Egen', 'Itemets'])
        ->and($svar->json('data.totals.0.amount'))->toBe(2000);
});

it('kombinerar flera taggar med OCH över transaktionen och itemet', function () {
    [, $user, $headers, $container] = tftMiljo();
    $a = tftTagg($container, 'A');
    $b = tftTagg($container, 'B');
    tftRad($container, $user, 'Delad', [$a], [$b]);
    tftRad($container, $user, 'Bara A', [$a]);
    tftRad($container, $user, 'Bara B', [], [$b]);

    $svar = getJson("/api/containers/{$container->ulid}/costs/report?group_by=item&".tftQuery([$a, $b]), $headers)->assertOk();

    expect(collect($svar->json('data.groups'))->pluck('key.name')->all())->toBe(['Delad']);
});

it('group_by=tag räknar en transaktion en gång per tagg, och null-gruppen bara otaggade', function () {
    [, $user, $headers, $container] = tftMiljo();
    $a = tftTagg($container, 'A');
    $b = tftTagg($container, 'B');
    $borta = tftTagg($container, 'Borta');
    tftRad($container, $user, 'Dubbel A', [$a], [$a]);
    tftRad($container, $user, 'Delad', [$a], [$b]);
    tftRad($container, $user, 'Otaggad');
    tftRad($container, $user, 'Raderad', [$borta], [$borta]);
    $borta->delete();

    $svar = getJson("/api/containers/{$container->ulid}/costs/report?group_by=tag", $headers)->assertOk();

    $grupper = collect($svar->json('data.groups'))
        ->mapWithKeys(fn (array $grupp): array => [
            $grupp['key']['name'] ?? '-' => [$grupp['totals'][0]['count'], $grupp['totals'][0]['amount']],
        ])->all();

    expect($grupper)->toEqual(['A' => [2, 2000], 'B' => [1, 1000], '-' => [2, 2000]])
        ->and($svar->json('data.totals.0.count'))->toBe(4);
});

it('filtrerar containerns Finances med tags[] och listar containerns levande taggar', function () {
    [, $user,, $container] = tftMiljo();
    $zink = tftTagg($container, 'Zink', '#ff0000');
    $alg = tftTagg($container, 'Alger');
    tftTagg($container, 'Borta')->delete();
    tftRad($container, $user, 'Egen', [$zink]);
    tftRad($container, $user, 'Itemets', [], [$zink]);
    tftRad($container, $user, 'Ingen', [$alg]);

    $url = "/containers/{$container->ulid}/costs";
    $props = tftProps($user, "{$url}?from=2026-06-01&to=2026-06-30&".tftQuery([$zink]));

    expect(tftNamn($props))->toBe(['Egen', 'Itemets'])
        ->and($props['report']['period']['totals'][0]['amount'])->toBe(2000)
        ->and($props['report']['category']['totals'][0]['amount'])->toBe(2000)
        ->and($props['report']['comparison'][0]['current'])->toBe(2000)
        ->and($props['report']['filter']['tags'])->toBe([$zink->ulid])
        ->and($props['filterOptions']['tags'])->toBe([
            ['ulid' => $alg->ulid, 'name' => 'Alger', 'color' => null],
            ['ulid' => $zink->ulid, 'name' => 'Zink', 'color' => '#ff0000'],
        ]);
});

it('svarar 422 på en okänd tagg på containerns Finances', function () {
    [$account, $user,, $container] = tftMiljo();
    $annan = Container::factory()->for($account, 'account')->create();
    $frammande = tftTagg($annan, 'Annan');
    $borta = tftTagg($container, 'Borta');
    $borta->delete();

    foreach ([$frammande, $borta] as $tagg) {
        actingAs($user)->getJson("/containers/{$container->ulid}/costs?".tftQuery([$tagg]))
            ->assertStatus(422);

        // En sidladdning får Laravels vanliga formfel (ADR-0020).
        actingAs($user)->get("/containers/{$container->ulid}/costs?".tftQuery([$tagg]))
            ->assertSessionHasErrors('tags.0');
    }
});

it('ignorerar tags[] på containerns Finances utan cost_reports', function () {
    [, $user,, $container] = tftMiljo(pro: false);
    $a = tftTagg($container, 'A');
    tftRad($container, $user, 'Egen', [$a]);
    tftRad($container, $user, 'Ingen');

    $props = tftProps($user, "/containers/{$container->ulid}/costs?".tftQuery([$a]));

    expect(tftNamn($props))->toBe(['Egen', 'Ingen'])
        ->and($props['report'])->toBeNull()
        ->and($props['filterOptions'])->toBeNull();
});

it('filtrerar /finances med tags[] och listar taggarna när exakt en container är vald', function () {
    [$account, $user,, $container] = tftMiljo();
    $annan = Container::factory()->for($account, 'account')->create();
    $a = tftTagg($container, 'A', '#00ff00');
    tftRad($container, $user, 'Egen', [$a]);
    tftRad($container, $user, 'Itemets', [], [$a]);
    tftRad($container, $user, 'Ingen');
    tftRad($annan, $user, 'Annan');

    $val = [['ulid' => $a->ulid, 'name' => 'A', 'color' => '#00ff00']];

    $en = tftProps($user, "/finances?container[]={$container->ulid}&".tftQuery([$a]).'&tags[]=skräp');

    expect(tftNamn($en))->toBe(['Egen', 'Itemets'])
        ->and($en['report']['filter']['tags'])->toBe([$a->ulid])
        ->and($en['report']['period']['totals'][0]['amount'])->toBe(2000)
        ->and($en['report']['breakdown']['totals'][0]['amount'])->toBe(2000)
        ->and($en['report']['comparison'][0]['current'])->toBe(2000)
        ->and($en['tagOptions'])->toBe($val);

    $tva = tftProps($user, "/finances?container[]={$container->ulid}&container[]={$annan->ulid}&".tftQuery([$a]));

    expect(tftNamn($tva))->toBe(['Annan', 'Egen', 'Ingen', 'Itemets'])
        ->and($tva['report']['period']['totals'][0]['amount'])->toBe(4000)
        ->and($tva['tagOptions'])->toBe([]);
});

it('ger tom tagOptions på /finances utan rapport', function () {
    [, $user,, $container] = tftMiljo(pro: false);
    $a = tftTagg($container, 'A');
    tftRad($container, $user, 'Egen', [$a]);
    tftRad($container, $user, 'Ingen');

    $props = tftProps($user, '/finances?'.tftQuery([$a]));

    expect(tftNamn($props))->toBe(['Egen', 'Ingen'])
        ->and($props['tagOptions'])->toBe([]);
});

it('ställer lika många frågor oavsett antalet taggar i filtret och antalet rader', function () {
    [, $user, $headers, $container] = tftMiljo();
    $a = tftTagg($container, 'A');
    $b = tftTagg($container, 'B');
    $c = tftTagg($container, 'C');
    tftRad($container, $user, 'Första', [$a, $b, $c]);

    $urlar = fn (array $taggar): array => [
        "/api/containers/{$container->ulid}/costs/report?group_by=tag&".tftQuery($taggar),
        "/containers/{$container->ulid}/costs?".tftQuery($taggar),
        "/finances?container[]={$container->ulid}&".tftQuery($taggar),
    ];

    $rakna = function (array $taggar) use ($urlar, $user, $headers): array {
        return array_map(function (string $url) use ($user, $headers): int {
            DB::flushQueryLog();
            DB::enableQueryLog();

            str_starts_with($url, '/api/')
                ? getJson($url, $headers)->assertOk()
                : actingAs($user)->get($url)->assertOk();

            $antal = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $antal;
        }, $urlar($taggar));
    };

    // En värmande runda, så att engångsläsningar inte räknas i den första.
    $rakna([$a]);
    $en = $rakna([$a]);

    foreach (range(1, 4) as $i) {
        tftRad($container, $user, "Rad {$i}", [$a, $b], [$c]);
    }

    expect($rakna([$a, $b, $c]))->toBe($en);
});
