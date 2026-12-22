import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

/*
 * Användarens format för tal och datum, se [[ADR-0114 Format för tal och
 * datum]] § 2, § 4 och § 5. Modulen är webbens ENDA ställe som väljer talets
 * form: belopp, antal, styckpris, decimalsiffror och decimaltecken går genom
 * `Intl.NumberFormat` här. Datumen stannar i `useRelativeDate.js` där
 * `DatumregelTest` vaktar `toLocaleDateString`, men de tar sitt format
 * härifrån — se `useFormat()`.
 *
 * **Formatet är personens, språket är gränssnittets.** Den delade proppen
 * `formatLocale` bär användarens BCP 47-tagg, och `locale` bär fortfarande
 * språket. Ord — månadsnamn, veckodagar, *in 3 days* — följer språket, och
 * därför rör den här modulen dem inte (§ 4).
 *
 * **Modulen läser också tillbaka.** `parseAmount()` gör fältets text till
 * den form `MinorUnits` tar emot ([[ADR-0114 Format för tal och datum]] § 6),
 * och `formatAmountForInput()` skriver ett befintligt belopp i formatets
 * decimaltecken till redigeringens fält.
 *
 * **Listan är en kopia av config/formats.php.** Servern skickar bara
 * `formatLocale` till varje sida; hela listan behövs för webbläsarens förval
 * (§ 2) och går därför inte att läsa ur en propp utan att lägga en ny nyckel
 * i den delade proppen. Ordningen är betydelsefull — samma språk ger det
 * första formatet — och kopian får inte glida ifrån serverns lista.
 */
export const FORMAT_LOCALES = [
    'en-US',
    'en-GB',
    'sv-SE',
    'nb-NO',
    'da-DK',
    'fi-FI',
    'de-DE',
    'nl-NL',
    'fr-FR',
    'es-ES',
];

const FALLBACK_FORMAT = 'en-US';

/** Webbläsarens språktagg, eller null där det inte finns någon webbläsare. */
function browserLanguage() {
    return typeof navigator !== 'undefined' && typeof navigator.language === 'string'
        ? navigator.language
        : null;
}

/*
 * Formatet att formatera med: användarens valda tagg, annars webbläsarens
 * (§ 2). `sv` blir `sv-SE` och `en` blir `en-US` genom att första taggen med
 * samma språk vinner; en okänd tagg faller hela vägen till `en-US`.
 *
 * `fallbackLanguage` är sidans språk och används bara när det inte finns
 * någon webbläsartagg alls — en serverrenderad sida eller en miljö utan
 * `navigator`. I en webbläsare avgör alltid `navigator.language`, så
 * språket kan inte smyga in som format där.
 *
 * `browser`, `available` och `fallbackLanguage` går att skicka in så att
 * regeln kan prövas i node utan en webbläsare.
 */
export function resolveFormatLocale(formatLocale = null, browser = browserLanguage(), available = FORMAT_LOCALES, fallbackLanguage = null) {
    if (formatLocale) {
        return formatLocale;
    }

    const language = (tag) => String(tag).split('-')[0].toLowerCase();

    if (browser) {
        if (available.includes(browser)) {
            return browser;
        }

        // En tagg utan träff i listan faller hela vägen till en-US — aldrig
        // vidare till sidans språk, som är ett ord och inte ett format.
        return available.find((tag) => language(tag) === language(browser)) ?? FALLBACK_FORMAT;
    }

    if (fallbackLanguage) {
        const matching = available.find((tag) => language(tag) === language(fallbackLanguage));

        if (matching) {
            return matching;
        }
    }

    return FALLBACK_FORMAT;
}

/** Formatet ur sidans propp, med § 2:s förval när proppen är tom. */
export function currentFormatLocale() {
    return resolveFormatLocale(usePage().props?.formatLocale ?? null);
}

/*
 * Taggen som *Same as browser* visar i profilen ([[ADR-0114 Format för tal
 * och datum]] § 3): den tagg webbläsaren faktiskt ger, upplöst mot listan
 * enligt § 2. Valet sparar `null`, men användaren ska se vilket format som
 * gäller just nu.
 *
 * `browser` går att skicka in så att regeln kan prövas i node utan en
 * webbläsare, precis som `resolveFormatLocale()`.
 */
export function browserFormatLocale(available = FORMAT_LOCALES, fallbackLanguage = null, browser = browserLanguage()) {
    return resolveFormatLocale(null, browser, available, fallbackLanguage);
}

/*
 * Landets namn i gränssnittets språk, till profilens formatval. Formatets
 * tagg är BCP 47, och regionen är delen efter bindestrecket (`sv-SE` → `SE`).
 * Ordet följer språket och siffrorna formatet ([[ADR-0114 Format för tal och
 * datum]] § 4), så namnet hämtas ur `Intl.DisplayNames` i stället för att
 * skrivas in per format.
 *
 * En motor utan `DisplayNames` får taggen själv som namn: ett val som går att
 * läsa är bättre än ett tomt.
 */
export function formatLocaleCountry(locale, language = 'en') {
    const region = String(locale).split('-')[1];

    try {
        return new Intl.DisplayNames([language], { type: 'region' }).of(region) ?? locale;
    } catch {
        return locale;
    }
}

/*
 * Exemplens belopp, räknat ur minsta enhet: 3 310 000 öre blir 33 100,00.
 * Talet skrivs utan valuta — valutan är kontots, och exemplet visar talets
 * form. Räknas av `Intl` och skrivs aldrig in för hand
 * ([[ADR-0114 Format för tal och datum]] § 3).
 */
export function formatExampleAmount(amount, locale) {
    return new Intl.NumberFormat(locale, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(amount / 100);
}

/**
 * Beloppet i användarens format. Talet kommer ur servern som ett heltal i
 * minsta valutaenhet ([[ADR-0016 Kostnadsregistrering]] § Konsekvenser:
 * aldrig ett flyttal, och avrundning sker först vid presentation), och
 * valutans decimaler kommer ur CLDR via `Intl`.
 *
 * `Intl` kastar på en kod den inte känner igen, och `currency` valideras som
 * tre bokstäver och inget annat (StoreItemTransactionRequest), så en okänd
 * kod är möjlig i databasen. Då visas talet med två decimaler i stället för
 * att kasta: en felaktig decimal är ett mindre fel än en startsida som inte
 * ritas alls.
 *
 * `wholeWithoutDecimals` skriver ett jämnt belopp utan decimaler (`€39`, inte
 * `€39.00`), för startsidans priser. Ett belopp med ören behåller dem.
 */
export function formatAmount(amount, currency, locale = currentFormatLocale(), { wholeWithoutDecimals = false } = {}) {
    let formatter;

    try {
        formatter = new Intl.NumberFormat(locale, { style: 'currency', currency });
    } catch {
        formatter = new Intl.NumberFormat(locale, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    const digits = formatter.resolvedOptions().maximumFractionDigits;
    const value = amount / 10 ** digits;

    if (wholeWithoutDecimals && Number.isInteger(value)) {
        const { style, currency: code } = formatter.resolvedOptions();

        formatter = new Intl.NumberFormat(locale, { style, currency: code, minimumFractionDigits: 0, maximumFractionDigits: 0 });
    }

    return formatter.format(value);
}

/*
 * Antal × styckpris (issue 1781 · ADR-0102 § Riktning 6). Styckpriset räknas
 * fram vid visningen ur beloppet och antalet och avrundas till valutans
 * decimaler — det lagras aldrig. Returnerar `null` utan ett giltigt antal.
 */
export function unitPriceParts(amount, quantity, currency, locale = currentFormatLocale()) {
    const count = Number(quantity);

    if (quantity === null || quantity === undefined || ! Number.isFinite(count) || count <= 0) {
        return null;
    }

    return {
        quantity: new Intl.NumberFormat(locale, { maximumFractionDigits: 6 }).format(count),
        price: formatAmount(Math.round(Math.abs(amount) / count), currency, locale),
    };
}

/* Beloppet med tecken: en intäkt får `+` framför. */
export function formatSignedAmount(amount, currency, kind, locale = currentFormatLocale()) {
    return `${kind === 'income' ? '+' : ''}${formatAmount(amount, currency, locale)}`;
}

/**
 * Valutans antal decimaler enligt `Intl`, eller två för en kod den inte
 * känner igen. Används av beloppsfältet, som skriver om heltalet i minsta
 * enhet till en sträng utan att dividera (ItemCostSection).
 */
export function currencyDecimals(currency, locale = currentFormatLocale()) {
    try {
        return new Intl.NumberFormat(locale, { style: 'currency', currency })
            .resolvedOptions().maximumFractionDigits;
    } catch {
        return 2;
    }
}

/**
 * Formatets decimaltecken. Talfältet (fieldPresentation.js) bevarar
 * siffrorna som de kom och byter bara ut decimaltecknet, så det behöver
 * tecknet och ingen formatering av talet.
 */
export function decimalSeparator(locale = currentFormatLocale()) {
    return new Intl.NumberFormat(locale)
        .formatToParts(1.5)
        .find((part) => part.type === 'decimal')?.value ?? '.';
}

/**
 * Formatets tusentalsavgränsare ur `Intl`, eller `null` där formatet inte
 * grupperar. Läses ur `formatToParts()` och aldrig ur en egen tabell
 * ([[ADR-0114 Format för tal och datum]] § 6).
 */
function groupSeparator(locale) {
    return new Intl.NumberFormat(locale)
        .formatToParts(1234567)
        .find((part) => part.type === 'group')?.value ?? null;
}

/**
 * Tolkar fältets text som användaren skrev den till den form `MinorUnits`
 * redan tar emot: siffror, ett valfritt minustecken och punkt som
 * decimaltecken ([[ADR-0114 Format för tal och datum]] § 6). Returnerar
 * `null` när texten inte går att tolka, så att formuläret kan stanna i
 * webbläsaren och visa `error.cost.amount_format_invalid` i stället för att skicka
 * en gissning till servern.
 *
 * Reglerna, i ordning:
 *
 * 1. Mellanslag, `U+00A0` och `U+202F` tas alltid bort.
 * 2. Formatets tusentalsavgränsare tas bort, men bara där den står före
 *    exakt tre siffror. Står den någon annanstans är texten ogiltig och
 *    `null` returneras — servern kan inte göra den bedömningen, eftersom
 *    `MinorUnits` godtar komma som decimaltecken.
 * 3. Formatets decimaltecken blir punkt. Det andra av punkt och komma godtas
 *    också som decimaltecken, om det inte är formatets tusentalsavgränsare.
 * 4. Det som blev kvar måste vara ett tal. En inledande eller avslutande
 *    decimalavgränsare med siffror godtas och normaliseras (`.5` → `0.5`,
 *    `5.` → `5`), så att ett antal som gick att spara före webbens egen
 *    avvisning inte stoppas här. Ett tomt fält är fortsatt en giltig tom
 *    sträng, men `abc`, `12,,5` och `1.200,50` i ett format där kommat är
 *    decimaltecken avvisas här — servern läser komma som decimaltecken och
 *    skulle annars spara en gissning. Ett tal med för många decimaler, som
 *    `1200,505`, är fortfarande ett tal och får serverns egen text.
 *
 * `locale` går att skicka in så att reglerna kan prövas i node utan en
 * webbläsare, precis som `resolveFormatLocale()`.
 */
export function parseAmount(text, locale = currentFormatLocale()) {
    // 1. Alla slags mellanslag bort, också de hårda varianterna.
    let value = String(text ?? '').replace(/[\s\u00A0\u202F]/gu, '');

    const group = groupSeparator(locale);
    const decimal = decimalSeparator(locale);

    // 2. Tusentalsavgränsaren bara framför exakt tre siffror. Räknas först:
    // en enda felplacerad avgränsare gör hela texten ogiltig, hellre än att
    // några tas bort och resten blir kvar.
    if (group !== null && group !== '' && value.includes(group)) {
        const escaped = group.replace(/[.*+?^${}()|[\]\\]/gu, '\\$&');
        const beforeThreeDigits = new RegExp(`${escaped}(?=\\d{3}(?!\\d))`, 'gu');
        const occurrences = value.split(group).length - 1;
        const matched = (value.match(beforeThreeDigits) ?? []).length;

        if (matched !== occurrences) {
            return null;
        }

        value = value.replace(beforeThreeDigits, '');
    }

    // 3. Decimaltecknet blir punkt, och det andra av punkt och komma godtas
    // om det inte är formatets tusentalsavgränsare.
    if (decimal !== '.') {
        value = value.split(decimal).join('.');
    }

    const other = decimal === ',' ? '.' : ',';

    if (other !== group && other !== decimal && value.includes(other)) {
        value = value.split(other).join('.');
    }

    // 4. Kvar ska ett tal stå. Ett tomt fält är en giltig tom sträng — att
    // något saknas avgör servern. Allt annat som inte är ett tal avvisas
    // här, eftersom servern annars läser texten som ett belopp.
    if (value === '') {
        return '';
    }

    // En inledande eller avslutande decimalavgränsare med siffror är ett tal
    // som gick att spara före den här kontrollen: `.5` skrivs `0.5` och `5.`
    // skrivs `5`, samma form `MinorUnits` tar emot. Utan siffror — `.`, `,`
    // eller `-` — är texten fortfarande inget tal.
    if (! /^-?(?:\d+(?:\.\d*)?|\.\d+)$/u.test(value)) {
        return null;
    }

    if (value.startsWith('.')) {
        value = `0${value}`;
    } else if (value.startsWith('-.')) {
        value = `-0${value.slice(1)}`;
    }

    if (value.endsWith('.')) {
        value = value.slice(0, -1);
    }

    return value;
}

/**
 * Ett belopp i minsta enhet skrivet som fältets text: huvudenhet med
 * formatets decimaltecken och utan tusentalsavgränsare
 * ([[ADR-0114 Format för tal och datum]] § 6). 3 310 000 öre blir `33100,00`
 * för `sv-SE` och `33100.00` för `en-US`.
 *
 * Omvandlingen är strängaritmetik och aldrig en division, så ett belopp kan
 * inte tappa ett öre på vägen in i fältet. Antalet decimaler är valutans,
 * samma CLDR-siffror som `formatAmount()` läser.
 */
export function formatAmountForInput(amount, currency, locale = currentFormatLocale()) {
    const digits = currencyDecimals(currency, locale);
    const negative = amount < 0;
    const digitsText = String(Math.abs(amount)).padStart(digits + 1, '0');
    const fraction = digits === 0
        ? ''
        : `${decimalSeparator(locale)}${digitsText.slice(digitsText.length - digits)}`;

    return `${negative ? '-' : ''}${digitsText.slice(0, digitsText.length - digits)}${fraction}`;
}

/*
 * Exemplet i felet när webben avvisar ett belopp (issue 615): 1200,50 i
 * användarens format, `1200.50` för `en-US` och `1200,50` för `sv-SE` och
 * `de-DE`. `formatAmountForInput()` hämtar antalet decimaler ur valutan, så
 * exemplet räknas med euro — två decimaler — och inte med formulärets
 * valuta, som kan ha noll eller tre och då gett ett annat tal än 1200,50.
 *
 * Ingen mening byggs här: `:example` fylls med den här strängen i
 * `error.cost.amount_format_invalid`, och texten kommer ur `lang/`.
 */
export function formatAmountExample(locale = currentFormatLocale()) {
    return formatAmountForInput(120050, 'EUR', locale);
}

/**
 * Antalet skrivet som fältets text: formatets decimaltecken och utan
 * tusentalsavgränsare ([[ADR-0114 Format för tal och datum]] § 6). Servern
 * skickar antalet som `1.500000`, och fältet ska visa `1,5` för `de-DE` —
 * nollorna efter decimaltecknet bär inget och tas bort, så att ett orört
 * antal känns igen på sitt förifyllda värde.
 *
 * Strängen lämnas tom när antalet saknas.
 */
export function formatQuantityForInput(quantity, locale = currentFormatLocale()) {
    if (quantity === null || quantity === undefined || quantity === '') {
        return '';
    }

    const [whole, fraction = ''] = String(quantity).split('.');
    const trimmed = fraction.replace(/0+$/u, '');

    return trimmed === ''
        ? whole
        : `${whole}${decimalSeparator(locale)}${trimmed}`;
}

/*
 * Formatet som en reaktiv propp, och beloppsfunktionerna bundna till det.
 * Anroparen behöver inte känna till `formatLocale` för belopp — men för
 * numeriska datum skickas `formatLocale` vidare till `useRelativeDate.js`,
 * som äger datumutskriften.
 *
 *   const { formatAmount, formatLocale } = useFormat()
 *   formatAmount(total.amount, total.currency)
 *   formatDateOnly(cost.incurred_on, formatLocale.value)
 */
export function useFormat(fallbackLanguage = null) {
    const formatLocale = computed(() => resolveFormatLocale(usePage().props?.formatLocale ?? null, browserLanguage(), FORMAT_LOCALES, fallbackLanguage));

    return {
        formatLocale,
        formatAmount: (amount, currency, options) => formatAmount(amount, currency, formatLocale.value, options),
        formatSignedAmount: (amount, currency, kind) => formatSignedAmount(amount, currency, kind, formatLocale.value),
        unitPriceParts: (amount, quantity, currency) => unitPriceParts(amount, quantity, currency, formatLocale.value),
        currencyDecimals: (currency) => currencyDecimals(currency, formatLocale.value),
        decimalSeparator: () => decimalSeparator(formatLocale.value),
        parseAmount: (text) => parseAmount(text, formatLocale.value),
        formatAmountForInput: (amount, currency) => formatAmountForInput(amount, currency, formatLocale.value),
        formatAmountExample: () => formatAmountExample(formatLocale.value),
        formatQuantityForInput: (quantity) => formatQuantityForInput(quantity, formatLocale.value),
    };
}
