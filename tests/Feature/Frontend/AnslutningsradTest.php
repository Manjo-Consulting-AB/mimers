<?php

use Illuminate\Support\Facades\File;

/*
 * Nätverksfel utan svar — M140 · issue 2232, se
 * [[ADR-0079 Övervakning]] § Tillägg 2026-12-09.
 *
 * **Källkodsprov och inte sidprov.** Lyssnaren, raden och stängningen sker i
 * klienten: Inertia skickar `inertia:networkError` i webbläsaren, och en
 * svarskropp i sviten bär bara rotvyn. Det som går att pröva på serversidan är
 * därför formen på källkoden — vilken händelse som lyssnas på, vilket besök som
 * sparas, vilka nycklar som slås upp — samma form som ForhamtningTest och
 * GenomgangTest. Att raden faktiskt syns vid ett avbrott står i PR-kroppen.
 *
 * Kommentarer rensas bort före varje kontroll: filerna är fulla av svenska
 * docblock som förklarar varför, och en regel som letar efter `preventDefault`
 * ska inte kunna nöjas av en mening i ett docblock.
 *
 * Hjälparna har prefixet `anslutningsrad` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

/** En fil under resources/js, med kommentarer borta. */
function anslutningsradKod(string $sokvag): string
{
    $kod = File::get(resource_path($sokvag));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/*
 * Klart när: `app.js` registrerar en lyssnare på `inertia:networkError` som
 * alltid anropar `preventDefault()`, oberoende av om Sentry initieras.
 *
 * Att lyssnaren står efter `const appName` och före `createInertiaApp` bevisar
 * att den ligger på modulnivå och inte inuti `initSentry`, som bara körs när
 * propen `sentry` bär en DSN.
 */
it('stoppar alltid nätverksfelet, oavsett om Sentry initieras', function () {
    $kod = anslutningsradKod('js/app.js');

    expect($kod)->toContain("document.addEventListener('inertia:networkError'")
        ->toContain('event.preventDefault()');

    expect(strpos($kod, "'inertia:networkError'"))
        ->toBeGreaterThan(strpos($kod, 'const appName'))
        ->toBeLessThan(strpos($kod, 'createInertiaApp('));
});

/*
 * Klart när: `Lyssnaren visar raden bara när ett besök som inte är en
 * förhämtning pågår. Det pågående besöket sätts vid inertia:start och töms vid
 * inertia:finish.`
 *
 * Händelsen bär inte besöket, så app.js håller reda på det själv. En
 * förhämtning som faller tystas utan rad.
 */
it('visar raden bara för ett pågående besök och inte för en förhämtning', function () {
    $kod = anslutningsradKod('js/app.js');

    expect($kod)->toContain("document.addEventListener('inertia:start'")
        ->toContain("document.addEventListener('inertia:finish'")
        ->toContain('visit.prefetch')
        ->toMatch('/if \(! visit\.prefetch\) \{\s*ongoingVisit = visit;/s')
        ->toMatch('/if \(ongoingVisit === event\.detail\.visit\) \{/')
        ->toMatch('/event\.preventDefault\(\);\s*router\.flushAll\(\);\s*if \(ongoingVisit\) \{\s*showConnectionNotice\(\);/s');
});

/*
 * En fallen förhämtning städar sig inte själv när lyssnaren stoppar
 * händelsen: `onPrefetchError` anropas bara när Inertia får skicka händelsen
 * vidare, så förhämtningens löfte avgörs aldrig och posten ligger kvar i
 * `inFlightRequests`. Nästa klick på samma länk väntar då på ett löfte som
 * aldrig slår in. Lyssnaren tömmer förhämtningarna, så klicket går ut på nytt.
 */
it('tömmer förhämtningarna när ett anrop faller', function () {
    $kod = anslutningsradKod('js/app.js');

    preg_match("/document\.addEventListener\('inertia:networkError'.*?\n\}\);/s", $kod, $träff);
    $lyssnare = $träff[0] ?? '';

    expect($lyssnare)->toContain('router.flushAll()')
        ->toContain('if (ongoingVisit)');

    expect(strpos($lyssnare, 'router.flushAll()'))
        ->toBeGreaterThan(strpos($lyssnare, 'event.preventDefault()'))
        ->toBeLessThan(strpos($lyssnare, 'if (ongoingVisit)'));
});

/*
 * Klart när: `ConnectionNotice.vue renderas en gång bredvid App i setup`.
 */
it('renderar anslutningsraden en gång bredvid App', function () {
    $kod = anslutningsradKod('js/app.js');

    expect($kod)->toContain("import ConnectionNotice from './components/ConnectionNotice.vue'")
        ->and(substr_count($kod, 'h(ConnectionNotice)'))->toBe(1);

    expect(strpos($kod, 'h(ConnectionNotice)'))
        ->toBeGreaterThan(strpos($kod, 'setup('))
        ->toBeLessThan(strpos($kod, 'app.use(plugin).mount(el)'));
});

/*
 * Klart när: `ConnectionNotice.vue ... har role="status", en stängknapp med
 * aria-label ur connection.dismiss och försvinner vid inertia:success.`
 *
 * Den är fast placerad och ligger ovanför mobilens flikrad, som är `z-20` och
 * `bottom-0`; raden är `z-30` och har en nederkant som lämnar plats åt den på
 * mobilen.
 */
it('ritar raden med statusroll, stängknapp och stänger vid nästa lyckade besök', function () {
    $kod = anslutningsradKod('js/components/ConnectionNotice.vue');

    expect($kod)->toContain('role="status"')
        ->toContain("t('connection.lost')")
        ->toContain("t('connection.dismiss')")
        ->toContain(':aria-label=')
        ->toContain('class="fixed')
        ->toContain('bottom-14')
        ->toContain('md:bottom-0')
        ->toContain("document.addEventListener('inertia:success'")
        ->toContain('@click="hide"');
});

it('delar radens tillstånd ur en enda ref med show och hide', function () {
    $kod = anslutningsradKod('js/composables/useConnectionNotice.js');

    expect($kod)->toContain('const visible = ref(false)')
        ->toContain('export function useConnectionNotice()')
        ->toContain('show:')
        ->toContain('hide:');
});

/*
 * Klart när: `lang/en/ui.php har connection.lost och connection.dismiss med
 * texterna ur issuen.`
 */
it('har texterna för anslutningsraden i ui.php', function () {
    expect(trans('ui.connection.lost', [], 'en'))
        ->toBe("Couldn't reach Mimers. Check your connection and try again.");

    expect(trans('ui.connection.dismiss', [], 'en'))->toBe('Dismiss');
});

/*
 * Klart när: `ItemForm.vue returnerar false ur onNetworkError vid uppladdningen
 * av bilden.`
 *
 * Uppladdningen visar redan sitt eget fel på Documents-fliken. Ett `false` ur
 * besökets egen krok hindrar Inertia från att skicka `inertia:networkError`
 * alls, så den delade raden läggs inte ovanpå det felet.
 */
it('låter bilduppladdningen visa sitt eget fel i stället för den delade raden', function () {
    $kod = anslutningsradKod('js/components/ItemForm.vue');

    expect($kod)->not->toContain('onNetworkError: () => fail(null),');

    expect($kod)->toMatch('/onNetworkError:\s*\(\)\s*=>\s*\{[^}]*fail\(null\);[^}]*return false;/s');
});

/*
 * Klart när: `SENTRY_IGNORED_MESSAGES och scrubSentryEvent är oförändrade.`
 *
 * Nätverksfelet fångas i lyssnaren och ska inte filtreras bort som ett
 * meddelandemönster; listan bär fortfarande exakt de två kända brusarna, och
 * `scrubSentryEvent` är samma grind och samma tre rensningar som förut.
 */
it('lämnar Sentrys filter oförändrade', function () {
    $kod = anslutningsradKod('js/app.js');

    preg_match('/const SENTRY_IGNORED_MESSAGES = \[(.*?)\];/s', $kod, $träff);
    $lista = $träff[1] ?? '';

    expect($lista)->toContain('/ResizeObserver loop/i')
        ->toContain('/Non-Error promise rejection captured/i');

    expect(str_contains($lista, 'HttpNetworkError'))->toBeFalse();
    expect(substr_count($lista, '/i,'))->toBe(2);

    expect($kod)->toContain('if (! isOurOwnError(event)) {')
        ->toContain('delete event.request.cookies')
        ->toContain('delete event.user.ip_address');

    expect(str_contains($kod, 'HttpNetworkError'))->toBeFalse();
});
