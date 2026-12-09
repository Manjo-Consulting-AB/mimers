/*
 * Fetstilen på träffen i `[[`-listan — M141 · issue 673 ·
 * [[ADR-0122 Relevans i sökningen]] § 5.
 *
 * `highlightSegments(name, term)` delar itemets namn i bitar som antingen är
 * en träff eller vanlig text, så att ItemLinkSuggestions kan rita träffen med
 * `<strong>` utan `v-html`. Orden tas ur sökordet på samma sätt som servern
 * gör i `Item::searchWords()`: delade på blanktecken, utan dubbletter
 * (skiftlägesokänsligt, första förekomsten behålls) och högst tio.
 *
 * Den FÖRSTA förekomsten av varje ord i namnet markeras, skiftlägesokänsligt
 * med `toLocaleLowerCase()`. Överlappar förekomsten en som redan markerats
 * hoppas den över, så segmenten aldrig klipper varandra. Finns ordet inte i
 * namnet — träffen ligger i beskrivningen, eller bokstäverna skiljer sig i
 * accent — ritas namnet utan fetstil.
 *
 * Exempel:
 *
 *     highlightSegments('Röd cykel', 'cyk röd')
 *     // Röd och cyk är match: true; mellanrummet och 'el' är vanlig text:
 *     // [{ text: 'Röd', match: true }, { text: ' ', match: false },
 *     //  { text: 'cyk', match: true }, { text: 'el', match: false }]
 *
 *     highlightSegments('Altan', 'bil')
 *     // [{ text: 'Altan', match: false }]
 *
 * @param {string} name
 * @param {string} term
 * @returns {Array<{text: string, match: boolean}>}
 */
export function highlightSegments(name, term) {
    const seen = new Set();
    const words = [];

    for (const word of (term ?? '').split(/\s+/)) {
        if (word === '') {
            continue;
        }

        const key = word.toLocaleLowerCase();

        if (seen.has(key)) {
            continue;
        }

        seen.add(key);
        words.push(key);

        if (words.length === 10) {
            break;
        }
    }

    const lowerName = (name ?? '').toLocaleLowerCase();
    const spans = [];

    for (const word of words) {
        const start = lowerName.indexOf(word);

        if (start === -1) {
            continue;
        }

        const end = start + word.length;

        if (spans.some((span) => start < span.end && end > span.start)) {
            continue;
        }

        spans.push({ start, end });
    }

    spans.sort((a, b) => a.start - b.start);

    const segments = [];
    let cursor = 0;

    for (const span of spans) {
        if (span.start > cursor) {
            segments.push({ text: name.slice(cursor, span.start), match: false });
        }

        segments.push({ text: name.slice(span.start, span.end), match: true });
        cursor = span.end;
    }

    if (cursor < name.length || segments.length === 0) {
        segments.push({ text: name.slice(cursor), match: false });
    }

    return segments;
}
