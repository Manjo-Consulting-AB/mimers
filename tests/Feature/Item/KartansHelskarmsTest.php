<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

/*
 * Issue 575 · Kartan i helskärm. Se App\Http\Controllers\ItemController::index(),
 * resources/js/components/ItemMapFullscreen.vue,
 * resources/js/pages/Containers/Items/Index.vue och
 * resources/js/components/ItemGraph.vue, [[ADR-0111 Kartan i helskärm]].
 *
 * **Samma instans, flyttad.** Helskärmen är inget andra karta: ytan läggs i
 * en `Teleport`, och Vue flyttar samma DOM-träd i stället för att montera om
 * det. Det som går att pröva på serversidan är därför formen på källkoden —
 * att `Teleport` stängs av med `disabled` och att slotten varken bär `v-if`
 * eller en `key` som byts — och att adressen bär `full=1` genom varje länk
 * kartan själv bygger.
 *
 * **Det som INTE prövas här** kräver en webbläsare: att zoom och position
 * verkligen står kvar när lagret slås på, att `inert` fångar tabbordningen och
 * att Escape lämnar fokus på knappen. Det står i PR-kroppens handprov.
 *
 * Hjälparna har prefixet `helskarm` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

/**
 * Ett konto med en medlem som äger en container.
 *
 * @return array{0: Account, 1: User, 2: Container}
 */
function helskarmKontext(): array
{
    $konto = Account::factory()->create();
    $anvandare = User::factory()->create();
    $konto->users()->attach($anvandare, ['role' => 'owner']);
    $container = Container::factory()->for($konto, 'account')->create();

    return [$konto, $anvandare, $container];
}

function helskarmItem(Container $container, string $namn): Item
{
    return Item::factory()->for($container, 'container')->create(['name' => $namn]);
}

/** Itemflikens adress, med en querysträng om någon ges. */
function helskarmUrl(Container $container, string $query = ''): string
{
    return "/containers/{$container->ulid}/items".($query === '' ? '' : "?{$query}");
}

/** Källkoden utan kommentarer, så att ett ord i en förklaring inte räknas. */
function helskarmKod(string $fil): string
{
    $kod = File::get(resource_path("js/{$fil}"));
    $kod = (string) preg_replace('~/\*.*?\*/~s', '', $kod);
    $kod = (string) preg_replace('~<!--.*?-->~s', '', $kod);

    return (string) preg_replace('~^\s*//.*$~m', '', $kod);
}

/** Mallen i en SFC, utan kommentarer. */
function helskarmMall(string $fil): string
{
    preg_match('~<template>(.*)</template>~s', helskarmKod($fil), $träff);

    return $träff[1] ?? '';
}

/*
 * Klart när: `?view=map&full=1` ger proppen `fullscreen` sann. Utan `full`,
 * eller med `view` i trädläget, är den falsk.
 */
it('ger proppen fullscreen bara i kartlaget med full=1', function () {
    withoutVite();

    [, $anvandare, $container] = helskarmKontext();
    helskarmItem($container, 'Motorn');

    $fullscreen = fn (AssertableInertia $page, bool $varde) => $page->where('fullscreen', $varde);

    actingAs($anvandare)->get(helskarmUrl($container, 'view=map&full=1'))
        ->assertOk()->assertInertia(fn (AssertableInertia $page) => $fullscreen($page, true));

    actingAs($anvandare)->get(helskarmUrl($container, 'view=map'))
        ->assertOk()->assertInertia(fn (AssertableInertia $page) => $fullscreen($page, false));

    actingAs($anvandare)->get(helskarmUrl($container, 'view=map&full=0'))
        ->assertOk()->assertInertia(fn (AssertableInertia $page) => $fullscreen($page, false));

    // Trädet ignorerar `full` — under `md:` och i trädet finns inget lager.
    actingAs($anvandare)->get(helskarmUrl($container, 'full=1'))
        ->assertOk()->assertInertia(fn (AssertableInertia $page) => $fullscreen($page, false));

    actingAs($anvandare)->get(helskarmUrl($container, 'view=tree&full=1'))
        ->assertOk()->assertInertia(fn (AssertableInertia $page) => $fullscreen($page, false));
});

/*
 * Klart när: kartläget har knappen *Full screen* i raden med nivåväxeln på
 * alla tre nivåerna, med tillgängligt namn, verktygstips och Lucides två ikoner.
 */
it('ritar helskarmsknappen till hoger om nivaomkopplaren med namn och verktygstips', function () {
    $vy = helskarmKod('pages/Containers/Items/Index.vue');

    expect($vy)->toContain('ref="fullButton"')
        ->toContain('@click="toggleFullscreen"')
        ->toContain("t('item.map.fullscreen')")
        ->toContain("t('item.map.exit_fullscreen')")
        ->toContain(':title=')
        ->toContain(':aria-label=')
        ->toContain("full ? 'fullscreen-exit' : 'fullscreen'")
        ->toContain('<UiIcon');

    // Raden är en och samma på alla tre nivåerna, och ritas bara från `md:`.
    $rad = strpos($vy, '<div class="mb-3 hidden items-center justify-between gap-2 md:flex">');

    expect($rad)->not->toBeFalse();

    $vaxel = strpos($vy, '<ItemMapDepthSwitch', (int) $rad);
    $knapp = strpos($vy, 'ref="fullButton"', (int) $rad);

    expect($vaxel)->toBeGreaterThan((int) $rad)
        ->and($knapp)->toBeGreaterThan((int) $vaxel);

    // Knappen ligger utanför nivågrenarna: den ritas även när grafen är Focus.
    expect(substr($vy, (int) $rad, (int) strpos($vy, '</button>', (int) $knapp) - (int) $rad))
        ->not->toContain('v-if="showGraph');
});

/*
 * Klart när: `ItemMapFullscreen` lägger slotten i en `Teleport` som stängs av
 * med `disabled`, utan `v-if` eller `key` som monterar om den.
 */
it('flyttar slotten med Teleport och monterar aldrig om den', function () {
    $kod = helskarmKod('components/ItemMapFullscreen.vue');

    expect($kod)->toContain('<Teleport to="body" :disabled="!active">')
        ->toContain('<slot />')
        ->toContain("const MD = '(min-width: 768px)'")
        ->toContain('window.matchMedia(MD)')
        ->toContain("media.addEventListener('change', follow)")
        ->toContain('props.fullscreen && wide.value')
        ->toContain('media?.removeEventListener');

    $mall = helskarmMall('components/ItemMapFullscreen.vue');

    expect($mall)->not->toContain('v-if')
        ->and($mall)->not->toMatch('/\b:?key=/')
        ->and($mall)->toContain('<slot />');
});

/*
 * Klart när: adressen uppdateras med `router.get` och `replace`,
 * `preserveState` och `preserveScroll` — utan en ny post i historiken och
 * utan att kartan monteras om.
 */
it('byter adressen med replace och preserveState', function () {
    $vy = helskarmKod('pages/Containers/Items/Index.vue');

    expect($vy)->toContain('router.get(fullscreenUrl(full.value)')
        ->toContain('replace: true')
        ->toContain('preserveState: true')
        ->toContain('preserveScroll: true')
        ->toContain("params.set('full', '1')")
        ->toContain("params.delete('full')");
});

/*
 * Klart när: nivåväxelns länkar, nodernas `href` i båda grafnivåerna, kortens
 * och *+N till*-länkarna, träfflistans länkar och filterradens begäran bär
 * `full=1` när läget är på, och inte annars. Länken till itemets sida bär det
 * aldrig.
 */
it('bar full=1 i varje adress kartan bygger och aldrig i itemets lank', function () {
    $vy = helskarmKod('pages/Containers/Items/Index.vue');

    expect($vy)->toContain("const fullTail = computed(() => (full.value ? '&full=1' : ''));")
        // Fokus, Neighbourhood och Whole container — växelns tre länkar.
        ->and(substr_count($vy, '${fullTail.value}'))->toBe(3);

    $grafen = helskarmKod('components/ItemGraph.vue');

    expect($grafen)->toContain("const fullTail = computed(() => (props.fullscreen ? '&full=1' : ''));")
        ->toContain('?view=map&focus=${node.ulid}${fullTail.value}')
        ->toContain('&depth=linked${fullTail.value}');

    $kartan = helskarmKod('components/ItemMap.vue');

    expect($kartan)->toContain("const fullTail = computed(() => (props.fullscreen ? '&full=1' : ''));")
        ->toContain('const focusHref = (node) => `${base.value}?view=map&focus=${node.ulid}${filterTail.value}${fullTail.value}`;')
        ->toContain('&expand=${kind}${filterTail.value}${fullTail.value}')
        ->toContain('`${base.value}?view=map${filterTail.value}${fullTail.value}`')
        // Itemets sida lämnar kartan och bär aldrig `full=1`.
        ->toContain('const openHref = (node) => `${base.value}/${node.ulid}`;');

    $traffar = helskarmKod('components/ItemMapHits.vue');

    expect($traffar)->toContain("const fullTail = computed(() => (props.fullscreen ? '&full=1' : ''));")
        ->toContain('${node.ulid}${filterTail.value}${fullTail.value}')
        // *Show all N in tree* lämnar kartan och bär den inte.
        ->toContain("props.filterQuery === '' ? base.value :");

    $raden = helskarmKod('components/ItemFilterBar.vue');

    expect($raden)->toContain('if (props.fullscreen)')
        ->toContain("params.full = '1';");
});

/*
 * Klart när: lagret har `role="region"` och `aria-label`, varken `role="dialog"`
 * eller `aria-modal`; `#app` får `inert` när läget slås på och förlorar det när
 * läget stängs och när komponenten avmonteras.
 */
it('gor lagret till en region och laser appen med inert', function () {
    $kod = helskarmKod('components/ItemMapFullscreen.vue');

    expect($kod)->toContain("'region'")
        ->toContain("t('item.map.fullscreen_region')")
        ->toContain("app.setAttribute('inert', '')")
        ->toContain("app.removeAttribute('inert')")
        ->toContain("document.documentElement.style.overflow = on ? 'hidden' : ''")
        ->toContain('watch(active, lock')
        ->toContain('lock(false)');

    expect($kod)->not->toContain("'dialog'");
    expect($kod)->not->toContain('aria-modal');
});

/*
 * Klart när: Escape i lagret stänger läget och lämnar fokus på knappen.
 *
 * Lyssnaren sitter på lagret och inte på `window`, så ett inre lager —
 * förhandsvisningen i issue 576 och 577 — hinner hantera tangenten först.
 */
it('stanger med Escape i lagret och lamnar fokus pa knappen', function () {
    $kod = helskarmKod('components/ItemMapFullscreen.vue');

    expect($kod)->toContain('@keydown="onKeydown"')
        ->toContain("event.key !== 'Escape'")
        ->toContain("emit('close')")
        // Under `md:` finns inget läge att lämna, och adressen står kvar.
        ->toContain('! active.value')
        // Ett inre lager går före: Escape i en öppen `<dialog>` bubblar hit
        // men får inte stänga helskärmen samtidigt.
        ->toContain('event.defaultPrevented')
        ->toContain("closest?.('dialog[open]')");

    // Vakterna står före `emit('close')`, annars stängs lagret ändå.
    $vakt = strpos($kod, 'event.defaultPrevented');
    $stang = strpos($kod, "emit('close')");

    expect($vakt)->not->toBeFalse()
        ->and($stang)->not->toBeFalse()
        ->and((int) $vakt)->toBeLessThan((int) $stang);

    $vy = helskarmKod('pages/Containers/Items/Index.vue');

    expect($vy)->toContain('@close="exitFullscreen"')
        ->toContain('fullButton.value?.focus()');
});

/*
 * Klart när: *Fit to screen* finns under `+` och `−` och sätter vyn till
 * `{k: 1, x: 0, y: 0}`. Tangenten `0` gör samma sak som förut.
 */
it('satter vyn till hela kartan med Fit to screen och lamnar tangenten 0', function () {
    $grafen = helskarmKod('components/ItemGraph.vue');

    expect($grafen)->toContain("t('item.graph.fit')")
        ->toContain('function fitToScreen()')
        ->toContain('view.value = { k: 1, x: 0, y: 0 };')
        ->toContain('@click="fitToScreen"')
        ->toContain('<UiIcon name="fit"')
        // Tangenten `0` betyder fortfarande tillbaka till mitten.
        ->toContain("event.key === '0'")
        ->toContain('view.value = startView();');

    // *Fit* står under `−` i samma stapel.
    expect(strpos($grafen, "t('item.graph.zoom_out')"))
        ->toBeLessThan((int) strpos($grafen, "t('item.graph.fit')"));
});

/*
 * Klart när: i helskärm fyller grafens ram ytan under kontrollerna, och i
 * normalläget gäller den nuvarande begränsningen. *Focus* får ingen zoom.
 */
it('later ramen fylla lagret i helskarm och clamp i normallaget', function () {
    $grafen = helskarmKod('components/ItemGraph.vue');

    expect($grafen)->toContain('h-[clamp(32rem,calc(100dvh-14rem),56rem)]')
        ->toContain("fullscreen ? { height: '100%' } : null");

    // Fokusnivån är oförändrad: ingen zoom finns i ItemMap.
    expect(helskarmKod('components/ItemMap.vue'))->not->toContain('zoomAround');
    expect(helskarmKod('components/ItemMap.vue'))->not->toContain('MAX_ZOOM');
});

/*
 * Klart när: texterna står i `lang/en/ui.php`, och `SprakTest` är grön.
 */
it('hamtar helskarmens och Fit to screen-orden ur ui.php', function () {
    expect(Lang::get('ui.item.map.fullscreen', [], 'en'))->toBe('Full screen')
        ->and(Lang::get('ui.item.map.exit_fullscreen', [], 'en'))->toBe('Exit full screen')
        ->and(Lang::get('ui.item.map.fullscreen_region', [], 'en'))->toBe('Item map, full screen')
        ->and(Lang::get('ui.item.graph.fit', [], 'en'))->toBe('Fit to screen');
});
