/*
 * Utdraget under en sökträff, [[ADR-0127 Anteckningens verktyg]] § 7.
 *
 * Sökningen går över namnet, beskrivningen, anteckningen och de egna fälten.
 * En träff där inget sökord står i namnet visar därför ett utdrag ur
 * beskrivningen eller anteckningen, med sökorden markerade. Filen har inga
 * beroenden och ritar ingenting: `Search.vue` gör segmenten till text och
 * `<mark>`, aldrig till HTML.
 *
 * Exempel (q → result → svar):
 *
 *   1. 'impeller'
 *      { name: 'Pump', description: 'Byt **impellern** varje år', notes: null }
 *      → { field: 'description', segments: [
 *          { text: 'Byt ', match: false },
 *          { text: 'impeller', match: true },
 *          { text: 'n varje år', match: false } ] }
 *
 *   2. 'olje filter'
 *      { name: 'Motor', description: 'Servas på hösten',
 *        notes: '- [ ] Byt [oljefilter](/containers/a/items/b)' }
 *      → { field: 'notes', segments: [
 *          { text: 'Byt ', match: false },
 *          { text: 'olje', match: true },
 *          { text: 'filter', match: true } ] }
 *      (beskrivningen har inget sökord, så anteckningen används; länken blir
 *       länktexten och Markdowntecknen är borta)
 *
 *   3. 'pump'
 *      { name: 'Pumpen', description: 'Hittas via ett eget fält', notes: null }
 *      → null   (ett sökord står i namnet; träffen ser ut som förut)
 */

const MAX_WORDS = 10;
const BEFORE = 60;
const AFTER = 140;

/*
 * Speglar `Item::searchWords()` på servern: trimmat, delat på blanktecken,
 * dubbletter borttagna utan hänsyn till skiftläge (den första förekomsten
 * behålls) och högst de tio första orden.
 */
export function searchWords(q) {
    const words = String(q ?? '').trim().split(/\s+/u).filter((word) => word !== '');
    const seen = new Set();
    const unique = [];

    for (const word of words) {
        const key = word.toLowerCase();

        if (seen.has(key)) {
            continue;
        }

        seen.add(key);
        unique.push(word);
    }

    return unique.slice(0, MAX_WORDS);
}

/* Markdown ut, ett mellanslag mellan allt som var blanktecken. */
function clean(text) {
    return text
        .replace(/\[([^\]]*)\]\([^)]*\)/gu, '$1')
        .split(/\r?\n/u)
        .map((line) => line
            .replace(/^\s*(?:#+\s*|>\s*)+/u, '')
            .replace(/^\s*(?:[-*+]\s+\[[ xX]\]\s+|[-*+]\s+|\d+[.)]\s+)/u, ''))
        .join(' ')
        .replace(/\*\*|__|~~/gu, '')
        .replace(/\s+/gu, ' ')
        .trim();
}

function escapeRegExp(word) {
    return word.replace(/[.*+?^${}()|[\]\\]/gu, '\\$&');
}

function build(text, pattern) {
    const first = pattern.exec(text);

    if (first === null) {
        return null;
    }

    const hitEnd = first.index + first[0].length;
    let start = Math.max(0, first.index - BEFORE);
    let end = Math.min(text.length, hitEnd + AFTER);

    // Klipp vid närmaste ordgräns, men aldrig in i själva träffen.
    if (start > 0 && text[start - 1] !== ' ') {
        const space = text.indexOf(' ', start);

        start = space === -1 || space >= first.index ? start : space + 1;
    }

    if (end < text.length && text[end] !== ' ') {
        const space = text.lastIndexOf(' ', end);

        end = space < hitEnd ? end : space;
    }

    const snippet = text.slice(start, end);
    const segments = [];
    let last = 0;

    pattern.lastIndex = 0;

    for (const hit of snippet.matchAll(pattern)) {
        if (hit.index > last) {
            segments.push({ text: snippet.slice(last, hit.index), match: false });
        }

        segments.push({ text: hit[0], match: true });
        last = hit.index + hit[0].length;
    }

    if (last < snippet.length) {
        segments.push({ text: snippet.slice(last), match: false });
    }

    if (start > 0) {
        segments.unshift({ text: '…', match: false });
    }

    if (end < text.length) {
        segments.push({ text: '…', match: false });
    }

    return segments;
}

export function excerpt(result, q) {
    const words = searchWords(q);

    if (words.length === 0) {
        return null;
    }

    const name = (result.name ?? '').toLowerCase();

    if (words.some((word) => name.includes(word.toLowerCase()))) {
        return null;
    }

    // Längsta ordet först, så att "olja" inte skär sönder "oljefilter".
    const pattern = new RegExp(
        [...words].sort((a, b) => b.length - a.length).map(escapeRegExp).join('|'),
        'giu',
    );

    for (const field of ['description', 'notes']) {
        const raw = result[field];

        if (typeof raw !== 'string' || raw === '') {
            continue;
        }

        pattern.lastIndex = 0;

        const segments = build(clean(raw), pattern);

        if (segments !== null) {
            return { field, segments };
        }
    }

    return null;
}
