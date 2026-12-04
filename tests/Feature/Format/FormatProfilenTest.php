<?php

use Illuminate\Support\Facades\File;

/*
 * Issue 2035 · M122 · Formatet i profilen, se [[ADR-0114 Format för tal och
 * datum]] § 3.
 *
 * Klart när: fältet *Number and date format* står efter *Unit system*,
 * *Same as browser* är första valet med webbläsarens tagg, varje format har
 * ett exempel räknat av `Intl`, och valet sparas med profilens Save.
 *
 * Exemplen prövas mot samma funktioner klienten anropar — renderingen i en
 * webbläsare går inte att pröva här, och formateringen är ren funktion.
 * Sparandet prövas i InstallningsvyerTest, där profilens flöde bor.
 *
 * Hjälparna har prefixet `formatProfil` (Pest delar namnrymd mellan
 * testfilerna när hela sviten körs).
 */

/** Profilsidans källkod med kommentarer borta, som de andra källkodsproven. */
function formatProfilKod(): string
{
    $kod = File::get(resource_path('js/pages/Settings/Profile.vue'));

    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/** Kör en snutt mot formatmodulen och datumregeln i node. */
function formatProfilKör(string $skript): string
{
    $kod = implode("\n", [
        "const { pathToFileURL } = await import('node:url');",
        'const f = await import(pathToFileURL('
            .json_encode(resource_path('js/composables/useFormat.js'), JSON_UNESCAPED_SLASHES).').href);',
        'const d = await import(pathToFileURL('
            .json_encode(resource_path('js/composables/useRelativeDate.js'), JSON_UNESCAPED_SLASHES).').href);',
        $skript,
    ]);

    $rader = [];
    $status = 0;

    exec('node --input-type=module -e '.escapeshellarg($kod).' 2>&1', $rader, $status);

    expect($status)->toBe(0, implode("\n", $rader));

    return implode("\n", $rader);
}

/*
 * `Intl` skriver hårda mellanslag (U+00A0) i svenska tal och datum, medan
 * exemplen i ADR:en skrivs med vanliga. Provet jämför det läsaren ser.
 */
function formatProfilNormalisera(string $text): string
{
    return str_replace(["\u{00A0}", "\u{202F}"], ' ', $text);
}

/*
 * Klart när: *Number and date format* står direkt efter *Unit system*, i
 * samma formulär som profilens Save — det är den knappen som sparar valet.
 */
it('ställer Number and date format efter Unit system i profilens formulär', function () {
    $kod = formatProfilKod();

    $formulär = strpos($kod, '<form');
    $enhet = strpos($kod, 'id="unit_system"');
    $format = strpos($kod, 'id="format_locale"');
    $spara = strpos($kod, 'type="submit"');

    expect($formulär)->not->toBeFalse()
        ->and($enhet)->not->toBeFalse()
        ->and($format)->not->toBeFalse()
        ->and($spara)->not->toBeFalse()
        ->and($format)->toBeGreaterThan($enhet)
        ->and($format)->toBeGreaterThan($formulär)
        ->and($format)->toBeLessThan($spara);

    expect($kod)->toContain("t('settings.profile.format_locale')")
        ->toContain('name="format_locale"')
        ->toContain('format_locale: props.formatLocale');
});

/*
 * Klart när: *Same as browser* är första valet och sparar `null`; därefter
 * kommer listan i konfigurationens ordning, ur samma propp som valideringen
 * använder.
 */
it('gör Same as browser till första valet och följer formatlistan', function () {
    $kod = formatProfilKod();

    $forsta = strpos($kod, ':value="null"');
    $lista = strpos($kod, 'v-for="option in formatOptions"');

    expect($forsta)->not->toBeFalse()
        ->and($lista)->not->toBeFalse()
        ->and($forsta)->toBeLessThan($lista);

    expect($kod)->toContain("t('settings.profile.format_same_as_browser'")
        ->toContain('browserFormatLocale(props.formatLocales')
        ->toContain('props.formatLocales.map');
});

/*
 * Klart när: varje val visar ett exempel räknat med `Intl` — 3 310 000 öre
 * och 2026-12-02 14:05 i formatets form (ADR-0114 § 3, tabellen).
 *
 * Funktionerna är de profilen anropar; att raden sätts ihop av landets namn,
 * talet, datumet och klockslaget prövas här utan en webbläsare.
 */
it('räknar varje exempel med Intl', function () {
    $svar = json_decode(formatProfilKör(implode("\n", [
        'const date = new Date(2026, 11, 2, 14, 5);',
        'const exempel = (locale) => [',
        '    f.formatLocaleCountry(locale, "en"),',
        '    f.formatExampleAmount(3310000, locale),',
        '    d.formatLocaleDate(date, locale),',
        '    d.formatLocaleTime(date, locale),',
        '].join(" · ");',
        'process.stdout.write(JSON.stringify({',
        '    sv: exempel("sv-SE"),',
        '    us: exempel("en-US"),',
        '    gb: exempel("en-GB"),',
        '    de: exempel("de-DE"),',
        '}));',
    ])), true, 512, JSON_THROW_ON_ERROR);

    expect(formatProfilNormalisera($svar['sv']))->toBe('Sweden · 33 100,00 · 2026-12-02 · 14:05')
        ->and(formatProfilNormalisera($svar['us']))->toBe('United States · 33,100.00 · 12/2/2026 · 02:05 PM')
        ->and(formatProfilNormalisera($svar['gb']))->toBe('United Kingdom · 33,100.00 · 02/12/2026 · 14:05')
        ->and(formatProfilNormalisera($svar['de']))->toBe('Germany · 33.100,00 · 2.12.2026 · 14:05');
});

/*
 * Klart när: *Same as browser* visar den tagg webbläsaren faktiskt ger
 * (ADR-0114 § 2) — `sv` blir `sv-SE`, `en` blir `en-US`.
 */
it('visar webbläsarens tagg i Same as browser', function () {
    $svar = json_decode(formatProfilKör(implode('', [
        'process.stdout.write(JSON.stringify({',
        '    sv: f.browserFormatLocale(f.FORMAT_LOCALES, null, "sv"),',
        '    en: f.browserFormatLocale(f.FORMAT_LOCALES, null, "en"),',
        '}));',
    ])), true, 512, JSON_THROW_ON_ERROR);

    expect($svar)->toBe(['sv' => 'sv-SE', 'en' => 'en-US']);
});

/*
 * Exemplen skrivs aldrig in för hand: sidan räknar dem ur öretalet och det
 * fasta datumet, och källkoden bär ingen färdig form.
 */
it('skriver aldrig exemplen för hand', function () {
    $kod = formatProfilKod();

    foreach (['33 100,00', '33,100.00', '33.100,00', '12/2/2026', '02/12/2026', '14:05'] as $exempel) {
        expect($kod)->not->toContain($exempel);
    }

    expect($kod)->toContain('3310000')
        ->toContain('new Date(2026, 11, 2, 14, 5)')
        ->toContain('formatExampleAmount(')
        ->toContain('formatLocaleDate(')
        ->toContain('formatLocaleTime(');
});
