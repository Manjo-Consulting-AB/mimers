import { formatDateOnly } from '../itemPresentation.js';
import { decimalSeparator } from '../../composables/useFormat.js';
import { formatLocaleDate, formatLocaleTime } from '../../composables/useRelativeDate.js';
import { splitLinkedText } from '../itemLinks.js';

/*
 * Presentationen av egna fält, se issue 419 och [[ADR-0089 Egna fält på
 * items]] § Riktning 1–4.
 *
 * Egen modul och inte rader i vyerna, av samma skäl som itemPresentation.js:
 * funktionerna går att köra i node och en mall går inte att pröva. Tre regler
 * bor här, och de gäller både formuläret och itemets vy.
 *
 * **Ett fält utan värde ritas inte på itemet.** `customFieldRows` filtrerar
 * bort `null` och tomma strängar — samma regel som `itemFields()` gör för de
 * sex fasta fälten — så vyn aldrig visar en tom etikett eller ett påhittat
 * streck. Formuläret ritar dem, itemets vy inte
 * ([[ADR-0089 Egna fält på items]] § Riktning 2).
 *
 * **Värdet formateras efter typ.** Ett datum är `Y-m-d` och formateras med
 * `formatDateOnly()` — samma hjälpare som de sex fasta datumen, så ett
 * datumfält aldrig flyttar sig för att användaren bor i en annan tidszon. Ett
 * tal är en DECIMAL(20,6)-sträng ur servern ([[ADR-0089 Egna fält på items]]
 * § Riktning 9) och formateras med användarens FORMAT: decimaltecknet ur
 * `Intl` (useFormat.js), men siffrorna själva läses aldrig som ett flyttal och
 * heltalsdelen grupperas inte. 14 heltalssiffror och 6 decimaler är 20
 * värdesiffror, och en `Number` räcker bara till 15–16 — ett sådant tal hade
 * tappat sina sista decimaler på vägen till skärmen. Heltalsdelen skrivs ut
 * som den kom från servern, med inledande nollor borttagna, och decimalerna
 * hängs på orörda. Ett talfält är lika ofta ett årtal, ett serienummer eller
 * ett modellnummer som ett belopp, och `1,985` går med punkt som decimaltecken
 * att läsa som knappt två. Systemet lägger därför inte till några tecken som
 * användaren inte skrev, och fältet är `<input type="number">` som inte tar
 * emot avgränsare.
 *
 * **Ett ja/nej-fält räknas aldrig som tomt** ([[ADR-0099 Kryssrutefält]]).
 * Ett fält som inte är ikryssat betyder *nej* och ritas alltid, annars går
 * det inte att kryssa i på itemet. Det är undantaget från regeln ovan; raden
 * bär typen och det råa värdet så att vyn kan rita en kryssruta.
 *
 * **Typen bestämmer inmatningen.** `fieldInputType()` är hela regeln:
 * talfältet är `<input type="number">` och tar därmed bara tal, datumfältet
 * är webbläsarens datumväljare, och textfältet är ett vanligt textfält.
 *
 * **En serie är ett mätvärde med en tidpunkt** ([[ADR-0115 Seriefält]] § 4
 * och § 11, issue 620). Servern ger seriens senaste värde som `{at, value}`
 * ur `ItemResource::fields`, eller `null` när serien är tom. Raden visar
 * talet och tidpunkten i användarens format och tidszon; ett värde är ett
 * MÄTVÄRDE och inte ett årtal eller ett serienummer, så det grupperas som
 * ett tal (`1,301` för `en-US`) — till skillnad från talfältet, som skriver
 * siffrorna som de kom. Serien har dessutom en annan yta: raden öppnar en
 * panel, och en tom serie ritas bara för den som får ändra itemet, med
 * knappen *Add value*. Den regeln bor här av samma skäl som de andra — vyn
 * ska inte kunna rita en tom serie för en läsare.
 */

/**
 * Fälten i den form vyerna ritar dem, oavsett vilken resurs de kom ur.
 *
 * `ItemResource` (itemets formulär och vy) bär `id`, `label`, `type`, `scope`
 * och `value`; `ItemFieldResource` (containerns lista på skapandesidan) bär
 * `ulid` och `item` i stället. Skillnaden slätas ut HÄR och inte i två
 * komponenter, så formuläret har en form att förhålla sig till.
 *
 * @param {Array<object>} fields
 * @returns {Array<{id: string, label: string, type: string, scope: string, value: string|null}>}
 */
export function normalizeFields(fields) {
    return (fields ?? []).map((field) => ({
        id: field.id ?? field.ulid,
        label: field.label,
        type: field.type,
        scope: field.scope ?? (field.item == null ? 'container' : 'item'),
        value: field.value ?? null,
    }));
}

/**
 * Är värdet ett ikryssat ja/nej-fält? Servern ger `true`/`false`; en version
 * bär `true`, och en äldre sträng `1` läses på samma sätt.
 *
 * @param {unknown} value
 * @returns {boolean}
 */
export function isChecked(value) {
    return value === true || value === 1 || value === '1' || value === 'true';
}

/**
 * Ett tals värde som det ska stå i `<input type="number">`: nollorna i slutet
 * av decimaldelen borta, och decimalpunkten med dem när inget blir kvar.
 * `"763.000000"` blir `"763"` och `"763.500000"` blir `"763.5"`.
 *
 * Servern skickar DECIMAL(20,6) som en sträng med sex decimaler
 * ([[ADR-0089 Egna fält på items]] § Riktning 9), och formuläret ska visa
 * talet användaren skrev. Decimaltecknet är alltid punkt — inmatningen kräver
 * det och tar inte emot språkets format eller någon avgränsare. Heltalsdelen
 * lämnas orörd, och värdet går aldrig via `Number`: 20 värdesiffror ryms inte
 * i en `Number`. Ett värde som inte är en decimalsträng skrivs ut som det kom.
 *
 * @param {unknown} value
 * @returns {string}
 */
export function numberInputValue(value) {
    if (value === null || value === undefined || value === '') {
        return '';
    }

    const text = String(value).trim();
    const match = /^([+-]?)(\d+)(?:\.(\d+))?$/.exec(text);

    // Servern har redan prövat formatet (App\Actions\Field\ItemFieldInput);
    // ett värde som inte är en decimalsträng lämnas orört.
    if (match === null) {
        return value;
    }

    const [, sign, whole, fraction = ''] = match;
    const decimals = fraction.replace(/0+$/, '');

    return decimals === '' ? `${sign}${whole}` : `${sign}${whole}.${decimals}`;
}

/**
 * Formulärets startvärde för ett fält: en boolean för ja/nej, annars värdet
 * eller en tom sträng. Ett talfält går genom `numberInputValue()` så att
 * `"763.000000"` står som `"763"` i talfältet och inte som serverns sex
 * decimaler.
 *
 * @param {{type: string, value: unknown}} field
 * @returns {string|boolean}
 */
export function initialFieldValue(field) {
    if (field.type === 'boolean') {
        return isChecked(field.value);
    }

    if (field.type === 'number') {
        return numberInputValue(field.value);
    }

    return field.value ?? '';
}

/**
 * Har fältet ett sparat värde som ska stå direkt i formuläret? Ett ja/nej-fält
 * har alltid det: det har inget tomt läge att fälla ihop.
 *
 * @param {{type: string, value: unknown}} field
 * @returns {boolean}
 */
export function hasStoredValue(field) {
    return field.type === 'boolean'
        || (field.value !== null && field.value !== undefined && field.value !== '');
}

/**
 * Itemets egna fältrader: de som har ett värde, och alla ja/nej-fält.
 *
 * `key` är fältets ULID och inte rubriken: två fält får heta nästan samma sak,
 * och rubriken är användarens text. `label` är rubriken som den står. En rad
 * för ett ja/nej-fält bär dessutom `type: 'boolean'`, `fieldId` (ULID:en som
 * PATCH:en pekar på) och `checked` (det råa värdet).
 *
 * `options.timezone` är användarens IANA-tidszon, och `options.canEdit`
 * avgör om en tom serie ritas. Båda har förval så att anropare utan serier
 * (och proven) slipper skicka dem.
 *
 * En textrad vars värde innehåller en länk bär dessutom `segments` (delningen
 * för `LinkedText.vue`) och `links` (itemets `item_links`). Fälten delar EN
 * karta per item ([[ADR-0120 Länkar mellan items i fler fält]] § 4).
 *
 * @param {object} item itemet ur `ItemResource`
 * @param {string} locale användarens format
 * @param {(key: string) => string} [t] översättaren, för *Yes* och *No*
 * @param {{timezone?: string|null, canEdit?: boolean}} [options]
 * @returns {Array<{key: string, label: string, value: string|null, segments?: Array<object>, links?: Record<string, string>}>}
 */
export function customFieldRows(item, locale, t = (key) => key, options = {}) {
    const { timezone = null, canEdit = false } = options;

    return (item.fields ?? [])
        .filter((field) => {
            if (field.type === 'series') {
                return canEdit || seriesPoint(field.value) !== null;
            }

            return field.type === 'boolean' || hasValue(field.value);
        })
        .map((field) => {
            const row = {
                key: `field-${field.id}`,
                label: field.label,
                value: formatFieldValue(field, locale, t, timezone),
            };

            if (field.type === 'text') {
                // Kartan hör till itemet och bär bara de items läsaren får
                // öppna (ADR-0120 § 4). `segments` sätts när värdet innehåller
                // en länk av något slag — också en itemlänk läsaren INTE får
                // öppna, som ritas struken av LinkedText.vue.
                const links = item.item_links ?? {};
                const linked = splitLinkedText(row.value, links);

                if (linked.some((segment) => segment.kind !== 'text')) {
                    row.links = links;
                    row.segments = linkSegments(row.value, links);
                }
            }

            if (field.type === 'boolean') {
                row.type = 'boolean';
                row.fieldId = field.id;
                row.checked = isChecked(field.value);
            }

            if (field.type === 'series') {
                row.type = 'series';
                row.fieldId = field.id;
                row.latest = seriesPoint(field.value);
            }

            return row;
        });
}

/**
 * Finns ett värde att rita? Samma regel som `customFieldRows()` alltid har
 * använt för text, tal och datum: `null`, `undefined` och den tomma strängen
 * är tomma.
 *
 * @param {unknown} value
 * @returns {boolean}
 */
function hasValue(value) {
    return value !== null && value !== undefined && value !== '';
}

/**
 * Seriens senaste värde som `{at, value}`, eller `null` för en tom serie.
 * Servern ger redan det senaste värdet ([[ADR-0115 Seriefält]] § 6), så
 * ordningen räknas aldrig om här.
 *
 * @param {unknown} value
 * @returns {{at: string, value: string}|null}
 */
export function seriesPoint(value) {
    if (value === null || value === undefined || typeof value !== 'object') {
        return null;
    }

    return hasValue(value.at) && hasValue(value.value)
        ? { at: value.at, value: value.value }
        : null;
}

/**
 * Värdet som användaren ska läsa, formaterat efter fältets typ. Ett ja/nej-fält
 * ger alltid *Yes* eller *No* — aldrig `null` och aldrig `true`.
 *
 * @param {{type: string, value: string|boolean|{at: string, value: string}|null}} field
 * @param {string} locale
 * @param {(key: string) => string} [t] översättaren; `field.value.yes`/`no`
 * @param {string|null} [timezone] användarens tidszon, för en serie
 * @returns {string|null}
 */
export function formatFieldValue(field, locale, t = (key) => key, timezone = null) {
    if (field.type === 'boolean') {
        return t(isChecked(field.value) ? 'field.value.yes' : 'field.value.no');
    }

    if (field.type === 'series') {
        const point = seriesPoint(field.value);

        if (point !== null) {
            const number = formatSeriesNumber(point.value, locale);
            const at = formatSeriesDateTime(point.at, locale, timezone);

            return at === null ? number : `${number} · ${at}`;
        }

        // Ett filtervärde är en Decimal-sträng och inte en tidpunkt: chipen
        // ovanför listan visar det tal användaren filtrerade på.
        return hasValue(field.value) && typeof field.value !== 'object'
            ? formatSeriesNumber(field.value, locale)
            : null;
    }

    if (field.value === null || field.value === undefined || field.value === '') {
        return null;
    }

    if (field.type === 'date') {
        return formatDateOnly(field.value, locale);
    }

    if (field.type === 'number') {
        return formatDecimal(field.value, locale);
    }

    return field.value;
}

/**
 * Delar ett textvärde i segment: `{ text }` eller `{ text, href }`. En adress
 * börjar med `http://`, `https://` eller `www.` och slutar vid blanktecken;
 * skiljetecken i slutet hör inte till den, och en `)` stannar kvar bara om
 * adressen har en `(` före den. `www.` får `https://` framför sig i `href`.
 * Inget annat protokoll blir en länk. Vue escapar texten, ingen `v-html`.
 *
 * Sedan M134 (issue 2188) bygger regeln på `splitLinkedText()` i
 * resources/js/components/itemLinks.js, som också känner igen länkar till
 * items ([[ADR-0120 Länkar mellan items i fler fält]] § 2–4). Kartan
 * `links` är itemets `item_links`: ULID → relativ adress för de items
 * läsaren får öppna (issue 648). Ett segment som saknas i kartan ritas som
 * sin länktext; `LinkedText.vue` ritar det struket i stället.
 *
 * **En klistrad adress förblir en adress.** En adress på appens egen värd
 * som pekar på ett item blir `missing` i delningen när ULID:n inte finns i
 * kartan. Före M134 var den klickbar, och användaren ska inte se någon
 * ändring: en adress som börjar med ett protokoll eller `www.` behåller
 * därför sin `href` också när kartan saknar posten — men bara när segmentet
 * kommer från en KLISTRAD adress (`pasted`). En itemlänk vars länktext råkar
 * börja med `www.` eller `http(s)://`, som `[www.exempel.se](item:…)`, är
 * fortfarande bara länktext och ska inte bli en extern länk.
 *
 * @param {string|null} text
 * @param {Record<string, string>|null} [links] itemets `item_links`
 * @returns {Array<{text: string, href?: string}>}
 */
export function linkSegments(text, links = {}) {
    return splitLinkedText(text, links).map((segment) => {
        if (segment.kind === 'address' || segment.kind === 'item') {
            return { text: segment.text, href: segment.href };
        }

        if (segment.kind === 'missing' && segment.pasted === true
            && /^(?:https?:\/\/|www\.)/i.test(segment.text)) {
            return {
                text: segment.text,
                href: /^www\./i.test(segment.text) ? `https://${segment.text}` : segment.text,
            };
        }

        return { text: segment.text };
    });
}

/**
 * `input`-elementets typ för ett fält, se [[ADR-0089 Egna fält på items]]
 * § Riktning 1. `text` är standardtypen; de två andra känner webbläsaren.
 *
 * @param {string} type
 * @returns {string}
 */
export function fieldInputType(type) {
    if (type === 'number') {
        return 'number';
    }

    return type === 'date' ? 'date' : 'text';
}

/**
 * Decimalsträngen med språkets decimaltecken, utan att tappa värdesiffror.
 *
 * Heltalsdelen grupperas inte: fältet kan lika gärna vara ett årtal som ett
 * belopp, och användaren kan inte skriva någon avgränsare i ett
 * `<input type="number">`. Siffrorna skrivs ut som de kom, med inledande
 * nollor borttagna.
 *
 * @param {string} value
 * @param {string} locale
 * @returns {string}
 */
function formatDecimal(value, locale) {
    const text = String(value).trim();
    const match = /^([+-]?)(\d+)(?:\.(\d+))?$/.exec(text);

    // Servern har redan prövat formatet (App\Actions\Field\ItemFieldInput);
    // ett värde som inte matchar skrivs ut som det kom.
    if (match === null) {
        return text;
    }

    const [, sign, integer, fraction = ''] = match;
    const decimals = fraction.replace(/0+$/, '');
    const whole = integer.replace(/^0+(?=\d)/, '');

    if (decimals === '') {
        return `${sign}${whole}`;
    }

    const separator = decimalSeparator(locale);

    return `${sign}${whole}${separator}${decimals}`;
}

/**
 * Ett mätvärde i användarens format, med tusentalsavgränsare.
 *
 * Till skillnad från `formatDecimal()` ovan är ett serievärde alltid ett tal
 * och inte ett årtal eller ett serienummer ([[ADR-0115 Seriefält]] § 1), så
 * det grupperas: `1301` blir `1,301` för `en-US` och `1 301` för `sv-SE`.
 * Heltalsdelen grupperas med `BigInt` — `DECIMAL(20,6)` ryms inte i en
 * `Number` utan att sista siffrorna tappas — och decimalerna hängs på orörda
 * efter formatets decimaltecken.
 *
 * @param {string} value
 * @param {string} locale
 * @returns {string}
 */
function formatSeriesNumber(value, locale) {
    const text = String(value).trim();
    const match = /^([+-]?)(\d+)(?:\.(\d+))?$/.exec(text);

    // Servern har redan prövat formatet (App\Actions\Field\FieldPointRules);
    // ett värde som inte matchar skrivs ut som det kom.
    if (match === null) {
        return text;
    }

    const [, sign, integer, fraction = ''] = match;
    const decimals = fraction.replace(/0+$/, '');
    const whole = integer.replace(/^0+(?=\d)/, '');

    let grouped;

    try {
        grouped = new Intl.NumberFormat(locale).format(BigInt(whole));
    } catch {
        grouped = whole;
    }

    return decimals === ''
        ? `${sign}${grouped}`
        : `${sign}${grouped}${decimalSeparator(locale)}${decimals}`;
}

/**
 * Tidpunkten med datum och klockslag i användarens format och tidszon —
 * `9/30/2026, 5:30 PM` för `en-US`, `2026-09-30, 17:30` för `sv-SE`. Båda
 * utskrifterna lånas ur datumregeln (useRelativeDate.js), så ingen panel
 * väljer en egen form.
 *
 * @param {string} at ISO 8601 i UTC
 * @param {string} locale
 * @param {string|null} timezone
 * @returns {string|null}
 */
export function formatSeriesDateTime(at, locale, timezone = null) {
    const date = new Date(at);

    if (Number.isNaN(date.getTime())) {
        return null;
    }

    return `${formatLocaleDate(date, locale, timezone)}, ${formatLocaleTime(date, locale, timezone)}`;
}

/**
 * Tidpunkten som värdet i `<input type="datetime-local">`, alltså
 * `YYYY-MM-DDTHH:mm` i användarens tidszon. Fältet är en NAIV lokal tid, och
 * servern tolkar den i användarens tidszon (App\Actions\Field\FieldPointTime),
 * så förvalet måste räknas i samma zon — annars hamnar "nu" på fel klockslag
 * för den som har en annan tidszon i webbläsaren än i kontot.
 *
 * Det här är ingen visad form och därför inget anrop till datumregeln: det är
 * ett maskinvärde som webbläsaren läser tillbaka.
 *
 * @param {Date|string} at
 * @param {string|null} timezone
 * @returns {string}
 */
export function dateTimeInputValue(at, timezone = null) {
    const date = at instanceof Date ? at : new Date(at);

    if (Number.isNaN(date.getTime())) {
        return '';
    }

    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: timezone ?? undefined,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(date);

    const part = (type) => parts.find((candidate) => candidate.type === type)?.value ?? '';

    return `${part('year')}-${part('month')}-${part('day')}T${part('hour')}:${part('minute')}`;
}

/**
 * Har den valda tiden redan ett värde? Dialogen varnar innan den sparar, så
 * att en registrering som ersätter en tidigare mätning syns först och inte
 * efteråt ([[ADR-0115 Seriefält]] § 4).
 *
 * Bara en hel minut utan sekunder kan skrivas i fältet. En tidpunkt med
 * sekunder är därför en ANNAN tidpunkt och ersätts inte av en sparning —
 * jämförelsen kräver att värdet ligger på hela minuten.
 *
 * @param {string} at värdets tidpunkt, ISO 8601
 * @param {string} localValue fältets `YYYY-MM-DDTHH:mm`
 * @param {string|null} timezone
 * @returns {boolean}
 */
export function sameSeriesPointTime(at, localValue, timezone = null) {
    const date = new Date(at);

    if (Number.isNaN(date.getTime()) || !localValue) {
        return false;
    }

    return date.getUTCSeconds() === 0
        && date.getUTCMilliseconds() === 0
        && dateTimeInputValue(date, timezone) === localValue;
}

/**
 * Kroppen för en sparning i serien, se [[ADR-0115 Seriefält]] § 4 och § 11.
 *
 * **Ett nytt värde har alltid med tidpunkten; en ändring bara när fältet har
 * rörts.** Fältet är en `datetime-local` på hela minuter, medan ett värde som
 * skrivits utan `at` (agent eller API) bär sekunder. Skickade ändringen alltid
 * `at` hade en rättad anteckning flyttat 08:00:30 till 08:00:00 — och i den
 * dubbla timmen vid övergången till vintertid kunnat flytta värdet en timme.
 * Servern låter `at` vara (`sometimes` i UpdateFieldPointRequest), så
 * dialogen jämför med fältets värde när den öppnades och skickar det bara när
 * användaren har ändrat det.
 *
 * Värdet skickas som den sträng användaren skrev — aldrig som ett flyttal
 * ([[ADR-0115 Seriefält]] § 5).
 *
 * @param {{at: string, value: string, note: string}} form
 * @param {string} initialAt fältets värde när dialogen öppnades
 * @param {{id: string}|null} point värdet som ändras, eller null för ett nytt
 * @returns {{at?: string, value: string, note: string|null}}
 */
export function seriesSaveBody(form, initialAt, point) {
    const body = {};

    if (point === null || form.at !== initialAt) {
        body.at = form.at;
    }

    body.value = form.value;
    body.note = form.note.trim() === '' ? null : form.note.trim();

    return body;
}

/**
 * Ersätter sparningen ett värde som redan finns på tidpunkten?
 *
 * Bara när ett NYTT värde läggs till: servern ersätter då raden på samma
 * tidpunkt ([[ADR-0115 Seriefält]] § 4). En ändring som flyttas till en annan
 * rads tidpunkt ersätter ingenting — den avvisas med 422
 * `field.point_time_taken` — så dialogen ska inte varna för ersättning där.
 *
 * @param {Array<{at: string}>} points seriens värden
 * @param {string} localValue fältets `YYYY-MM-DDTHH:mm`
 * @param {string|null} timezone
 * @param {{id: string}|null} point värdet som ändras, eller null för ett nytt
 * @returns {boolean}
 */
export function replacesExistingPoint(points, localValue, timezone = null, point = null) {
    if (point !== null || !localValue) {
        return false;
    }

    return (points ?? []).some((candidate) => sameSeriesPointTime(candidate.at, localValue, timezone));
}

/**
 * Seriens värden nyast först, som panelens lista ritar dem. Servern svarar i
 * tidsordning ([[ADR-0115 Seriefält]] § 4); sorteringen är en presentationsregel
 * och görs på tidpunkten, aldrig på `id` eller `created_at`.
 *
 * @param {Array<{at: string}>} points
 * @returns {Array<{at: string}>}
 */
export function newestFirst(points) {
    return [...(points ?? [])].sort((a, b) => String(b.at).localeCompare(String(a.at)));
}
