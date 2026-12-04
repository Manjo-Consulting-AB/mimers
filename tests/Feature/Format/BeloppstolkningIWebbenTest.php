<?php

use Illuminate\Support\Facades\File;

/*
 * Issue 2036 · M122 · Beloppsfältet läser formatet — se
 * [[ADR-0114 Format för tal och datum]] § 6.
 *
 * Tolkningen är ren funktion och prövas i node mot samma modul klienten
 * importerar, som grannfilen FormatIWebbenTest. Formulärens anrop av
 * tolkaren är en källkodsregel: renderingen i webbläsaren går inte att pröva
 * här.
 *
 * Hjälparna har prefixet `belopp` — Pest delar namnrymd mellan testfilerna.
 */

/** Kör en snutt mot useFormat.js i node och returnerar det den skriver ut. */
function beloppKör(string $skript): string
{
    $kod = implode("\n", [
        "const { pathToFileURL } = await import('node:url');",
        'const m = await import(pathToFileURL('
            .json_encode(resource_path('js/composables/useFormat.js'), JSON_UNESCAPED_SLASHES).').href);',
        $skript,
    ]);

    $rader = [];
    $status = 0;

    exec('node --input-type=module -e '.escapeshellarg($kod).' 2>&1', $rader, $status);

    expect($status)->toBe(0, implode("\n", $rader));

    return trim(implode("\n", $rader));
}

/** Fältets text tolkad med `parseAmount()` för ett format. */
function beloppTolka(string $text, string $locale): string
{
    $svar = beloppKör(
        'process.stdout.write(JSON.stringify(m.parseAmount('
        .json_encode($text, JSON_UNESCAPED_UNICODE).', '
        .json_encode($locale).')));'
    );

    $varde = json_decode($svar, true);

    return is_string($varde) ? $varde : '';
}

/** Ett belopp i minsta enhet skrivet som fältets text för ett format. */
function beloppForFalt(int $amount, string $currency, string $locale): string
{
    $svar = beloppKör(
        'process.stdout.write(JSON.stringify(m.formatAmountForInput('
        .$amount.', '.json_encode($currency).', '.json_encode($locale).')));'
    );

    $varde = json_decode($svar, true);

    return is_string($varde) ? $varde : '';
}

/** Källkoden med kommentarer borta, som grannprovets hjälpare. */
function beloppKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

// --- tolkningen ------------------------------------------------------------

/*
 * Klart när: `33 100,00`, `33100,00` och `33100.00` skickas alla som
 * `33100.00` för `sv-SE`. De hårda mellanslagen prövas separat nedan.
 */
it('tolkar svenska belopp med eller utan tusentalsavgränsare', function () {
    foreach (['33 100,00', '33100,00', '33100.00'] as $text) {
        expect(beloppTolka($text, 'sv-SE'))->toBe('33100.00');
    }
});

/*
 * Klart när: `33,100.00` skickas som `33100.00` för `en-US`, medan
 * `33100,00` lämnas oförändrat. Det andra fallet prövas för sig nedan.
 */
it('tolkar amerikanska belopp där kommat är tusentalsavgränsare', function () {
    expect(beloppTolka('33,100.00', 'en-US'))->toBe('33100.00')
        ->and(beloppTolka('1,234,567.89', 'en-US'))->toBe('1234567.89');
});

/* Klart när: `33.100,00` skickas som `33100.00` för `de-DE`. */
it('tolkar tyska belopp där punkten är tusentalsavgränsare', function () {
    expect(beloppTolka('33.100,00', 'de-DE'))->toBe('33100.00');
});

/* Klart när: `-1 250,50` för `sv-SE` skickas som `-1250.50`. */
it('behåller minustecknet', function () {
    expect(beloppTolka('-1 250,50', 'sv-SE'))->toBe('-1250.50');
});

/*
 * Mellanslag, `U+00A0` och `U+202F` tas alltid bort, även när formatets
 * tusentalsavgränsare är ett annat tecken.
 */
it('tar bort vanliga, hårda och smala hårda mellanslag', function () {
    expect(beloppTolka('1 200', 'sv-SE'))->toBe('1200')
        ->and(beloppTolka("1\u{00A0}200", 'sv-SE'))->toBe('1200')
        ->and(beloppTolka("1\u{202F}200", 'sv-SE'))->toBe('1200')
        ->and(beloppTolka("33\u{00A0}100,00", 'sv-SE'))->toBe('33100.00');
});

/*
 * Klart när: `33100,00` skickas oförändrat för `en-US`, eftersom kommat är
 * formatets tusentalsavgränsare och inte står före exakt tre siffror. Att
 * `MinorUnits` sedan tolkar kommat som decimaltecken i stället för att svara
 * `cost.amount_invalid` står under `Frågor och antaganden` i PR:en.
 */
it('lämnar ett belopp med felplacerad tusentalsavgränsare orört', function () {
    expect(beloppTolka('33100,00', 'en-US'))->toBe('33100,00')
        ->and(beloppTolka('1,23', 'en-US'))->toBe('1,23')
        ->and(beloppTolka('33.10,00', 'de-DE'))->toBe('33.10,00');
});

// --- antalet ---------------------------------------------------------------

/* Antalet tolkas på samma sätt som beloppet. */
it('tolkar antalet med formatets decimaltecken', function () {
    expect(beloppTolka('1,5', 'sv-SE'))->toBe('1.5')
        ->and(beloppTolka('1.5', 'en-US'))->toBe('1.5')
        ->and(beloppTolka('', 'sv-SE'))->toBe('');
});

// --- förifyllningen --------------------------------------------------------

/*
 * Klart när: redigeringen förifyller `33100,00` för `sv-SE` och `33100.00`
 * för `en-US`, utan tusentalsavgränsare.
 */
it('förifyller beloppet i formatets decimaltecken utan tusentalsavgränsare', function () {
    expect(beloppForFalt(3310000, 'SEK', 'sv-SE'))->toBe('33100,00')
        ->and(beloppForFalt(3310000, 'SEK', 'en-US'))->toBe('33100.00')
        ->and(beloppForFalt(1234567890, 'SEK', 'sv-SE'))->toBe('12345678,90')
        ->and(beloppForFalt(-125050, 'SEK', 'sv-SE'))->toBe('-1250,50');
});

// --- formulären ------------------------------------------------------------

/*
 * Båda fälten använder tolkaren: skapaformuläret tolkar belopp och antal i
 * `transform()`, och redigeringen tolkar dem i `patchBody()`. Jämförelsen
 * mot `savedAmount` står kvar, så ett orört belopp skickas aldrig.
 */
it('tolkar belopp och antal i skapaformuläret', function () {
    $form = beloppKod('components/TransactionForm.vue');

    expect($form)->toContain('parseAmount(data.amount)')
        ->and($form)->toContain('parseAmount(data.quantity)')
        ->and($form)->toContain("from '../composables/useFormat.js'");
});

it('tolkar belopp och antal i redigeringen men jämför med det förifyllda värdet', function () {
    $vy = beloppKod('components/ItemCostSection.vue');

    expect($vy)->toContain('body.amount = parseAmount(editForm.amount)')
        ->and($vy)->toContain('parseAmount(editForm.quantity)')
        ->and($vy)->toContain('editForm.amount !== savedAmount');

    // Förifyllningen går genom formatets decimaltecken, inte en hård punkt.
    expect($vy)->toContain('return formatAmountForInput(amount, currency);');
});
