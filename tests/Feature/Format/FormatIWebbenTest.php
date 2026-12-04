<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

/*
 * Issue 2034 · M122 · Siffror och datum i användarens format — se
 * [[ADR-0114 Format för tal och datum]] § 2, § 4 och § 5.
 *
 * Modulen resources/js/composables/useFormat.js äger formatet, och
 * useRelativeDate.js äger datum- och klockslagsutskriften. Båda prövas i node
 * mot samma moduler klienten importerar — renderingen i webbläsaren går inte
 * att pröva här, och formateringen är ren funktion.
 *
 * Hjälparna har prefixet `formatI` (Pest delar namnrymd mellan testfilerna).
 */

/**
 * Kör en snutt mot useFormat.js i node och returnerar det den skriver ut.
 */
function formatIKör(string $skript): string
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

    return implode("\n", $rader);
}

/** Kör en snutt mot datumregeln och de två presentationsmodulerna. */
function formatIDatumKör(string $skript): string
{
    $kod = implode("\n", [
        "const { pathToFileURL } = await import('node:url');",
        'const d = await import(pathToFileURL('
            .json_encode(resource_path('js/composables/useRelativeDate.js'), JSON_UNESCAPED_SLASHES).').href);',
        'const i = await import(pathToFileURL('
            .json_encode(resource_path('js/components/itemPresentation.js'), JSON_UNESCAPED_SLASHES).').href);',
        $skript,
    ]);

    $rader = [];
    $status = 0;

    exec('node --input-type=module -e '.escapeshellarg($kod).' 2>&1', $rader, $status);

    expect($status)->toBe(0, implode("\n", $rader));

    return implode("\n", $rader);
}

/** Kör en snutt mot presentationsmodulen för egna fält. */
function formatIFaltKör(string $skript): string
{
    $kod = implode("\n", [
        "const { pathToFileURL } = await import('node:url');",
        'const f = await import(pathToFileURL('
            .json_encode(resource_path('js/components/fields/fieldPresentation.js'), JSON_UNESCAPED_SLASHES).').href);',
        $skript,
    ]);

    $rader = [];
    $status = 0;

    exec('node --input-type=module -e '.escapeshellarg($kod).' 2>&1', $rader, $status);

    expect($status)->toBe(0, implode("\n", $rader));

    return implode("\n", $rader);
}

/*
 * Strängen som `Intl` ger för svenska innehåller hårda mellanslag (U+00A0),
 * medan exemplen i ADR-0114 skrivs med vanliga. Provet jämför det läsaren
 * ser och inte vilket kodpunktstecken ICU valde.
 */
function formatINormalisera(string $text): string
{
    return str_replace(["\u{00A0}", "\u{202F}"], ' ', $text);
}

/** Källkoden med kommentarer borta, som GenomgangTest rensar. */
function formatIKodUtanKommentarer(string $kod): string
{
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

// --- formatet i siffrorna --------------------------------------------------

/*
 * Klart när: med `formatLocale = 'sv-SE'` visar `/finances` `33 100,00 kr` för
 * 3 310 000 öre i SEK, och itemets *Costs* visar datumet som `2026-12-02`.
 *
 * Beloppet går genom samma `formatAmount()` som donuten, brickan och
 * kostnadssektionen ritar, och datumet genom `formatDateOnly()` som itemets
 * kostnadsrad använder.
 */
it('formaterar belopp och numeriska datum i svenskt format', function () {
    $belopp = formatIKör("process.stdout.write(m.formatAmount(3310000, 'SEK', 'sv-SE'));");
    $datum = formatIDatumKör("process.stdout.write(i.formatDateOnly('2026-12-02', 'sv-SE'));");

    expect(formatINormalisera($belopp))->toBe('33 100,00 kr')
        ->and($datum)->toBe('2026-12-02');
});

/*
 * Klart när: med `formatLocale = 'en-US'` visas samma belopp som
 * `SEK 33,100.00` och datumet som `12/2/2026`.
 */
it('formaterar belopp och numeriska datum i amerikanskt format', function () {
    $belopp = formatIKör("process.stdout.write(m.formatAmount(3310000, 'SEK', 'en-US'));");
    $datum = formatIDatumKör("process.stdout.write(i.formatDateOnly('2026-12-02', 'en-US'));");

    expect(formatINormalisera($belopp))->toBe('SEK 33,100.00')
        ->and($datum)->toBe('12/2/2026');
});

/*
 * Tvåfaktorskortet på /settings/security skrev `totpConfirmedAt` rått i
 * meningen `settings.security.totp.confirmed_at`. Värdet är en DATE
 * (`Y-m-d`) från SecurityController, så en `en-US`-användare såg `2026-12-02`
 * i stället för `12/2/2026` (ADR-0114 § 4). Här fästs att värdet går genom
 * `formatDateOnly()` med formatet ur `useFormat()` — servern rörs inte.
 */
it('formaterar tvåfaktorns bekräftelsedatum i användarens format', function () {
    $källa = formatIKodUtanKommentarer(
        File::get(resource_path('js/pages/Settings/Security.vue')),
    );

    expect($källa)->toContain('const { formatLocale } = useFormat()')
        ->and($källa)->toContain('formatDateOnly(props.totpConfirmedAt, formatLocale)')
        ->and($källa)->not->toContain('date: props.totpConfirmedAt');

    expect(formatIDatumKör("process.stdout.write(i.formatDateOnly('2026-12-02', 'en-US'));"))
        ->toBe('12/2/2026');
});

/*
 * Ändringsloggen på /changelog skrev `entry.date` rått. Värdet är
 * releasedagen som `Y-m-d` ur ChangelogFile, så en `en-US`-användare såg
 * `2026-12-03` i stället för `12/3/2026` (ADR-0114 § 4). Här fästs att värdet
 * går genom `formatDateOnly()` med formatet ur `useFormat()`, och att ett
 * saknat datum blir en tom sträng.
 */
it('formaterar ändringsloggens releasedag i användarens format', function () {
    $källa = formatIKodUtanKommentarer(
        File::get(resource_path('js/pages/Changelog.vue')),
    );

    expect($källa)->toContain('const { formatLocale } = useFormat()')
        ->and($källa)->toContain("formatDateOnly(entry.date, formatLocale) ?? ''")
        ->and($källa)->not->toContain('{{ entry.date }}');

    expect(formatIDatumKör("process.stdout.write(i.formatDateOnly('2026-12-03', 'en-US'));"))
        ->toBe('12/3/2026');
});

/*
 * Versionens egenfält gick tidigare bara genom formatet när de var ja/nej;
 * tal och datum stod som råa lagrade strängar (punkt som decimaltecken och
 * `2026-12-02`) medan samma fält på itemets översikt följde formatet. Nu går
 * alla typer genom `formatFieldValue()`, och ett tomt värde blir radens ord.
 * Jämförelsen `changed` görs fortsatt på råvärdena.
 */
it('formaterar versionens egenfält efter typ och format', function () {
    $källa = formatIKodUtanKommentarer(
        File::get(resource_path('js/components/ItemVersionDialog.vue')),
    );

    expect($källa)->toContain('formatFieldValue(field, formatLocale.value, t)')
        ->and($källa)->not->toContain('empty(field.value)');

    $svar = json_decode(formatIFaltKör(implode('', [
        'const t = (key) => key;',
        'process.stdout.write(JSON.stringify({',
        'datum: f.formatFieldValue({ type: "date", value: "2026-12-02" }, "sv-SE", t),',
        'datumUs: f.formatFieldValue({ type: "date", value: "2026-12-02" }, "en-US", t),',
        'tal: f.formatFieldValue({ type: "number", value: "1985.5" }, "sv-SE", t),',
        'talUs: f.formatFieldValue({ type: "number", value: "1985.5" }, "en-US", t),',
        'tomt: f.formatFieldValue({ type: "text", value: null }, "sv-SE", t),',
        '}));',
    ])), true, 512, JSON_THROW_ON_ERROR);

    expect($svar)->toBe([
        'datum' => '2026-12-02',
        'datumUs' => '12/2/2026',
        'tal' => '1985,5',
        'talUs' => '1985.5',
        // Raden faller tillbaka på `item.version.empty`.
        'tomt' => null,
    ]);
});

/*
 * Filterchipsen och den tomma träfflistans mening skrev egna fälts tal och
 * datum som råvärden ur adressen: `2026-12-02` även för en-US och punkt även
 * för sv-SE (ADR-0114 § 4). Nu går de absoluta värdena genom
 * `formatFieldValue()` med formatet, medan de relativa värdena fortsatt blir
 * snabbvalets ord och adressens värden lämnas orörda.
 */
it('formaterar egna fälts filtervärden efter formatet', function () {
    foreach (['components/ItemFilterBar.vue', 'pages/Containers/Items/Index.vue'] as $fil) {
        expect(formatIKodUtanKommentarer(File::get(resource_path("js/{$fil}"))))
            ->toContain('t, formatLocale.value)');
    }

    $kod = implode("\n", [
        "const { pathToFileURL } = await import('node:url');",
        'const f = await import(pathToFileURL('
            .json_encode(resource_path('js/components/itemFilter.js'), JSON_UNESCAPED_SLASHES).').href);',
        'const t = (key, params = {}) => key + JSON.stringify(params);',
        'const fields = [{ ulid: "D", label: "Köpt", type: "date" }, { ulid: "N", label: "Vikt", type: "number" }];',
        'const filter = { q: null, tags: [], category: null, fields: { D: { min: "2026-12-02", max: "within:30" }, N: { max: "1985.5" } } };',
        'const etiketter = (format) => f.activeFilters(filter, [], [], fields, t, format).map((entry) => entry.label);',
        'process.stdout.write(JSON.stringify({ sv: etiketter("sv-SE"), us: etiketter("en-US"), adress: filter.fields }));',
    ]);

    $rader = [];
    $status = 0;
    exec('node --input-type=module -e '.escapeshellarg($kod).' 2>&1', $rader, $status);
    expect($status)->toBe(0, implode("\n", $rader));

    $svar = json_decode(implode("\n", $rader), true, 512, JSON_THROW_ON_ERROR);

    expect($svar['sv'])->toBe([
        'item.index.filter_label_field_range{"label":"Köpt","min":"2026-12-02","max":"item.index.filter_field_within{\\"days\\":\\"30\\"}"}',
        'item.index.filter_label_field_max{"label":"Vikt","value":"1985,5"}',
    ])->and($svar['us'])->toBe([
        'item.index.filter_label_field_range{"label":"Köpt","min":"12/2/2026","max":"item.index.filter_field_within{\\"days\\":\\"30\\"}"}',
        'item.index.filter_label_field_max{"label":"Vikt","value":"1985.5"}',
    ])->and($svar['adress'])->toBe([
        'D' => ['min' => '2026-12-02', 'max' => 'within:30'],
        'N' => ['max' => '1985.5'],
    ]);
});

/*
 * Klart när: med `formatLocale = null` och `navigator.language = 'sv'` visas
 * samma som för `sv-SE` (ADR-0114 § 2).
 *
 * Regeln prövas direkt med webbläsarens tagg som argument — i node finns
 * ingen webbläsare, och `navigator.language` ska vara det enda som skiljer.
 */
it('följer webbläsaren när formatet är null', function () {
    $svar = json_decode(formatIKör(implode('', [
        'process.stdout.write(JSON.stringify({',
        'sv: m.resolveFormatLocale(null, "sv"),',
        'en: m.resolveFormatLocale(null, "en"),',
        'de: m.resolveFormatLocale(null, "de-AT"),',
        'okand: m.resolveFormatLocale(null, "xx"),',
        'vald: m.resolveFormatLocale("en-GB", "sv"),',
        '}));',
    ])), true, 512, JSON_THROW_ON_ERROR);

    expect($svar)->toBe([
        // Språkdelen ger den första taggen med samma språk.
        'sv' => 'sv-SE',
        'en' => 'en-US',
        'de' => 'de-DE',
        // En tagg utanför listan faller hela vägen till en-US.
        'okand' => 'en-US',
        // Ett valt format vinner över webbläsaren.
        'vald' => 'en-GB',
    ]);

    // Och resultatet är detsamma som om sv-SE hade varit valt.
    $viaBrowser = formatIKör("process.stdout.write(m.formatAmount(3310000, 'SEK', m.resolveFormatLocale(null, 'sv')));");

    expect(formatINormalisera($viaBrowser))->toBe('33 100,00 kr');
});

/*
 * En webbläsartagg utanför listan faller till en-US också när sidans språk
 * skickas in som sista förval: `fallbackLanguage` prövas bara när det inte
 * finns någon webbläsartagg alls (ADR-0114 § 2). Annars hade sidans språk
 * kunnat ge ett annat format än beloppen så snart `page.props.locale` blev
 * något annat än `en` (ADR-0114 § Beslut 2026-12-02 punkt 4).
 */
it('låter inte sidans språk ta över en okänd webbläsartagg', function () {
    $svar = json_decode(formatIKör(implode('', [
        'process.stdout.write(JSON.stringify({',
        'okand: m.resolveFormatLocale(null, "pl-PL", m.FORMAT_LOCALES, "sv"),',
        'utanWebblasare: m.resolveFormatLocale(null, null, m.FORMAT_LOCALES, "sv"),',
        '}));',
    ])), true, 512, JSON_THROW_ON_ERROR);

    expect($svar)->toBe([
        // En tagg utan träff faller till en-US, inte till sidans språk.
        'okand' => 'en-US',
        // Utan webbläsartagg är sidans språk det enda förvalet som finns.
        'utanWebblasare' => 'sv-SE',
    ]);
});

/*
 * Klart när: ingen fil under resources/js anropar `Intl.NumberFormat('en'`
 * eller har konstanten `LOCALE = 'en'` för tal.
 *
 * Kommentarer rensas bort före kontrollen: docblocken får beskriva den gamla
 * formen, men koden får inte använda den. `'en-US'` är inte `'en'` — CLDR
 * behandlar dem lika, och filstorleken i attachmentPresentation.js speglar
 * serverns `Number::fileSize()` och är undantagen från § 4:s regel.
 */
it('har inget kvar av det engelska talformatet', function () {
    $syndare = [];

    foreach (File::allFiles(resource_path('js')) as $fil) {
        if (! in_array($fil->getExtension(), ['js', 'vue'], true)) {
            continue;
        }

        $kod = formatIKodUtanKommentarer($fil->getContents());

        if (str_contains($kod, "Intl.NumberFormat('en'") || str_contains($kod, 'Intl.NumberFormat("en"')) {
            $syndare[] = $fil->getRelativePathname().': Intl.NumberFormat(\'en\'';
        }

        if (preg_match("/\bLOCALE\s*=\s*'en'/", $kod) === 1) {
            $syndare[] = $fil->getRelativePathname().': LOCALE = \'en\'';
        }
    }

    expect($syndare)->toBe([]);
});

// --- klockslaget -----------------------------------------------------------

/*
 * Klart när: med `sv-SE` visar *Container details* och andra klockslag
 * `14:05`, och med `en-US` `02:05 PM` (ADR-0114 § 4).
 *
 * `formatEventDate()` är formen *Container details* använder; den bygger sin
 * tid på `formatLocaleTime()`, så provet fäster både 24- och 12-timmarsformen
 * vid samma ögonblick.
 */
it('skriver klockslag med 12 eller 24 timmar efter formatet', function () {
    $svar = json_decode(formatIDatumKör(implode('', [
        'const t = (key) => key;',
        'const date = new Date("2026-12-02T14:05:00Z");',
        'process.stdout.write(JSON.stringify({',
        'sv: d.formatEventDate(date.toISOString(), { t, locale: "sv-SE", today: "2026-12-02", timezone: "UTC" }).text,',
        'us: d.formatEventDate(date.toISOString(), { t, locale: "en-US", today: "2026-12-02", timezone: "UTC" }).text,',
        'absolut: d.formatLocaleDateTime(date.toISOString(), { locale: "en-US", timezone: "UTC" }),',
        '}));',
    ])), true, 512, JSON_THROW_ON_ERROR);

    expect(formatINormalisera($svar['sv']))->toBe('date.today 14:05')
        ->and(formatINormalisera($svar['us']))->toBe('date.today 02:05 PM')
        ->and(formatINormalisera($svar['absolut']))->toBe('12/2/2026 02:05 PM');
});

// --- orden följer språket --------------------------------------------------

/*
 * Klart när: diagrammets månadsetikett är engelsk (`Dec 26`) även med
 * `sv-SE` (ADR-0114 § 4).
 *
 * Etiketten är ett ord och läses ur `page.props.locale`, inte ur
 * `formatLocale`; etiketten ska alltså inte röras av formatvalet. Provet
 * fäster både källan (vilken propp som skickas) och formen `Intl` ger för
 * språket.
 */
it('behåller månadsnamnet på språket', function () {
    $källa = File::get(resource_path('js/components/TransactionTimeChart.vue'));

    expect($källa)->toContain('const locale = computed(() => page.props.locale)')
        ->toContain('label: periodLabel(group.key.period, locale.value)')
        ->and($källa)->not->toContain('formatLocale');

    $etikett = implode("\n", [
        "process.stdout.write(new Intl.DateTimeFormat('en', { month: 'short', year: '2-digit' })",
        '.format(new Date(2026, 11, 1)));',
    ]);

    $rader = [];
    $status = 0;

    exec('node --input-type=module -e '.escapeshellarg($etikett).' 2>&1', $rader, $status);

    expect($status)->toBe(0, implode("\n", $rader))
        ->and(implode("\n", $rader))->toBe('Dec 26');
});

// --- /finances ------------------------------------------------------------

/*
 * Den delade proppen är vägen fram till formatet: sidan ritar talen med
 * `formatLocale`, som FormatLocaleTest visar att servern skickar. Här fästs
 * den vid just `/finances`, som är ytan issuen nämner.
 */
it('bär personens format till /finances', function () {
    withoutVite();

    $konto = Account::factory()->create();
    $anvandare = User::factory()->create(['format_locale' => 'sv-SE']);
    $konto->users()->attach($anvandare, ['role' => 'owner']);

    Container::factory()->for($konto, 'account')->create();

    actingAs($anvandare)->get('/finances')->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('formatLocale', 'sv-SE')
            ->where('locale', 'en')
        );
});
