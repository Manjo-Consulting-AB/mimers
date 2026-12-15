<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

/*
 * Panelernas innehåll följer panelens storlek ([[ADR-0126 Översiktens fria
 * rutnät]] § 6). Mätningen går inte att köra här; formen provas som källa,
 * med kommentarerna borta.
 */

function storlekUtanKommentarer(string $fil): string
{
    $kod = (string) File::get(base_path($fil));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return $kod;
}

it('mäter raderna i composablen useFitRows', function () {
    $kod = storlekUtanKommentarer('resources/js/composables/useFitRows.js');

    expect($kod)->toContain('export function useFitRows')
        ->toContain('ResizeObserver')
        ->toContain('disconnect')
        ->toContain('nextTick')
        ->toContain('offsetTop')
        ->toContain('clientHeight')
        ->toContain('stackLimit');
});

it('döljer rader som inte får plats och länkar vidare', function () {
    $uppgifter = storlekUtanKommentarer('resources/js/components/ContainerTasksPanel.vue');
    $oversikt = storlekUtanKommentarer('resources/js/pages/Containers/Overview.vue');

    expect($uppgifter)->toContain('useFitRows')
        ->toContain('@container')
        ->toContain('v-show="shown === null || index < shown"')
        ->toContain('container.overview.more')
        ->toContain('href="/tasks"');

    expect($oversikt)->toContain('useFitRows')
        ->toContain('@container')
        ->toContain('container.overview.more')
        ->toContain(':href="itemListUrl"')
        ->toContain('/history')
        ->toContain('itemsShown === null || index < itemsShown')
        ->toContain('activityShown === null || index < activityShown');
});

it('skickar stackLimits till rätt panel', function () {
    $oversikt = storlekUtanKommentarer('resources/js/pages/Containers/Overview.vue');

    expect($oversikt)->toContain('stackLimits: { type: Object')
        ->toContain('props.stackLimits.tasks')
        ->toContain('props.stackLimits.items')
        ->toContain('props.stackLimits.activity')
        ->toContain('props.stackLimits.images');
});

it('mäter bilderna och hämtar inte dolda bilder', function () {
    $kod = storlekUtanKommentarer('resources/js/components/RecentImagesPanel.vue');

    expect($kod)->toContain('useFitRows')
        ->toContain('stackLimit');

    preg_match_all('#<img\b[^>]*>#s', $kod, $bilder);

    expect($bilder[0])->not->toBeEmpty();

    foreach ($bilder[0] as $bild) {
        expect($bild)->toContain('loading="lazy"');
    }
});

it('har den kompakta raden som prop och ritar panelen med den', function () {
    $rad = storlekUtanKommentarer('resources/js/components/TodoRow.vue');
    $panel = storlekUtanKommentarer('resources/js/components/ContainerTasksPanel.vue');

    expect($rad)->toContain('compact: { type: Boolean, default: false }');
    expect($panel)->toMatch('#<TodoRow[^>]*\scompact\s#s');
});

it('sätter varje @xl-klass i ett uttryck som beror på compact', function () {
    $rad = storlekUtanKommentarer('resources/js/components/TodoRow.vue');

    foreach (explode("\n", $rad) as $linje) {
        if (str_contains($linje, '@xl:')) {
            expect($linje)->toContain('compact');
        }
    }

    expect(substr_count($rad, 'compact ?'))->toBeGreaterThan(5);
});

it('ger items två kolumner först när panelen är bred nog', function () {
    $oversikt = storlekUtanKommentarer('resources/js/pages/Containers/Overview.vue');

    expect($oversikt)->toContain('@2xl:grid-cols-2');
    expect($oversikt)->not->toContain('lg:grid-cols-2');
});

it('har ordet för +N more', function () {
    $ord = Lang::get('ui.container.overview.more', [], 'en');

    expect($ord)->toContain(':count');
    expect(File::get(base_path('lang/en/ui.php')))->toContain("'more' => '+:count more'");
});
