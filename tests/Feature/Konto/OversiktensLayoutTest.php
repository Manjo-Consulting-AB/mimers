<?php

use App\Actions\User\DeleteUser;
use App\Actions\User\ReadOverviewLayout;
use App\Models\Account;
use App\Models\Container;
use App\Models\User;
use App\Support\Frontend\OverviewPanels;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\from;

/*
 * Issue 2411 · Personens layout för översiktens fria rutnät. Se
 * App\Support\Frontend\OverviewPanels, App\Actions\User\ReadOverviewLayout,
 * App\Actions\User\SaveOverviewLayout, App\Http\Controllers\
 * OverviewLayoutController och [[ADR-0126 Översiktens fria rutnät]].
 *
 * Hjälparna har prefixet layout* för att inte krocka med andra filers
 * globala hjälpare.
 */

function layoutForval(): array
{
    return [
        ['key' => 'tasks', 'x' => 0, 'y' => 0, 'w' => 8, 'h' => 8],
        ['key' => 'activity', 'x' => 8, 'y' => 0, 'w' => 4, 'h' => 11],
        ['key' => 'costs', 'x' => 0, 'y' => 8, 'w' => 4, 'h' => 6],
        ['key' => 'details', 'x' => 4, 'y' => 8, 'w' => 4, 'h' => 6],
        ['key' => 'items', 'x' => 0, 'y' => 14, 'w' => 8, 'h' => 7],
        ['key' => 'images', 'x' => 8, 'y' => 11, 'w' => 4, 'h' => 10],
    ];
}

/** En giltig layout som skiljer sig från förvalet, i ordning utan `y`-sortering. */
function layoutAndrad(): array
{
    return [
        ['key' => 'images', 'x' => 0, 'y' => 0, 'w' => 4, 'h' => 10],
        ['key' => 'tasks', 'x' => 4, 'y' => 0, 'w' => 8, 'h' => 6],
        ['key' => 'activity', 'x' => 8, 'y' => 6, 'w' => 4, 'h' => 6],
        ['key' => 'costs', 'x' => 0, 'y' => 10, 'w' => 4, 'h' => 5],
        ['key' => 'details', 'x' => 4, 'y' => 6, 'w' => 4, 'h' => 4],
        ['key' => 'items', 'x' => 4, 'y' => 12, 'w' => 8, 'h' => 5],
    ];
}

function layoutMedMinsta(array $poster): array
{
    return array_map(function (array $p): array {
        $t = OverviewPanels::TILES[$p['key']];

        return $p + ['min_w' => $t['min_w'], 'min_h' => $t['min_h'], 'hidden' => false];
    }, $poster);
}

function layoutRader(User $person): array
{
    return DB::table('overview_tile')->where('user_id', $person->id)
        ->orderBy('panel_key')->get(['panel_key', 'x', 'y', 'w', 'h', 'hidden'])
        ->map(fn ($r) => (array) $r)->all();
}

function layoutRad(User $person, string $nyckel, int $x, int $y, int $w, int $h, bool $dold = false): void
{
    DB::table('overview_tile')->insert([
        'user_id' => $person->id,
        'panel_key' => $nyckel,
        'x' => $x,
        'y' => $y,
        'w' => $w,
        'h' => $h,
        'hidden' => $dold,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('migrationen skapar overview_tile med kolumner, uniknyckel och främmande nyckel', function () {
    expect(Schema::hasColumns('overview_tile', ['id', 'user_id', 'panel_key', 'x', 'y', 'w', 'h', 'hidden', 'created_at', 'updated_at']))->toBeTrue()
        ->and(Schema::hasColumn('overview_tile', 'ulid'))->toBeFalse()
        ->and(Schema::hasColumn('overview_tile', 'deleted_at'))->toBeFalse();

    $person = User::factory()->create();
    layoutRad($person, 'tasks', 0, 0, 8, 8);

    expect(DB::table('overview_tile')->where('user_id', $person->id)->value('hidden'))->toBe(0)
        ->and(fn () => layoutRad($person, 'tasks', 0, 0, 8, 8))->toThrow(QueryException::class)
        ->and(fn () => DB::table('user')->where('id', $person->id)->delete())->toThrow(QueryException::class);

    $migration = File::get(base_path('database/migrations/2026_12_15_000000_create_overview_tile_table.php'));
    expect($migration)->toContain("->onDelete('restrict')")
        ->and($migration)->toContain("unique(['user_id', 'panel_key'])")
        ->and($migration)->toContain("string('panel_key', 40)")
        ->and($migration)->toContain("unsignedTinyInteger('x')")
        ->and($migration)->toContain("unsignedSmallInteger('y')")
        ->and($migration)->not->toContain('CHECK (');
});

it('defaultLayout har de sex nycklarna med tabellens värden och inga förval överlappar', function () {
    expect(OverviewPanels::defaultLayout())->toBe(layoutForval())
        ->and(OverviewPanels::tileKeys())->toBe(['tasks', 'activity', 'costs', 'details', 'items', 'images'])
        ->and(OverviewPanels::knowsTile('images'))->toBeTrue()
        ->and(OverviewPanels::knowsTile('nope'))->toBeFalse()
        ->and(OverviewPanels::COLUMNS)->toBe(12)
        ->and(OverviewPanels::MAX_W)->toBe(12)
        ->and(OverviewPanels::MAX_H)->toBe(20)
        ->and(OverviewPanels::MAX_Y)->toBe(200);

    $forval = OverviewPanels::defaultLayout();

    foreach ($forval as $i => $a) {
        foreach (array_slice($forval, $i + 1) as $b) {
            $overlappar = $a['x'] < $b['x'] + $b['w'] && $b['x'] < $a['x'] + $a['w']
                && $a['y'] < $b['y'] + $b['h'] && $b['y'] < $a['y'] + $a['h'];
            expect($overlappar)->toBeFalse("{$a['key']} och {$b['key']} överlappar");
        }
    }

    expect(OverviewPanels::TILES['details'])->toBe(['x' => 4, 'y' => 8, 'w' => 4, 'h' => 6, 'min_w' => 3, 'min_h' => 4]);
});

it('ReadOverviewLayout ger förvalet för en person utan rader, med min_w och min_h ur listan', function () {
    $person = User::factory()->create();

    expect(app(ReadOverviewLayout::class)->handle($person))->toBe(layoutMedMinsta(layoutForval()));
});

it('en giltig PUT sparas och ReadOverviewLayout läser tillbaka layouten sorterad på y och x', function () {
    $person = User::factory()->create();

    actingAs($person)->from('/dashboard')
        ->put('/settings/overview-layout', ['tiles' => layoutAndrad()])
        ->assertRedirect('/dashboard')
        ->assertSessionHasNoErrors();

    $forvantad = layoutAndrad();
    usort($forvantad, fn (array $a, array $b): int => [$a['y'], $a['x']] <=> [$b['y'], $b['x']]);

    expect(app(ReadOverviewLayout::class)->handle($person))->toBe(layoutMedMinsta($forvantad));
});

it('en dold panel sparas och läses tillbaka, och får överlappa en synlig men två synliga får det inte', function () {
    $person = User::factory()->create();
    $tiles = layoutForval();
    $tiles[1]['hidden'] = true;
    $tiles[1]['x'] = 0; // activity ligger nu ovanpå tasks men är dold
    $tiles[1]['y'] = 0;

    actingAs($person)->from('/dashboard')
        ->put('/settings/overview-layout', ['tiles' => $tiles])
        ->assertSessionHasNoErrors();

    $dold = collect(app(ReadOverviewLayout::class)->handle($person))->firstWhere('key', 'activity');
    expect($dold)->toBe(['key' => 'activity', 'x' => 0, 'y' => 0, 'w' => 4, 'h' => 11, 'min_w' => 3, 'min_h' => 5, 'hidden' => true]);

    $tva = layoutForval();
    $tva[1]['x'] = 0;
    $tva[1]['y'] = 0;
    $fore = layoutRader($person);

    actingAs($person)->from('/dashboard')
        ->put('/settings/overview-layout', ['tiles' => $tva])
        ->assertSessionHasErrors('tiles');

    expect(layoutRader($person))->toBe($fore);
});

it('en dold panel prövas fortfarande för storlek och gränser', function () {
    $person = User::factory()->create();
    $tiles = layoutForval();
    $tiles[1]['hidden'] = true;
    $tiles[1]['w'] = 2;

    actingAs($person)->from('/dashboard')
        ->put('/settings/overview-layout', ['tiles' => $tiles])
        ->assertSessionHasErrors('tiles');

    expect(layoutRader($person))->toBe([]);
});

it('en PUT utan hidden sparar alla paneler som synliga', function () {
    $person = User::factory()->create();

    actingAs($person)->put('/settings/overview-layout', ['tiles' => layoutForval()])
        ->assertSessionHasNoErrors();

    expect(array_unique(array_column(layoutRader($person), 'hidden')))->toBe([0])
        ->and(layoutRader($person))->toHaveCount(6);
});

it('en känd nyckel utan rad läggs under den lägsta synliga panelen även när en dold ligger längre ned', function () {
    $person = User::factory()->create();
    layoutRad($person, 'tasks', 0, 0, 8, 8);
    layoutRad($person, 'activity', 8, 0, 4, 11);
    layoutRad($person, 'costs', 0, 8, 4, 6, true); // dold, slutar på 14
    layoutRad($person, 'details', 4, 30, 4, 6, true); // dold, långt ned
    layoutRad($person, 'images', 8, 11, 4, 10);

    $layout = app(ReadOverviewLayout::class)->handle($person);
    $items = collect($layout)->firstWhere('key', 'items');

    // Lägsta synliga underkant är images: 11 + 10.
    expect($items)->toBe(['key' => 'items', 'x' => 0, 'y' => 21, 'w' => 8, 'h' => 7, 'min_w' => 4, 'min_h' => 5, 'hidden' => false])
        ->and(end($layout)['key'])->toBe('items');
});

it('min_w och min_h på posterna sparas inte och läsningen ger listans värden', function () {
    $person = User::factory()->create();
    $tiles = array_map(fn (array $t): array => $t + ['min_w' => 1, 'min_h' => 1], layoutForval());

    actingAs($person)->put('/settings/overview-layout', ['tiles' => $tiles])
        ->assertSessionHasNoErrors();

    $forvantad = layoutForval();
    usort($forvantad, fn (array $a, array $b): int => [$a['y'], $a['x']] <=> [$b['y'], $b['x']]);

    expect(Schema::hasColumn('overview_tile', 'min_w'))->toBeFalse()
        ->and(app(ReadOverviewLayout::class)->handle($person))->toBe(layoutMedMinsta($forvantad));
});

it('en ogiltig layout avvisas som valideringsfel och personens rader är oförändrade', function (callable $gor) {
    $person = User::factory()->create();
    layoutRad($person, 'tasks', 0, 0, 8, 8);
    $fore = layoutRader($person);

    actingAs($person)->from('/dashboard')
        ->put('/settings/overview-layout', ['tiles' => $gor(layoutForval())])
        ->assertRedirect('/dashboard')
        ->assertSessionHasErrors();

    expect(layoutRader($person))->toBe($fore);
})->with([
    'en nyckel för lite' => [fn (array $t) => array_slice($t, 0, 5)],
    'okänd nyckel' => [fn (array $t) => array_replace($t, [5 => ['key' => 'nope'] + $t[5]])],
    'samma nyckel två gånger' => [fn (array $t) => array_replace($t, [5 => ['key' => 'tasks'] + $t[5]])],
    'x + w = 13' => [fn (array $t) => array_replace($t, [1 => ['x' => 9] + $t[1]])],
    'w under min_w' => [fn (array $t) => array_replace($t, [3 => ['w' => 2] + $t[3]])],
    'h under min_h' => [fn (array $t) => array_replace($t, [3 => ['h' => 3] + $t[3]])],
    'h = 21' => [fn (array $t) => array_replace($t, [4 => ['h' => 21] + $t[4]])],
    'y = 201' => [fn (array $t) => array_replace($t, [4 => ['y' => 201] + $t[4]])],
    'inte ett heltal' => [fn (array $t) => array_replace($t, [0 => ['w' => 'bred'] + $t[0]])],
    'ett decimaltal' => [fn (array $t) => array_replace($t, [0 => ['x' => 1.5] + $t[0]])],
    'hidden är inte en boolean' => [fn (array $t) => array_replace($t, [0 => ['hidden' => 'kanske'] + $t[0]])],
    'två paneler överlappar' => [fn (array $t) => array_replace($t, [2 => ['x' => 2] + $t[2]])],
    'ingen lista' => [fn (array $t) => []],
]);

it('två paneler som ligger kant i kant godtas', function () {
    $person = User::factory()->create();

    // costs och details: x 0..4 och 4..8 på samma rad, och items börjar där de slutar.
    actingAs($person)->put('/settings/overview-layout', ['tiles' => layoutForval()])
        ->assertSessionHasNoErrors();

    expect(layoutRader($person))->toHaveCount(6);
});

it('en PUT ersätter personens tidigare rader och rör ingen annan persons rader', function () {
    $person = User::factory()->create();
    $annan = User::factory()->create();
    layoutRad($person, 'tasks', 0, 0, 12, 8);
    layoutRad($annan, 'costs', 0, 3, 4, 6);
    $annansFore = layoutRader($annan);

    actingAs($person)->put('/settings/overview-layout', ['tiles' => layoutAndrad()])
        ->assertSessionHasNoErrors();

    expect(layoutRader($person))->toHaveCount(6)
        ->and(collect(layoutRader($person))->firstWhere('panel_key', 'tasks'))
        ->toBe(['panel_key' => 'tasks', 'x' => 4, 'y' => 0, 'w' => 8, 'h' => 6, 'hidden' => 0])
        ->and(layoutRader($annan))->toBe($annansFore);
});

it('DELETE tar bort personens rader och därefter ger ReadOverviewLayout förvalet', function () {
    $person = User::factory()->create();
    $annan = User::factory()->create();
    layoutRad($person, 'activity', 8, 0, 4, 11);
    layoutRad($annan, 'activity', 8, 0, 4, 11);

    actingAs($person)->from('/dashboard')
        ->delete('/settings/overview-layout')
        ->assertRedirect('/dashboard');

    expect(layoutRader($person))->toBe([])
        ->and(app(ReadOverviewLayout::class)->handle($person))->toBe(layoutMedMinsta(layoutForval()))
        ->and(layoutRader($annan))->toHaveCount(1);
});

it('en nyckel utan rad läggs längst ned vid x = 0 med förvald storlek och en okänd nyckel hoppas över', function () {
    $person = User::factory()->create();
    layoutRad($person, 'tasks', 0, 0, 8, 8);
    layoutRad($person, 'removed_panel', 0, 50, 4, 4);
    layoutRad($person, 'activity', 8, 0, 4, 11);

    $layout = app(ReadOverviewLayout::class)->handle($person);

    expect(array_column($layout, 'key'))->toBe(['tasks', 'activity', 'costs', 'details', 'items', 'images'])
        // Lägsta underkant är activity, 11; de saknade läggs under varandra i TILES-ordning.
        ->and(array_slice($layout, 2))->toBe([
            ['key' => 'costs', 'x' => 0, 'y' => 11, 'w' => 4, 'h' => 6, 'min_w' => 3, 'min_h' => 5, 'hidden' => false],
            ['key' => 'details', 'x' => 0, 'y' => 17, 'w' => 4, 'h' => 6, 'min_w' => 3, 'min_h' => 4, 'hidden' => false],
            ['key' => 'items', 'x' => 0, 'y' => 23, 'w' => 8, 'h' => 7, 'min_w' => 4, 'min_h' => 5, 'hidden' => false],
            ['key' => 'images', 'x' => 0, 'y' => 30, 'w' => 4, 'h' => 10, 'min_w' => 3, 'min_h' => 4, 'hidden' => false],
        ]);
});

it('en utloggad begäran mot båda rutterna skickas till /login och skriver ingenting', function () {
    $person = User::factory()->create();
    layoutRad($person, 'tasks', 0, 0, 8, 8);
    $fore = layoutRader($person);

    from('/dashboard')->put('/settings/overview-layout', ['tiles' => layoutForval()])
        ->assertRedirect('/login');
    delete('/settings/overview-layout')->assertRedirect('/login');

    expect(layoutRader($person))->toBe($fore)
        ->and(DB::table('overview_tile')->count())->toBe(1);
});

it('översikten skickar proppen layout lika med ReadOverviewLayout', function () {
    $konto = Account::factory()->create(['locale' => 'sv_SE']);
    $person = User::factory()->create(['locale' => 'sv_SE']);
    $konto->users()->attach($person, ['role' => 'owner']);
    $container = Container::factory()->for($konto, 'account')->create();
    layoutRad($person, 'tasks', 0, 0, 12, 8);

    actingAs($person)->get("/containers/{$container->ulid}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('layout', app(ReadOverviewLayout::class)->handle($person))
            ->missing('panels'));
});

it('DeleteUser tar bort personens rader i overview_tile', function () {
    $person = User::factory()->create();
    $annan = User::factory()->create();
    layoutRad($person, 'tasks', 0, 0, 8, 8);
    layoutRad($annan, 'tasks', 0, 0, 8, 8);

    app(DeleteUser::class)->handle($person);

    expect(DB::table('overview_tile')->where('user_id', $person->id)->count())->toBe(0)
        ->and(DB::table('overview_tile')->where('user_id', $annan->id)->count())->toBe(1);
});

it('de gamla rutterna för overview-panels finns inte, och overview_panel rörs inte', function () {
    $person = User::factory()->create();
    DB::table('overview_panel')->insert([
        'user_id' => $person->id,
        'panel_key' => 'tasks',
        'position' => 0,
        'width' => 'narrow',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    foreach (['put', 'delete'] as $metod) {
        expect(actingAs($person)->{$metod}('/settings/overview-panels', [])->getStatusCode())
            ->toBeIn([404, 405]);
    }

    expect(DB::table('overview_panel')->where('user_id', $person->id)->count())->toBe(1);
});
