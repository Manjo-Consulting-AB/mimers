<?php

use App\Models\Container;
use App\Models\Item;
use App\Models\Tag;
use App\Models\User;
use App\Support\Sort\NameOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\withoutVite;

/*
 * M185 · issue 852 · ADR-0134 § 1–3. Se App\Support\Sort\NameOrder,
 * App\Models\Item::scopeOrderByRelevance() och
 * App\Http\Controllers\SearchController::afterCursor().
 *
 * "Klart när":
 * - med `sv-SE` blir ordningen Apa, Bar, Zebra, Ångpanna, Äpple, Ö i
 *   containrarnas lista, objektlistan, sökningen och en lista som sorteras i PHP
 * - med `en-US` är ordningen som förut
 * - en användare utan valt format får svensk ordning när appen är på svenska
 * - *Visa fler* i sökningen ger varje träff exakt en gång med å, ä och ö
 */

const NAMNORDNING_BLANDAT = ['Ö', 'Äpple', 'Zebra', 'Apa', 'Ångpanna', 'Bar'];
// Den internationella ordningen i PHP, samma som databasens `utf8mb4_unicode_ci`.
const NAMNORDNING_UNICODE = ['Ångpanna', 'Apa', 'Äpple', 'Bar', 'Ö', 'Zebra'];
const NAMNORDNING_SVENSK = ['Apa', 'Bar', 'Zebra', 'Ångpanna', 'Äpple', 'Ö'];

/**
 * Den internationella ordningen "som förut": databasens egen jämförelse av
 * namnen, utan någon kollation i frågan. I MariaDB räknas å och ä som a och ö
 * som o; sqlite jämför teckenkoder. Provet ska bara bevisa att en-US inte
 * ändrar det, så förväntan läses ur samma databas.
 *
 * @return list<string>
 */
function namnordningForut(): array
{
    DB::statement('create temporary table if not exists namnordning_forut (name varchar(50))');
    DB::table('namnordning_forut')->delete();

    foreach (NAMNORDNING_BLANDAT as $namn) {
        DB::table('namnordning_forut')->insert(['name' => $namn]);
    }

    return DB::table('namnordning_forut')->orderBy('name')->pluck('name')->all();
}

function namnordningAnvandare(?string $format): array
{
    [$account, $user, $headers] = kontoMedMedlem();
    $user->forceFill(['format_locale' => $format])->save();

    return [$account, $user->fresh(), $headers];
}

/**
 * @return list<string>
 */
function namnordningNamn(TestResponse $svar): array
{
    return array_map(static fn (array $rad): string => $rad['name'], $svar->json('data'));
}

it('sorterar containrarna i svensk ordning med sv-SE', function () {
    [$account, , $headers] = namnordningAnvandare('sv-SE');

    foreach (NAMNORDNING_BLANDAT as $namn) {
        Container::factory()->for($account)->create(['name' => $namn]);
    }

    expect(namnordningNamn(getJson('/api/containers', $headers)))->toBe(NAMNORDNING_SVENSK);
});

it('sorterar containrarna som förut med en-US', function () {
    [$account, , $headers] = namnordningAnvandare('en-US');

    foreach (NAMNORDNING_BLANDAT as $namn) {
        Container::factory()->for($account)->create(['name' => $namn]);
    }

    expect(namnordningNamn(getJson('/api/containers', $headers)))->toBe(namnordningForut());
});

it('sorterar objektlistan efter formatet', function (string $format) {

    $väntat = $format === 'sv-SE' ? NAMNORDNING_SVENSK : namnordningForut();
    [$account, , $headers] = namnordningAnvandare($format);
    $container = Container::factory()->for($account)->create();

    foreach (NAMNORDNING_BLANDAT as $namn) {
        Item::factory()->for($container, 'container')->create(['name' => $namn]);
    }

    expect(namnordningNamn(getJson("/api/containers/{$container->ulid}/items", $headers)))->toBe($väntat);

})->with(['sv-SE', 'en-US']);

it('sorterar en lista i PHP efter formatet', function (string $format) {

    $väntat = $format === 'sv-SE' ? NAMNORDNING_SVENSK : NAMNORDNING_UNICODE;
    [$account, , $headers] = namnordningAnvandare($format);
    $container = Container::factory()->for($account)->create();
    $item = Item::factory()->for($container, 'container')->create();

    foreach (NAMNORDNING_BLANDAT as $namn) {
        $item->tags()->attach(Tag::factory()->for($container, 'container')->create(['name' => $namn])->id);
    }

    $svar = getJson("/api/containers/{$container->ulid}/items/{$item->ulid}", $headers);

    expect(array_column($svar->json('data.tags'), 'name'))->toBe($väntat);

})->with(['sv-SE', 'en-US']);

it('sorterar sökningen efter formatet', function (string $format) {
    withoutVite();

    $väntat = $format === 'sv-SE' ? NAMNORDNING_SVENSK : namnordningForut();
    [$account, $user] = namnordningAnvandare($format);
    $container = Container::factory()->for($account)->create();

    foreach (NAMNORDNING_BLANDAT as $namn) {
        Item::factory()->for($container, 'container')->create(['name' => $namn, 'notes' => 'sorteringsord']);
    }

    $namn = array_map(
        static fn (array $rad): string => $rad['name'],
        actingAs($user)->get('/search?q=sorteringsord')->assertOk()->inertiaProps()['results'],
    );

    expect($namn)->toBe($väntat);

})->with(['sv-SE', 'en-US']);

it('ger svensk ordning utan valt format när appen är på svenska', function () {
    [$account, $user, $headers] = namnordningAnvandare(null);
    $user->forceFill(['locale' => 'sv_SE'])->save();
    config(['languages.swedish_testers' => [mb_strtolower($user->email)]]);

    foreach (NAMNORDNING_BLANDAT as $namn) {
        Container::factory()->for($account)->create(['name' => $namn]);
    }

    expect(NameOrder::orderFor($user->fresh()))->toBe('swedish');
    expect(namnordningNamn(getJson('/api/containers', $headers)))->toBe(NAMNORDNING_SVENSK);

    // Appen på engelska ger den internationella ordningen.
    $user->forceFill(['locale' => 'en_GB'])->save();

    expect(NameOrder::orderFor($user->fresh()))->toBe(NameOrder::INTERNATIONAL);
});

it('väljer ordning efter tabellen i ADR-0134 § 1', function () {
    $med = fn (?string $format): User => User::factory()->make(['format_locale' => $format]);

    expect(NameOrder::orderFor(null))->toBe(NameOrder::INTERNATIONAL);
    expect(NameOrder::orderFor($med('sv-SE')))->toBe('swedish');
    expect(NameOrder::orderFor($med('fi-FI')))->toBe('swedish');
    expect(NameOrder::orderFor($med('nb-NO')))->toBe('danish');
    expect(NameOrder::orderFor($med('da-DK')))->toBe('danish');
    expect(NameOrder::orderFor($med('es-ES')))->toBe('spanish');
    expect(NameOrder::orderFor($med('de-DE')))->toBe(NameOrder::INTERNATIONAL);
    expect(NameOrder::orderFor($med('en-GB')))->toBe(NameOrder::INTERNATIONAL);
});

it('sorterar dansk och spansk ordning i databasen och i PHP', function () {
    $dansk = User::factory()->make(['format_locale' => 'da-DK']);
    $spansk = User::factory()->make(['format_locale' => 'es-ES']);

    // Dansk: å efter ø efter æ efter z. Spansk: ñ efter n.
    expect(NameOrder::sortBy(collect(['Å', 'Ø', 'Æ', 'Z', 'A']), $dansk, fn (string $n): string => $n)->values()->all())
        ->toBe(['A', 'Z', 'Æ', 'Ø', 'Å']);
    expect(NameOrder::sortBy(collect(['Ñu', 'Oso', 'Nube', 'Zeta']), $spansk, fn (string $n): string => $n)->values()->all())
        ->toBe(['Nube', 'Ñu', 'Oso', 'Zeta']);

    DB::statement('create table namnordning_prov (name text)');

    foreach (['Å', 'Ø', 'Æ', 'Z', 'A', 'Ñu', 'Nube', 'Oso'] as $namn) {
        DB::table('namnordning_prov')->insert(['name' => $namn]);
    }

    $iDatabasen = fn (User $user): array => NameOrder::orderBy(DB::table('namnordning_prov'), $user, 'name')->pluck('name')->all();

    expect(array_values(array_intersect($iDatabasen($dansk), ['A', 'Z', 'Æ', 'Ø', 'Å'])))->toBe(['A', 'Z', 'Æ', 'Ø', 'Å']);
    expect(array_values(array_intersect($iDatabasen($spansk), ['Nube', 'Ñu', 'Oso'])))->toBe(['Nube', 'Ñu', 'Oso']);
});

it('låter samlingar med lika namn behålla sin inbördes ordning', function () {
    $svensk = User::factory()->make(['format_locale' => 'sv-SE']);
    $rader = collect([['id' => 1, 'name' => 'apa'], ['id' => 2, 'name' => 'Apa'], ['id' => 3, 'name' => 'APA']]);

    expect(NameOrder::sortBy($rader, $svensk, 'name')->pluck('id')->values()->all())->toBe([1, 2, 3]);
});

it('ger varje träff exakt en gång när Visa fler bläddrar bland å, ä och ö', function () {
    withoutVite();

    [$account, $user] = namnordningAnvandare('sv-SE');
    $container = Container::factory()->for($account)->create();

    $namn = [];

    foreach (range(1, 14) as $nr) {
        foreach (['Apa', 'Zebra', 'Ångpanna', 'Äpple', 'Ö'] as $stam) {
            $namn[] = sprintf('%s %02d', $stam, $nr);
        }
    }

    // Samma rang för alla (träff i anteckningen), så bara namnordningen
    // avgör var sidan bryts.
    foreach ($namn as $n) {
        Item::factory()->for($container, 'container')->create(['name' => $n, 'notes' => 'sorteringsord']);
    }

    $sidor = [];
    $url = '/search?q=sorteringsord';

    do {
        $props = actingAs($user)->get($url)->assertOk()->inertiaProps();
        $sidor[] = array_map(static fn (array $rad): string => $rad['name'], $props['results']);
        $url = $props['nextCursor'] === null ? null : '/search?q=sorteringsord&cursor='.urlencode($props['nextCursor']);
    } while ($url !== null && count($sidor) < 10);

    $alla = array_merge(...$sidor);

    expect(count($sidor))->toBeGreaterThan(1);
    expect($alla)->toHaveCount(70);
    expect(array_values(array_unique($alla)))->toBe($alla);
    expect(collect($alla)->sort(NameOrder::comparator($user))->values()->all())->toBe($alla);
    expect(array_slice($alla, -14))->toBe(array_map(fn (int $nr): string => sprintf('Ö %02d', $nr), range(1, 14)));
});

it('lägger ordningen på sqlite-anslutningen med samma namn som i MariaDB', function () {
    foreach (['utf8mb4_swedish_ci', 'utf8mb4_danish_ci', 'utf8mb4_spanish_ci'] as $kollation) {
        $svar = DB::select("select 'z' < 'ö' collate {$kollation} as lt");

        expect($svar)->toHaveCount(1);
    }
})->skip(fn (): bool => DB::connection()->getDriverName() !== 'sqlite', 'Kollationerna är MariaDB:s egna.');

it('sorterar inte om andra frågor än namn', function () {
    // Kollationen läggs bara på namnkolumnen: `orderBy` på id påverkas inte.
    $sql = NameOrder::orderBy(Item::query(), User::factory()->make(['format_locale' => 'sv-SE']), 'item.name')->orderBy('item.id')->toSql();

    // MariaDB citerar med omvända citattecken, SQLite med dubbla: jämför utan.
    $utan = str_replace(['"', '`'], '', $sql);

    expect($sql)->toContain('collate utf8mb4_swedish_ci')->and($utan)->toContain('item.id asc');
});

it('lämnar den internationella frågan oförändrad', function () {
    $sql = NameOrder::orderBy(Item::query(), null, 'item.name')->toSql();

    expect($sql)->not->toContain('collate');
});
