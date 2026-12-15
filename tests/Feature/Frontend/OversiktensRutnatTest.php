<?php

use App\Actions\User\ReadOverviewPanels;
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
 * Issue 1113 · översikten ritade panelerna i personens ordning och bredd; sedan
 * issue 2412 ritas de i ett fritt rutnät ([[ADR-0126 Översiktens fria rutnät]]).
 * De två första proven, om proppen `panels`, står kvar till issue 738. Se
 * resources/js/pages/Containers/Overview.vue och
 * [[ADR-0073 Översiktens ordning]] § 2–4. Provet ersätter reglerna från
 * issue 288 och 321 (rutnätet utan hål), som ADR:en avskaffade.
 *
 * **Rutnätet ritas i webbläsaren och går inte att rendera här.** Servern
 * provas på proppen `panels`; formen på vyn provas som källa, med
 * kommentarerna borta (som i GenomgangTest): filerna är fulla av svensk prosa
 * som förklarar varför, och en mening om `lg:order-4` ska inte kunna fälla ett
 * prov som letar efter klassen.
 *
 * Hjälparna har prefixet `rutnat` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

/**
 * Källkoden med kommentarer borta: block-, HTML- och radkommentarer.
 */
function rutnatUtanKommentarer(string $kod): string
{
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/**
 * Översikten med kommentarer borta.
 */
function rutnatVy(): string
{
    return rutnatUtanKommentarer(File::get(resource_path('js/pages/Containers/Overview.vue')));
}

/**
 * En fil ur resources/js, relativt katalogen, med kommentarer borta.
 */
function rutnatKod(string $sokvag): string
{
    return rutnatUtanKommentarer(File::get(resource_path("js/{$sokvag}")));
}

/**
 * En container med en ägare, för de tester som ber servern om översikten.
 *
 * @return array{0: User, 1: Container}
 */
function rutnatContainer(): array
{
    $konto = Account::factory()->create(['locale' => 'sv_SE']);
    $person = User::factory()->create(['locale' => 'sv_SE']);
    $konto->users()->attach($person, ['role' => 'owner']);

    return [$person, Container::factory()->for($konto, 'account')->create()];
}

/*
 * Klart när: översiktens svar har proppen `panels` lika med
 * `ReadOverviewPanels` för den inloggade personen.
 */
it('skickar proppen panels lika med ReadOverviewPanels för personen', function () {
    withoutVite();

    [$person, $container] = rutnatContainer();

    $props = actingAs($person)->get("/containers/{$container->ulid}")->assertOk()->inertiaProps();

    expect($props['panels'])->toBe(app(ReadOverviewPanels::class)->handle($person))
        ->and(array_column($props['panels'], 'key'))->toBe(['tasks', 'costs', 'details', 'items', 'activity']);
});

/*
 * Klart när: för en person som sparat `activity` först står `activity` först
 * i proppen `panels`, med den sparade bredden.
 */
it('ger activity först i panels för en person som sparat den först', function () {
    withoutVite();

    [$person, $container] = rutnatContainer();

    foreach (['activity' => 'wide', 'tasks' => 'narrow', 'costs' => 'narrow', 'details' => 'narrow', 'items' => 'wide'] as $nyckel => $bredd) {
        DB::table('overview_panel')->insert([
            'user_id' => $person->id,
            'panel_key' => $nyckel,
            'position' => DB::table('overview_panel')->where('user_id', $person->id)->count(),
            'width' => $bredd,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $panels = actingAs($person)->get("/containers/{$container->ulid}")->assertOk()->inertiaProps()['panels'];

    expect($panels[0])->toBe(['key' => 'activity', 'width' => 'wide'])
        ->and(array_column($panels, 'key'))->toBe(['activity', 'tasks', 'costs', 'details', 'items']);
});

/**
 * Kör `readingOrder` i node och ger nycklarna kommaseparerade, samt om
 * listan som skickades in var oförändrad.
 */
function rutnatLasordning(string $json): array
{
    $kod = implode("\n", [
        "const { pathToFileURL } = await import('node:url');",
        'const m = await import(pathToFileURL('
            .json_encode(resource_path('js/support/overviewLayout.js'), JSON_UNESCAPED_SLASHES).').href);',
        "const list = {$json};",
        'const before = JSON.stringify(list);',
        'const out = m.readingOrder(list);',
        "process.stdout.write(out.map((t) => t.key).join(',') + '|' + (JSON.stringify(list) === before ? 'same' : 'changed') + '|' + (out === list ? 'alias' : 'copy'));",
    ]);

    $rader = [];
    $status = 0;

    exec('node --input-type=module -e '.escapeshellarg($kod).' 2>&1', $rader, $status);

    expect($status)->toBe(0, implode("\n", $rader));

    return explode('|', implode("\n", $rader));
}

/*
 * Klart när: under `lg:` staplas panelerna sorterade på `y` och sedan `x`, och
 * listan som skickades in ändras aldrig.
 */
it('sorterar läsordningen på y och sedan x utan att ändra listan', function () {
    $lista = '[{key:"images",x:8,y:11},{key:"tasks",x:0,y:0},{key:"activity",x:8,y:0},{key:"costs",x:0,y:8},{key:"details",x:4,y:8},{key:"items",x:0,y:14}]';

    expect(rutnatLasordning($lista))->toBe(['tasks,activity,costs,details,images,items', 'same', 'copy']);
});

/*
 * Klart när: Overview.vue importerar GridLayout och GridItem ur
 * `grid-layout-plus` och har rutnätets mått (ADR-0126 § 2, 3, 10).
 */
it('bygger rutnätet med grid-layout-plus och de bestämda måtten', function () {
    $vy = rutnatVy();

    expect($vy)->toContain("import { GridItem, GridLayout } from 'grid-layout-plus'")
        ->toContain('colNum: 12')
        ->toContain('rowHeight: 24')
        ->toContain('margin: [24, 24]')
        ->toContain('verticalCompact: true')
        ->toContain("dragAllowFrom: '.overview-tile-handle'");
    expect($vy)->not->toContain('lg:grid-cols-3');
});

/*
 * Klart när: dragning och storleksändring är bundna till `editing`.
 */
it('binder dragning och storleksändring till editing', function () {
    $vy = rutnatVy();

    expect($vy)->toContain('isDraggable: editing.value')
        ->toContain('isResizable: editing.value');
});

/*
 * Klart när: panelerna ritas i en loop, och under `lg:` ur
 * `readingOrder(props.layout)`. Bredden följer `matchMedia` och lyssnaren
 * släpps.
 */
it('ritar panelerna i en loop, under lg ur readingOrder, och följer matchMedia', function () {
    $vy = rutnatVy();

    expect(substr_count($vy, 'v-for="tile in shownTiles"'))->toBe(1);
    expect($vy)->toContain('readingOrder(props.layout)')
        ->toContain("import { moveTile, readingOrder, resizeTile } from '../../support/overviewLayout.js'")
        ->toContain("window.matchMedia('(min-width: 64rem)')")
        ->toContain('removeEventListener')
        ->toContain('onBeforeUnmount')
        ->toContain('isWide ? GridLayout')
        ->toContain('isWide ? GridItem');

    // Panelerna har ingen ordningsklass och inget spann.
    expect($vy)->not->toMatch('/order-\d/');
    expect($vy)->not->toContain('col-span');
});

/*
 * Klart när: *Done* skickar PUT med `tiles`, *Reset to default* skickar
 * DELETE, och inget skickar till de gamla rutterna.
 */
it('sparar med PUT och återställer med DELETE mot overview-layout', function () {
    $vy = rutnatVy();

    expect($vy)->toContain("router.put(\n        '/settings/overview-layout',\n        { tiles },")
        ->toContain("router.delete('/settings/overview-layout'");
    expect($vy)->not->toContain('/settings/overview-panels');
    expect($vy)->not->toContain('movePanelTo');
    expect($vy)->toContain('({ i, x, y, w, h }) => ({ key: i, x, y, w, h })');

    expect(File::exists(resource_path('js/support/overviewPanels.js')))->toBeFalse();
});

/*
 * Klart när: *Customize overview* ritas inte under `lg:`, och maxstorleken
 * och hintraden i läget står i vyn.
 */
it('döljer Customize under lg och har maxstorlek och hintrad', function () {
    $vy = rutnatVy();

    expect($vy)->toContain('class="max-lg:hidden" @click="startEditing"');
    expect($vy)->not->toContain('hidden lg:inline-flex');
    expect($vy)->toContain('maxW: 12')
        ->toContain('maxH: 20')
        ->toContain('<p v-if="editing"')
        ->toContain("t('container.overview.customize.hint')");
});

/*
 * Klart när: ramen har handtaget, `aria-hidden` på det och `:inert="editing"`.
 */
it('ger ramen ett handtag och gör innehållet inert i läget', function () {
    $ram = rutnatKod('components/OverviewPanelFrame.vue');

    expect($ram)->toContain('overview-tile-handle')->toContain('cursor-grab')
        ->toContain(':inert="editing"')
        ->toContain('border-dashed border-accent');
    expect($ram)->not->toContain('draggable');
    expect($ram)->not->toContain('move_up');
});

/*
 * Klart när: med `prefers-reduced-motion: reduce` byter panelerna plats utan
 * övergång.
 */
it('stänger av rutnätets övergång vid reducerad rörelse', function () {
    expect(rutnatVy())->toContain('motion-reduce:[&_.vgl-item]:transition-none')
        ->toContain('[--vgl-placeholder-bg:var(--color-accent)]');
});

/*
 * Klart när: alla sex paneler har en gren, och Recent images ritar sitt tomma
 * läge med UiEmptyState.
 */
it('har en gren för varje av de sex panelerna och ett tomt läge för bilderna', function () {
    $vy = rutnatVy();

    foreach (['tasks', 'costs', 'details', 'items', 'activity', 'images'] as $nyckel) {
        expect($vy)->toContain("tile.i === '{$nyckel}'");
    }

    expect(rutnatKod('components/RecentImagesPanel.vue'))
        ->toContain('<UiEmptyState v-if="props.images.length === 0">')
        ->toContain("t('container.overview.images_empty')");
});

/*
 * Klart när: UiCard utan `fill` ritar samma klasser som förut, och med `fill`
 * klasserna i ADR-0126 § 6.
 */
it('låter UiCard fylla sin höjd bara med fill', function () {
    $kort = rutnatKod('components/UiCard.vue');

    expect($kort)->toContain('fill: { type: Boolean, default: false }')
        ->toContain('class="min-w-0 rounded-card border border-border bg-surface shadow-card"')
        ->toContain("'flex h-full flex-col': fill")
        ->toContain('class="p-4" :class="{ \'flex min-h-0 flex-1 flex-col\': fill }"')
        ->toContain('class="mt-3" :class="{ \'flex min-h-0 flex-1 flex-col overflow-hidden\': fill }"');

    foreach (['ContainerTasksPanel', 'ContainerDetailsPanel', 'RecentImagesPanel'] as $panel) {
        expect(rutnatKod("components/{$panel}.vue"))
            ->toContain('fill: { type: Boolean, default: false }')
            ->toContain('<UiCard :fill="props.fill">');
    }
});

/*
 * Klart när: Costs ritas utan kostnadsrader, med `UiEmptyState` och
 * `container.overview.costs_empty`. Panelen har ingen `v-if` som döljer den.
 */
it('ritar Costs med tomt läge utan kostnadsrader', function () {
    withoutVite();

    [$person, $container] = rutnatContainer();

    $props = actingAs($person)->get("/containers/{$container->ulid}")->assertOk()->inertiaProps();

    expect($props['costs'])->toBe(['totals' => [], 'breakdown' => []]);

    $vy = rutnatVy();

    expect($vy)->toMatch(
        "~<UiEmptyState v-if=\"props\\.costs\\.totals\\.length === 0\">\\s*\\{\\{ t\\('container\\.overview\\.costs_empty'\\) \\}\\}\\s*</UiEmptyState>~s",
    )
        ->toMatch('~<TransactionDonut\s+v-else\b~s');
    expect($vy)->not->toContain('v-if="props.costs.totals.length"');

    expect(Lang::get('ui.container.overview.costs_empty', [], 'en'))->toBe('No costs recorded yet.');
});

/*
 * Klart när: varje panelrubrik på översikten bär en `UiIcon` ur listan.
 *
 * Översiktens egna paneler — kostnader, items och aktiviteter — ritar ikonen
 * i `heading`-slotten; de tre egna panelkomponenterna gör det samma.
 */
it('ger varje panelrubrik en ikon ur listan', function () {
    $vy = rutnatVy();

    expect($vy)->toMatch('~<template #heading>\s*<UiIcon name="cost" />~s')
        ->toMatch('~<template #heading>\s*<UiIcon name="item" />~s')
        ->toMatch('~<template #heading>\s*<UiIcon name="history" />~s');

    $ikoner = [
        'components/ContainerTasksPanel.vue' => 'tasks',
        'components/ContainerDetailsPanel.vue' => 'container',
        'components/RecentImagesPanel.vue' => 'image',
    ];

    foreach ($ikoner as $fil => $roll) {
        expect(rutnatKod($fil))->toMatch(
            '~<template #heading>\s*<UiIcon\b[^>]*name="'.$roll.'"[^>]*/>~s',
            "{$fil} saknar {$roll} i rubriken",
        );
    }
});

/*
 * Klart när: inget tomt läge på översikten är ett bart `<p>`; alla ritas av
 * `UiEmptyState`.
 *
 * De tre tomma lägena — uppgifterna, itemen och aktiviteterna — lånar samma
 * nycklar som förut. Bara formen byts: `UiEmptyState` äger ramen, och en bar
 * `<p>` var en yta utan den.
 */
it('ritar varje tomt läge med UiEmptyState', function () {
    $vy = rutnatVy();

    expect($vy)->toContain("import UiEmptyState from '../../components/UiEmptyState.vue'")
        ->toMatch("~<UiEmptyState v-if=\"props\\.items\\.length === 0\">\\s*\\{\\{ t\\('item\\.index\\.empty'\\) \\}\\}\\s*</UiEmptyState>~s")
        ->toMatch("~<UiEmptyState v-if=\"props\\.events\\.length === 0\">\\s*\\{\\{ t\\('audit\\.history\\.empty'\\) \\}\\}\\s*</UiEmptyState>~s");

    expect($vy)->not->toMatch('~<p[^>]*v-if="props\\.(items|events)\\.length === 0"~s');

    $uppgifter = rutnatKod('components/ContainerTasksPanel.vue');

    expect($uppgifter)->toContain("import UiEmptyState from './UiEmptyState.vue'")
        ->toMatch("~<UiEmptyState v-if=\"props\\.tasks\\.length === 0\">\\s*\\{\\{ t\\('todo\\.empty\\.nothing'\\) \\}\\}\\s*</UiEmptyState>~s");

    expect($uppgifter)->not->toMatch('~<p[^>]*v-if="props\\.tasks\\.length === 0"~s');
});

/**
 * Kör en funktion ur overviewLayout.js i node på förvalet och ger JSON.
 */
function rutnatNode(string $uttryck): mixed
{
    $kod = implode("\n", [
        "const { pathToFileURL } = await import('node:url');",
        'const m = await import(pathToFileURL('
            .json_encode(resource_path('js/support/overviewLayout.js'), JSON_UNESCAPED_SLASHES).').href);',
        'const d = '.json_encode(array_map(fn (array $p) => [
            'i' => $p['key'], 'x' => $p['x'], 'y' => $p['y'], 'w' => $p['w'], 'h' => $p['h'],
            'minW' => ['tasks' => 4, 'items' => 4][$p['key']] ?? 3,
            'minH' => in_array($p['key'], ['details', 'images'], true) ? 4 : 5,
            'maxW' => 12, 'maxH' => 20,
        ], OverviewPanels::defaultLayout())).';',
        'const by = (l) => Object.fromEntries(l.map((t) => [t.i, t]));',
        'process.stdout.write(JSON.stringify('.$uttryck.'));',
    ]);

    $rader = [];
    $status = 0;

    exec('node --input-type=module -e '.escapeshellarg($kod).' 2>&1', $rader, $status);

    expect($status)->toBe(0, implode("\n", $rader));

    return json_decode(implode("\n", $rader), true);
}

it('flyttar paneler med moveTile och resizeTile enligt reglerna', function () {
    expect(rutnatNode("(() => { const o = by(m.moveTile(d, 'costs', 'up')); return [o.costs.y, o.tasks.y]; })()"))->toBe([0, 6])
        ->and(rutnatNode("(() => { const o = by(m.moveTile(d, 'tasks', 'down')); return [o.costs.y, o.details.y, o.tasks.y]; })()"))->toBe([0, 0, 6])
        ->and(rutnatNode("m.moveTile(d, 'activity', 'right')"))->toBe(rutnatNode('d'))
        ->and(rutnatNode("m.moveTile(d, 'tasks', 'left')"))->toBe(rutnatNode('d'))
        ->and(rutnatNode("(() => { let l = m.resizeTile(d, 'tasks', 'left'); const w = by(l).tasks.w; for (let n = 0; n < 4; n++) l = m.resizeTile(l, 'tasks', 'left'); return [w, by(l).tasks.w]; })()"))->toBe([7, 4])
        ->and(rutnatNode("m.resizeTile(d, 'activity', 'right')"))->toBe(rutnatNode('d'));
});

it('lämnar inga överlapp, inga lyft och listan oförändrad efter något steg', function () {
    $svar = rutnatNode(implode(' ', [
        '(() => {',
        'const before = JSON.stringify(d); const bad = [];',
        'const hit = (a, b) => a.x < b.x + b.w && b.x < a.x + a.w && a.y < b.y + b.h && b.y < a.y + a.h;',
        'for (const t of d) for (const dir of ["left","right","up","down"]) for (const fn of ["moveTile","resizeTile"]) {',
        'const out = m[fn](d, t.i, dir);',
        'for (const a of out) for (const b of out) if (a !== b && hit(a, b)) bad.push("overlap " + fn + t.i + dir);',
        'for (const a of out) if (a.y > 0 && !out.some((b) => b !== a && hit({ ...a, y: a.y - 1 }, b))) bad.push("lift " + fn + t.i + dir);',
        '}',
        'if (JSON.stringify(d) !== before) bad.push("mutated");',
        'return bad; })()',
    ]));

    expect($svar)->toBe([]);
});

it('ger ramen en knapp med etikett och lyssnare på piltangenterna', function () {
    $ram = rutnatKod('components/OverviewPanelFrame.vue');

    expect($ram)->toContain('<button')
        ->toContain('overview-tile-handle')
        ->toContain('min-h-11')
        ->toContain('aria-describedby="overview-customize-hint"')
        ->toContain('container.overview.customize.handle')
        ->toContain('@keydown')
        ->toContain('shiftKey')
        ->toContain('ArrowUp')
        ->toContain('ArrowDown')
        ->toContain('ArrowLeft')
        ->toContain('ArrowRight');
});

it('läser upp panelens plats och använder funktionerna i vyn', function () {
    $vy = rutnatVy();

    expect($vy)->toContain('aria-live="polite"')
        ->toContain('moveTile')
        ->toContain('resizeTile')
        ->toContain('container.overview.customize.position')
        ->toContain('id="overview-customize-hint"');
});

it('har orden för handtaget, platsen och tipset', function () {
    $ui = require lang_path('en/ui.php');
    $customize = $ui['container']['overview']['customize'];

    foreach (['handle', 'position', 'hint'] as $nyckel) {
        expect($customize[$nyckel] ?? '')->not->toBe('');
    }
});
