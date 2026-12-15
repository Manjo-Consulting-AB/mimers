<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\User;
use App\Support\Frontend\OverviewPanels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

/*
 * Issue 2416 · Dolda paneler på översikten ([[ADR-0126 Översiktens fria
 * rutnät]] § 15). Vyn läses som källa, kommentarerna borta, som i
 * OversiktensRutnatTest. Hjälparna har prefixet dolda.
 */

function doldaKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

it('ramen har en Hide-knapp i läget som säger hide', function () {
    $ram = doldaKod('components/OverviewPanelFrame.vue');

    expect($ram)->toContain('container.overview.customize.hide')
        ->and($ram)->toContain('<UiIcon name="close" />')
        ->and($ram)->toContain('min-h-11')
        ->and($ram)->toContain("\$emit('hide')");

    // Knappen ligger inuti raden som bara ritas i läget.
    expect(strpos($ram, 'v-if="editing"'))->toBeLessThan(strpos($ram, 'customize.hide'));
});

it('vyn har hiddenDraft och ritar listan över dolda paneler', function () {
    $vy = doldaKod('pages/Containers/Overview.vue');

    expect($vy)->toContain('hiddenDraft')
        ->and($vy)->toContain('container.overview.customize.hidden_heading')
        ->and($vy)->toContain('container.overview.customize.add')
        ->and($vy)->toContain('<UiIcon name="add" />')
        ->and($vy)->toContain(':data-add=');
});

it('vyn filtrerar på hidden för rutnätet och för readingOrder', function () {
    $vy = doldaKod('pages/Containers/Overview.vue');

    expect($vy)->toContain('!tile.hidden')
        ->and($vy)->toContain('readingOrder(visibleLayout.value)');
});

it('Done skickar hidden true och hidden false i tiles', function () {
    $vy = doldaKod('pages/Containers/Overview.vue');

    expect($vy)->toContain('hidden: true')
        ->and($vy)->toContain('hidden: false');
});

it('vyn ritar det tomma läget när alla paneler är dolda', function () {
    $vy = doldaKod('pages/Containers/Overview.vue');

    expect($vy)->toContain('container.overview.all_hidden')
        ->and($vy)->toContain('<UiEmptyState v-if="allHidden">');
});

it('vyn läser upp att en panel dolts och lagts tillbaka', function () {
    $vy = doldaKod('pages/Containers/Overview.vue');

    expect($vy)->toContain('container.overview.customize.hidden_one')
        ->and($vy)->toContain('container.overview.customize.added');
});

it('de nya nycklarna finns och namnger panelen där det behövs', function () {
    $nycklar = ['hide', 'hidden_heading', 'add', 'hidden_one', 'added'];

    foreach ($nycklar as $nyckel) {
        $text = Lang::get("ui.container.overview.customize.{$nyckel}", [], 'en');

        expect($text === "ui.container.overview.customize.{$nyckel}" || $text === '')->toBeFalse();
    }

    foreach (['hide', 'add', 'hidden_one', 'added'] as $nyckel) {
        expect(Lang::get("ui.container.overview.customize.{$nyckel}", [], 'en'))->toContain(':panel');
    }

    $text = Lang::get('ui.container.overview.all_hidden', [], 'en');

    expect($text === 'ui.container.overview.all_hidden' || $text === '')->toBeFalse();
});

it('översikten ger hidden true för en dold panel med den sparade platsen och storleken', function () {
    withoutVite();

    $konto = Account::factory()->create(['locale' => 'sv_SE']);
    $person = User::factory()->create(['locale' => 'sv_SE']);
    $konto->users()->attach($person, ['role' => 'owner']);
    $container = Container::factory()->for($konto, 'account')->create();

    DB::table('overview_tile')->insert([
        'user_id' => $person->id, 'panel_key' => 'tasks', 'x' => 2, 'y' => 3, 'w' => 6, 'h' => 5,
        'hidden' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $layout = actingAs($person)->get("/containers/{$container->ulid}")->assertOk()->inertiaProps('layout');
    $tasks = collect($layout)->firstWhere('key', 'tasks');

    expect($tasks)->toMatchArray(['hidden' => true, 'x' => 2, 'y' => 3, 'w' => 6, 'h' => 5]);
});

it('listan över dolda paneler följer TILES-ordningen', function () {
    $kod = doldaKod('pages/Containers/Overview.vue');

    expect($kod)->toContain("const TILE_ORDER = ['".implode("', '", array_keys(OverviewPanels::TILES))."'];")
        ->and($kod)->toContain('computed(() => TILE_ORDER');
});
