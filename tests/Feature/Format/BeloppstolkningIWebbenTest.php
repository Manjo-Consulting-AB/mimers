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
function beloppTolka(string $text, string $locale): ?string
{
    $svar = beloppKör(
        'process.stdout.write(JSON.stringify(m.parseAmount('
        .json_encode($text, JSON_UNESCAPED_UNICODE).', '
        .json_encode($locale).')));'
    );

    $varde = json_decode($svar, true);

    return is_string($varde) ? $varde : null;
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

/** Serverns antal (`1.500000`) skrivet som fältets text för ett format. */
function beloppAntalForFalt(?string $quantity, string $locale): string
{
    $svar = beloppKör(
        'process.stdout.write(JSON.stringify(m.formatQuantityForInput('
        .json_encode($quantity).', '.json_encode($locale).')));'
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
 * Klart när: `33100,00` och `1,23` inte skickas för `en-US`, och `33100.00`
 * inte skickas för `de-DE`. Kommat respektive punkten är formatets
 * tusentalsavgränsare och står inte före exakt tre siffror, så tolkaren
 * svarar `null` och formuläret stannar i webbläsaren — servern kan inte
 * avvisa formen, eftersom `MinorUnits` godtar komma som decimaltecken.
 */
it('signalerar ett ogiltigt belopp när tusentalsavgränsaren står fel', function () {
    expect(beloppTolka('33100,00', 'en-US'))->toBeNull()
        ->and(beloppTolka('1,23', 'en-US'))->toBeNull()
        ->and(beloppTolka('33100.00', 'de-DE'))->toBeNull()
        ->and(beloppTolka('33.10,00', 'de-DE'))->toBeNull();
});

// --- antalet ---------------------------------------------------------------

/* Antalet tolkas på samma sätt som beloppet. */
it('tolkar antalet med formatets decimaltecken', function () {
    expect(beloppTolka('1,5', 'sv-SE'))->toBe('1.5')
        ->and(beloppTolka('1,5', 'de-DE'))->toBe('1.5')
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

/*
 * Klart när: antalet förifylls i formatets decimaltecken utan
 * tusentalsavgränsare — `1,5` för `de-DE`, inte serverns `1.500000` — och
 * ett orört antal skickas inte. Nollorna efter decimaltecknet bär inget.
 */
it('förifyller antalet i formatets decimaltecken utan tusentalsavgränsare', function () {
    expect(beloppAntalForFalt('1.500000', 'de-DE'))->toBe('1,5')
        ->and(beloppAntalForFalt('2.000000', 'sv-SE'))->toBe('2')
        ->and(beloppAntalForFalt(null, 'sv-SE'))->toBe('');
});

// --- formulären ------------------------------------------------------------

/*
 * Båda fälten använder tolkaren: skapaformuläret tolkar belopp och antal i
 * `transform()`, och redigeringen tolkar dem i `patchBody()`. Jämförelsen
 * mot `savedAmount` står kvar, så ett orört belopp skickas aldrig.
 *
 * Webben avvisar dessutom ett ogiltigt belopp själv: `parseAmount()` ger
 * `null`, felet ställs på fältet med `error.cost.amount_format_invalid`,
 * och formuläret skickas inte ([[ADR-0114 Format för tal och datum]] § 6,
 * issue 615).
 */
it('tolkar belopp och antal i skapaformuläret', function () {
    $form = beloppKod('components/TransactionForm.vue');

    expect($form)->toContain('parseAmount(data.amount)')
        ->and($form)->toContain('parseAmount(data.quantity)')
        ->and($form)->toContain("from '../composables/useFormat.js'");
});

it('avvisar ett ogiltigt belopp och antal i skapaformuläret', function () {
    $form = beloppKod('components/TransactionForm.vue');

    expect($form)->toContain("form.setError('amount', t('error.cost.amount_format_invalid', { example: formatAmountExample() }))")
        ->and($form)->toContain("form.setError('quantity', t('error.cost.amount_format_invalid', { example: formatAmountExample() }))")
        // Kontrollen står före transform() och post(): inget skickas.
        ->and($form)->toMatch("/form\\.setError\\('amount'[\\s\\S]*form\\s*\\.transform\\(/");

    // Felet avbryter: utan `return` skulle formuläret skickas ändå.
    expect($form)->toMatch('/if \(form\.errors\.amount \|\| form\.errors\.quantity\) \{\s*focusFirstError\(\);\s*return;\s*\}/');
});

it('tolkar belopp och antal i redigeringen men jämför med det förifyllda värdet', function () {
    $vy = beloppKod('components/ItemCostSection.vue');

    expect($vy)->toContain('body.amount = parseAmount(editForm.amount)')
        ->and($vy)->toContain('parseAmount(editForm.quantity)')
        ->and($vy)->toContain('editForm.amount !== savedAmount');

    // Förifyllningen går genom formatets decimaltecken, inte en hård punkt.
    expect($vy)->toContain('return formatAmountForInput(amount, currency);');
});

it('avvisar ett ogiltigt antal i redigeringen och jämför antalet med det förifyllda värdet', function () {
    $vy = beloppKod('components/ItemCostSection.vue');

    expect($vy)->toContain('editForm.quantity !== savedQuantity')
        ->and($vy)->toContain('savedQuantity = editForm.quantity')
        ->and($vy)->toContain('formatQuantityForInput(cost.quantity, formatLocale.value)')
        ->and($vy)->toContain("editForm.setError('quantity', t('error.cost.amount_format_invalid', { example: formatAmountExample() }))")
        ->and($vy)->toContain("editForm.setError('amount', t('error.cost.amount_format_invalid', { example: formatAmountExample() }))");

    // `null` från patchBody() avbryter före patch(): inget skickas.
    expect($vy)->toMatch('/const body = patchBody\(cost\);\s*if \(body === null\) \{\s*focusFirstError\(\);\s*return;\s*\}/');
});
