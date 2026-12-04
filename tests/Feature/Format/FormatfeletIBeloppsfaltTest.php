<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

/*
 * Issue 615 · M122 · Felet i beloppsfältet följer formatet — se
 * [[ADR-0114 Format för tal och datum]] § 6.
 *
 * Sedan issue 2036 avvisar webben själv ett belopp där formatets
 * tusentalsavgränsare står fel. Den här issuen ger avvisningen en egen
 * mening: `error.cost.amount_format_invalid` säger hur beloppet ska skrivas
 * i användarens eget format, med `:example` räknat av
 * `formatAmountExample()` i useFormat.js. `cost.amount_invalid` står kvar
 * oförändrad för servern, REST och MCP, som godtar både punkt och komma.
 *
 * Exemplet prövas mot samma funktion klienten anropar — renderingen i
 * webbläsaren går inte att pröva här, och formateringen är ren funktion.
 * Formulärens anrop är en källkodsregel, som grannfilerna.
 *
 * Hjälparna har prefixet `formatfel` — Pest delar namnrymd mellan
 * testfilerna.
 */

/** Kör en snutt mot useFormat.js i node och returnerar det den skriver ut. */
function formatfelKör(string $skript): string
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

/** Exempelbeloppet 1200,50 skrivet i ett format. */
function formatfelExempel(string $locale): string
{
    $svar = formatfelKör(
        'process.stdout.write(JSON.stringify(m.formatAmountExample('
        .json_encode($locale).')));'
    );

    $varde = json_decode($svar, true);

    return is_string($varde) ? $varde : '';
}

/** Fältets text tolkad med `parseAmount()` för ett format. */
function formatfelTolka(string $text, string $locale): ?string
{
    $svar = formatfelKör(
        'process.stdout.write(JSON.stringify(m.parseAmount('
        .json_encode($text, JSON_UNESCAPED_UNICODE).', '
        .json_encode($locale).')));'
    );

    $varde = json_decode($svar, true);

    return is_string($varde) ? $varde : null;
}

/** Källkoden med kommentarer borta, som grannprovets hjälpare. */
function formatfelKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

// --- meningen --------------------------------------------------------------

/*
 * Klart när: `error.cost.amount_format_invalid` finns med en `:example`-
 * parameter, och `error.cost.amount_invalid` är oförändrad.
 */
it('har en egen mening för formatfelet med platshållaren :example', function () {
    expect(Lang::get('ui.error.cost.amount_format_invalid', ['example' => '1200.50'], 'en'))
        ->toBe("The amount doesn't match your number format. Write it as 1200.50.")
        ->and(Lang::get('ui.error.cost.amount_format_invalid', ['example' => '1200,50'], 'en'))
        ->toBe("The amount doesn't match your number format. Write it as 1200,50.");
});

it('lämnar serverns mening för ett belopp som inte är ett tal', function () {
    expect(Lang::get('ui.error.cost.amount_invalid', [], 'en'))
        ->toBe('The amount is not a number. Write it as 1200.50 or 1200,50.');
});

// --- exemplet --------------------------------------------------------------

/*
 * Klart när: exemplet blir `1200.50` för `en-US` och `1200,50` för `sv-SE`
 * och `de-DE`. Det räknas av `formatAmountForInput()` i useFormat.js, med
 * två decimaler oberoende av formulärets valuta.
 */
it('skriver 1200,50 i användarens format', function () {
    expect(formatfelExempel('en-US'))->toBe('1200.50')
        ->and(formatfelExempel('sv-SE'))->toBe('1200,50')
        ->and(formatfelExempel('de-DE'))->toBe('1200,50');
});

// --- tolkaren --------------------------------------------------------------

/*
 * Klart när: ett ogiltigt belopp under `sv-SE` avvisas av webben, så att
 * fältet visar den nya meningen med `1200,50`. Tolkaren svarar `null` för
 * allt som inte är ett tal, också där kommat är formatets decimaltecken och
 * servern annars hade läst texten som ett belopp.
 */
it('avvisar text som inte är ett tal i svenskt format', function () {
    expect(formatfelTolka('abc', 'sv-SE'))->toBeNull()
        ->and(formatfelTolka('12,,5', 'sv-SE'))->toBeNull()
        ->and(formatfelTolka('1.200,50', 'sv-SE'))->toBeNull();
});

/* Samma avvisning för `en-US`, där punkten är decimaltecknet. */
it('avvisar text som inte är ett tal i amerikanskt format', function () {
    expect(formatfelTolka('abc', 'en-US'))->toBeNull()
        ->and(formatfelTolka('12..5', 'en-US'))->toBeNull()
        ->and(formatfelTolka('1,200.50.5', 'en-US'))->toBeNull();
});

/*
 * Gränserna: ett tomt fält är fortsatt en tom sträng — servern säger till om
 * ett värde saknas — och ett tal med för många decimaler är fortfarande ett
 * tal, så att serverns egen text om decimalerna visas.
 */
it('lämnar tomt fält och tal med för många decimaler till servern', function () {
    expect(formatfelTolka('', 'sv-SE'))->toBe('')
        ->and(formatfelTolka('1200,505', 'sv-SE'))->toBe('1200.505')
        ->and(formatfelTolka('', 'en-US'))->toBe('');
});

/*
 * En inledande eller avslutande decimalavgränsare med siffror är ett tal som
 * gick att spara före webbens egen avvisning — antalsfältet prövas av
 * serverns `numeric` och `decimal:0,6` — och normaliseras till den form
 * servern läser: `.5` → `0.5`, `5.` → `5`.
 */
it('normaliserar ett tal med inledande eller avslutande decimaltecken', function () {
    expect(formatfelTolka('.5', 'en-US'))->toBe('0.5')
        ->and(formatfelTolka('5.', 'en-US'))->toBe('5')
        ->and(formatfelTolka(',5', 'sv-SE'))->toBe('0.5')
        ->and(formatfelTolka('5,', 'sv-SE'))->toBe('5')
        ->and(formatfelTolka('-.5', 'en-US'))->toBe('-0.5');
});

/* Utan siffror finns inget tal att normalisera, och texten avvisas. */
it('avvisar ensamt decimaltecken och ensamt minustecken', function () {
    expect(formatfelTolka('.', 'en-US'))->toBeNull()
        ->and(formatfelTolka(',', 'sv-SE'))->toBeNull()
        ->and(formatfelTolka('-', 'en-US'))->toBeNull()
        ->and(formatfelTolka('12..5', 'en-US'))->toBeNull();
});

// --- formulären ------------------------------------------------------------

/*
 * Klart när: `33100,00` i skapaformuläret och i redigeringen visar
 * "… Write it as 1200.50." för `en-US`, och ett ogiltigt antal visar samma
 * text under antalsfältet. Båda formulären ställer den nya meningen med
 * exemplet ur formatfunktionen.
 */
it('använder den nya meningen och exemplet i skapaformuläret', function () {
    $form = formatfelKod('components/TransactionForm.vue');

    expect($form)->toContain("t('error.cost.amount_format_invalid', { example: formatAmountExample() })")
        ->and($form)->toContain("form.setError('amount',")
        ->and($form)->toContain("form.setError('quantity',");

    // Den gamla meningen hör till servern och REST; webben använder den inte.
    expect($form)->not->toContain('error.cost.amount_invalid');
});

it('använder den nya meningen och exemplet i redigeringen', function () {
    $vy = formatfelKod('components/ItemCostSection.vue');

    expect($vy)->toContain("editForm.setError('amount', t('error.cost.amount_format_invalid', { example: formatAmountExample() }))")
        ->and($vy)->toContain("editForm.setError('quantity', t('error.cost.amount_format_invalid', { example: formatAmountExample() }))");

    expect($vy)->not->toContain('error.cost.amount_invalid');
});
