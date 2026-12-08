/*
 * Länkar i ett textvärde — [[ADR-0120 Länkar mellan items i fler fält]] § 2–5.
 *
 * Fälten är vanlig text, inte Markdown, och ritas därför utan `v-html`:
 * modulen delar texten i segment som `LinkedText.vue` ritar, och
 * `linkSegments()` i fields/fieldPresentation.js bygger på samma delning så
 * att egna textfält beter sig som förut.
 *
 * **Fyra slags segment.**
 *
 * - `{ kind: 'text', text }` — vanlig text.
 * - `{ kind: 'address', text, href }` — en adress som börjar med `http://`,
 *   `https://` eller `www.`, med samma regel som `linkSegments()` alltid har
 *   haft. Den öppnas i en ny flik.
 * - `{ kind: 'item', text, href }` — en länk till ett item vars ULID finns i
 *   kartan servern skickade (`item_links`). Den öppnas i samma flik.
 * - `{ kind: 'missing', text }` — en länk till ett item vars ULID saknas i
 *   kartan. Länktexten ritas som struken text (`<del>`), utan ett ord om
 *   målet ([[ADR-0117 Länkar mellan items i anteckningen]] § 3). Kom segmentet
 *   från en klistrad adress i stället för en `[text](item:<ULID>)`-länk bär
 *   det dessutom `pasted: true`, så att `linkSegments()` kan hålla en klistrad
 *   adress klickbar utan att en itemlänk vars LÄNKTEXT råkar börja med `www.`
 *   blir en extern länk.
 *
 * **Itemlänkens form är anteckningens.** `[text](item:<ULID>)` är kortformen,
 * och `/containers/{container}/items/{item}` — relativ eller på appens egen
 * värd — räknas likadant. Containern ignoreras; bara itemets ULID avgör, så
 * att en länk skriven före en flytt pekar rätt (ADR-0117 § 1). Ingen annan
 * Markdown tolkas: `**fet**` står kvar som tecken (ADR-0120 § 2).
 *
 * Den egna värden jämförs mot webbläsarens `location.origin`, eller mot det
 * `appOrigin` en anropare skickar. Utan den går en absolut adress inte att
 * skilja från en främmande värd, och då ritas den som en vanlig adress.
 */

/** `[text](item:<ULID>)`, med escapade tecken i länktexten tillåtna. */
const ITEM_LINK = /\[((?:\\.|[^\[\]\\])*)\]\(item:([0-9A-Za-z]{26})\)/g;

/**
 * En adress, eller en relativ itemadress.
 *
 * Adressen som börjar med `http://`, `https://` eller `www.` slutar vid
 * blanktecken. Den relativa itemadressen är ett HELT ord — avgränsat på samma
 * sätt som serverns ord i `ResolveItemLinks::ulids()`, alltså blanktecken och
 * `()[]<>"'` — så att `example.com/containers/…` och en sökväg inramad av
 * stjärnor inte blir en itemlänk bara för att bokstäverna stämmer. Om ordet
 * inte är itemets sökväg prövas det mot `ITEM_PATH` och ritas som text.
 */
const ADDRESS = /(?<![\w])(?:https?:\/\/|www\.)\S+|(?:^|(?<=[\s()\[\]<>"']))\/containers\/[^\s()\[\]<>"']+/gi;

/** Sökvägen till ett item, med itemets ULID fångad. */
const ITEM_PATH = /^\/containers\/[0-9A-Za-z]{26}\/items\/([0-9A-Za-z]{26})$/;

/**
 * Delar texten i segment enligt reglerna ovan.
 *
 * `links` är kartan från servern, ULID → relativ adress. `appOrigin` är
 * appens egen värd (`https://mimers.test`); utan den används webbläsarens.
 *
 * @param {string|null} text
 * @param {Record<string, string>|null} [links]
 * @param {string|null} [appOrigin]
 * @returns {Array<{kind: string, text: string, href?: string, pasted?: boolean}>}
 */
export function splitLinkedText(text, links = {}, appOrigin = undefined) {
    const value = String(text ?? '');
    const map = links ?? {};
    const origin = appOrigin === undefined ? currentOrigin() : appOrigin;
    const segments = [];
    const pattern = new RegExp(ITEM_LINK.source, 'g');
    let last = 0;
    let match;

    while ((match = pattern.exec(value)) !== null) {
        pushAddresses(segments, value.slice(last, match.index), map, origin);

        const ulid = match[2].toUpperCase();
        const href = linkAddress(map, ulid);
        const linkText = unescapeLinkText(match[1]);

        segments.push(href === null
            ? { kind: 'missing', text: linkText }
            : { kind: 'item', text: linkText, href });

        last = match.index + match[0].length;
    }

    pushAddresses(segments, value.slice(last), map, origin);

    return segments;
}

/**
 * Gör om `[text](item:<ULID>)` till `text`, och ändrar inget annat.
 *
 * Där fältet visas utan segment — itemlistan, sökträffar, PDF-pärmen, e-post —
 * är länktexten det skribenten själv skrev (ADR-0120 § 5).
 *
 * @param {string|null|undefined} text
 * @returns {string|null|undefined}
 */
export function plainItemLinkText(text) {
    if (text === null || text === undefined) {
        return text;
    }

    return String(text).replace(ITEM_LINK, (match, linkText) => unescapeLinkText(linkText));
}

/**
 * Länktexten som användaren ska läsa: `\[` och `\]` blir `[` och `]`.
 *
 * `escapeLinkText()` i useItemLinkInput.js skriver omvända snedstreck framför
 * hakparenteser så att länkens egen form inte bryts; de hör till formen och
 * ska aldrig visas. Bara de två tecknen avkodas, och bara inuti länktexten.
 *
 * @param {string} text
 * @returns {string}
 */
function unescapeLinkText(text) {
    return String(text).replace(/\\([\[\]])/g, '$1');
}

/**
 * Kartans adress för en ULID, eller null när den saknas.
 *
 * @param {Record<string, string>} links
 * @param {string} ulid
 * @returns {string|null}
 */
function linkAddress(links, ulid) {
    const href = links[ulid];

    return typeof href === 'string' && href !== '' ? href : null;
}

/**
 * Delar en bit vanlig text i text och adresser, och lägger till dem.
 *
 * @param {Array<object>} segments
 * @param {string} chunk
 * @param {Record<string, string>} links
 * @param {string|null} origin
 */
function pushAddresses(segments, chunk, links, origin) {
    const pattern = new RegExp(ADDRESS.source, 'gi');
    let last = 0;
    let match;

    while ((match = pattern.exec(chunk)) !== null) {
        let address = match[0];

        if (address.startsWith('/')) {
            // En relativ itemadress är ett helt ord. Skiljetecken i slutet
            // hör inte till ordet — samma `rtrim` som servern gör — och ett
            // ord som inte är itemets sökväg ritas som text, aldrig som ett
            // struket item.
            address = address.replace(/[.,;:!?]+$/, '');

            if (itemUlidFromAddress(address, origin) === null) {
                // Sök vidare inuti ordet: `/containers/x,www.a.se` bär en
                // adress som ska länkas.
                pattern.lastIndex = match.index + 1;

                continue;
            }
        } else {
            // Skiljetecken i slutet hör inte till adressen. En `)` stannar
            // bara kvar om adressen har en `(` före den — samma regel som
            // förut.
            // Parenteserna räknas en gång och indexet stegas bakifrån, så att
            // en lång svans av skiljetecken inte blir kvadratisk.
            let open = address.split('(').length - 1;
            let close = address.split(')').length - 1;
            let end = address.length;

            while (end > 0 && '.,;:!?)'.includes(address[end - 1])) {
                if (address[end - 1] === ')') {
                    if (open >= close) {
                        break;
                    }

                    close--;
                }

                end--;
            }

            address = address.slice(0, end);

            if (/^(?:https?:\/\/|www\.)$/i.test(address)) {
                continue;
            }
        }

        pushText(segments, chunk.slice(last, match.index));

        const ulid = itemUlidFromAddress(address, origin);

        if (ulid === null) {
            segments.push({
                kind: 'address',
                text: address,
                href: /^www\./i.test(address) ? `https://${address}` : address,
            });
        } else {
            const href = linkAddress(links, ulid);

            segments.push(href === null
                ? { kind: 'missing', text: address, pasted: true }
                : { kind: 'item', text: address, href });
        }

        last = match.index + address.length;
        pattern.lastIndex = last;
    }

    pushText(segments, chunk.slice(last));
}

/**
 * Lägger till vanlig text, och slår ihop den med föregående textsegment så
 * att en text utan länkar blir ett enda segment.
 *
 * @param {Array<object>} segments
 * @param {string} part
 */
function pushText(segments, part) {
    if (part === '') {
        return;
    }

    const previous = segments[segments.length - 1];

    if (previous !== undefined && previous.kind === 'text') {
        previous.text += part;
    } else {
        segments.push({ kind: 'text', text: part });
    }
}

/**
 * Itemets ULID om adressen pekar på ett item, annars null.
 *
 * @param {string} address
 * @param {string|null} origin
 * @returns {string|null}
 */
function itemUlidFromAddress(address, origin) {
    const path = ownPath(address, origin);

    if (path === null) {
        return null;
    }

    const match = ITEM_PATH.exec(path);

    return match === null ? null : match[1].toUpperCase();
}

/**
 * Sökvägen om adressen är relativ eller ligger på appens egen värd, annars
 * null — samma regel som `ownPath()` i App\Actions\Item\ResolveItemLinks.
 *
 * @param {string} address
 * @param {string|null} origin
 * @returns {string|null}
 */
function ownPath(address, origin) {
    if (/^(?:https?:)?\/\//i.test(address)) {
        let parsed;

        try {
            parsed = new URL(address.startsWith('//') ? `https:${address}` : address);
        } catch {
            return null;
        }

        const own = origin ?? currentOrigin();

        if (typeof own !== 'string' || own === '') {
            return null;
        }

        let base;

        try {
            base = new URL(own);
        } catch {
            return null;
        }

        // Samma jämförelse som servern gör: bara värdnamnet, inte porten.
        // `host` tar med porten, så `https://mimers.test:8443/...` hade inte
        // känts igen som appens egen värd trots att servern gör det.
        return parsed.hostname.toLowerCase() === base.hostname.toLowerCase() ? parsed.pathname : null;
    }

    if (address.startsWith('/')) {
        return address.split(/[?#]/)[0] ?? address;
    }

    return null;
}

/**
 * Webbläsarens egen värd, eller null utanför en webbläsare.
 *
 * @returns {string|null}
 */
function currentOrigin() {
    if (typeof globalThis !== 'undefined' && typeof globalThis.location?.origin === 'string') {
        return globalThis.location.origin;
    }

    return null;
}
