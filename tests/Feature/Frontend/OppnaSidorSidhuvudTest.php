<?php

use App\Support\InfoPage;
use Illuminate\Support\Facades\File;

use function Pest\Laravel\get;

/*
 * M189 · issue #2771, ADR-0136 § 2 och 3: sidhuvudet, innehållsförteckningen
 * och tabellkorten på de öppna sidorna. Rutterna provas på riktigt; vyerna
 * ritas i webbläsaren, så de läses som källkod.
 */
function publicPageKod(string $sokvag): string
{
    return File::get(resource_path($sokvag));
}

it('ritar PublicPage med band för gästen och dagens rubrik för en inloggad', function () {
    $kod = publicPageKod('js/components/PublicPage.vue');

    expect($kod)
        ->toContain('title: { type: String, required: true }')
        ->toContain('intro: { type: String, default: null }')
        ->toContain('<slot />')
        ->toContain('landing-dark bg-landing-pine')
        ->toContain('font-serif text-4xl md:text-5xl')
        ->toContain('mx-auto w-full max-w-7xl px-4 py-12 md:py-16')
        ->toContain('text-3xl font-semibold')
        ->toContain('mx-auto max-w-5xl pt-12')
        ->toContain('mx-auto max-w-5xl pb-12 pt-6')
        ->not->toContain('text-center');

    foreach (['Info', 'Changelog', 'Help'] as $sida) {
        expect(publicPageKod("js/pages/{$sida}.vue"))
            ->toContain('<PublicPage')
            ->toContain('defineOptions({ layout: publicPageLayout });');
    }

    expect(publicPageKod('js/layouts/publicLayout.js'))->toContain('export const publicPageLayout');
});

it('skjuter in en inloggads rubrik förbi förteckningen bara när sidan har en', function () {
    $kod = publicPageKod('js/components/PublicPage.vue');

    expect($kod)
        ->toContain('hasContents: { type: Boolean, default: false }')
        ->toMatch("/isSignedIn\s*\?\s*\['mx-auto max-w-5xl pt-12', hasContents \? 'lg:pl-\[18rem\]' : ''\]\s*:\s*'landing-dark bg-landing-pine text-ink'/");

    // En gång i kommentaren och en gång i klassen, ingen annanstans.
    expect(substr_count($kod, 'lg:pl-[18rem]'))->toBe(2);

    // De två måtten hör ihop: 15rem + gap-12 (3rem) = 18rem.
    expect(publicPageKod('js/pages/Info.vue'))
        ->toContain(':has-contents="hasContents"')
        ->toContain('lg:grid-cols-[15rem_minmax(0,1fr)] lg:items-start lg:gap-12');
});

it('ger förteckning åt /terms, /privacy, /dpa och /security men inte åt de korta sidorna', function () {
    foreach (['terms', 'privacy', 'dpa', 'security'] as $sida) {
        $headings = get('/'.$sida)->assertOk()->viewData('page')['props']['headings'];

        expect(count($headings))->toBeGreaterThanOrEqual(8, $sida);
    }

    foreach (['refund-policy', 'subprocessors', 'about'] as $sida) {
        $headings = get('/'.$sida)->assertOk()->viewData('page')['props']['headings'];

        expect(count($headings))->toBeLessThan(8, $sida);
    }
});

it('pekar varje länk i förteckningen på ett id som finns i texten', function () {
    foreach (['terms', 'privacy', 'dpa', 'security'] as $sida) {
        $props = get('/'.$sida)->viewData('page')['props'];

        foreach ($props['headings'] as $rubrik) {
            expect($rubrik)->toHaveKeys(['id', 'title'])->and(array_keys($rubrik))->toBe(['id', 'title']);
            expect($props['body'])->toContain('id="'.$rubrik['id'].'"');
        }
    }
});

it('ger InfoPage både html och rubrikerna på nivå 2', function () {
    $rot = sys_get_temp_dir().'/infopage-'.uniqid();
    File::ensureDirectoryExists($rot.'/en/pages');
    File::put($rot.'/en/pages/x.md', "## Ett\n\ntext\n\n### Under\n\n## Två\n");

    $rendered = (new InfoPage($rot))->rendered('x', 'en');

    expect($rendered['headings'])->toBe([
        ['id' => 'ett', 'title' => 'Ett'],
        ['id' => 'tva', 'title' => 'Två'],
    ])->and($rendered['html'])->toContain('id="ett"');
    expect((new InfoPage($rot))->rendered('saknas', 'en'))->toBeNull();

    File::deleteDirectory($rot);
});

it('ritar förteckningen från lg: som sticky kolumn och under lg: som stängd details', function () {
    $kod = publicPageKod('js/pages/Info.vue');

    expect($kod)
        ->toContain('MIN_HEADINGS = 8')
        ->toContain("t('help.contents')")
        ->toContain('<nav')
        ->toContain('lg:sticky')
        ->toContain('lg:overflow-y-auto')
        ->toContain('lg:max-h-')
        ->toMatch('/<details class="[^"]*\blg:hidden\b/')
        ->not->toMatch('/<details[^>]*\bopen\b/')
        ->toContain('min-h-11')
        ->toContain('text-ink-muted')
        ->not->toContain('text-slate-600');

    expect(publicPageKod('css/app.css'))->toMatch('/\.help-content--wide :is\(h2, h3, h4\)\s*\{[^}]*scroll-margin-top/');
});

it('gör tabellrader till kort under md: med roller för skärmläsaren', function () {
    $css = publicPageKod('css/app.css');
    $kod = publicPageKod('js/pages/Info.vue');

    expect($css)
        ->toMatch('/@media \(max-width: 47\.99rem\)\s*\{\s*\.help-content--wide table,/')
        ->toContain('content: attr(data-label);')
        ->toContain('clip-path: inset(50%);');

    foreach (["'role', 'table'", "'role', 'row'", "'role', 'cell'", "'role', 'columnheader'", "'role', 'rowgroup'", "'data-label'"] as $nal) {
        expect($kod)->toContain($nal);
    }

    expect(File::get(lang_path('en/pages/subprocessors.md')))->toContain('|');
});

it('ger ändringsloggens datum text-ink-muted', function () {
    expect(publicPageKod('js/pages/Changelog.vue'))
        ->toContain('text-ink-muted')
        ->not->toContain('text-slate-600');
});
