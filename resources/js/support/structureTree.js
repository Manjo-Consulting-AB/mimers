/*
 * Trädets beräkningar, se issue 592 och 593 · [[M120 Strukturpanelens träd]]
 * och [[ADR-0068 Itemets sida och skapandet]] § Tillägg 2026-12-02.
 *
 * **Rena funktioner, ingen Vue och ingen webbläsare.** Panelen och trädet
 * vandrar inte i grafen själva; det som räknas över hela trädet bor här, så
 * att det går att pröva i node utan en webbläsare — samma val som
 * `mapLayout.js` gjorde för kartan.
 *
 * **`countItems` räknar OLIKA ULID:n och inte noder.** Ett item med två
 * föräldrar står på två ställen i trädet — noderna är förekomster, se
 * ItemStructureTree.vue — men det är ett item, och förvalet för växeln
 * *Expand all* räknar det användaren ser: antalet olika saker i containern.
 */
export function countItems(nodes) {
    const seen = new Set();

    function walk(list) {
        for (const node of list) {
            seen.add(node.ulid);
            walk(node.children ?? []);
        }
    }

    walk(nodes);

    return seen.size;
}

/*
 * Jämförelseformen: skiftläge och diakritiska tecken bort. `toLocaleLowerCase`
 * och `normalize('NFD')` följer ADR-tilläggets ord, och den kombinerande
 * teckenmarkören tas bort sist — det är den som gör `å` och `a` lika.
 */
function fold(value) {
    return String(value ?? '')
        .toLocaleLowerCase()
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '');
}

/*
 * Fällningen av ETT tecken, med den ursprungliga strängens index kvar.
 *
 * `ö` blir `o` — en kodpunkt ut, en in — men `İ` kan bli två, och då hör båda
 * de vikta enheterna till samma originaltecken. `starts` och `ends` mappar
 * därför varje vikt enhet tillbaka till originalsträngen, så att `matchRange`
 * kan lämna index som `slice()` förstår.
 */
function foldWithMap(value) {
    let text = '';
    const starts = [];
    const ends = [];
    let offset = 0;

    for (const char of Array.from(value)) {
        const folded = fold(char);

        for (let i = 0; i < folded.length; i++) {
            starts.push(offset);
            ends.push(offset + char.length);
        }

        text += folded;
        offset += char.length;
    }

    return { text, starts, ends };
}

/*
 * Trädet som bara har träffarna kvar — och förfäderna som bär dem.
 *
 * En nod tas med när den träffar, eller när något av dess barn gjorde det. Ett
 * träffat barn tar alltså inte med sig sina egna barn: en gren som matchar
 * visar träffarna under sig, inte hela sin skog. Ett tomt `query` (efter
 * trimning) lämnar `nodes` oförändrat, och indata muteras aldrig — den nya
 * noden är en kopia med ett nytt `children`.
 */
export function filterTree(nodes, query) {
    const needle = fold(String(query ?? '').trim());

    if (needle === '') {
        return nodes;
    }

    function keep(list) {
        const kept = [];

        for (const node of list) {
            const children = keep(node.children ?? []);
            const matches = fold(node.name).includes(needle);

            if (matches || children.length > 0) {
                kept.push({ ...node, children });
            }
        }

        return kept;
    }

    return keep(nodes);
}

/*
 * Den första träffen i det VISADE namnet, som `[start, slut)` på
 * originalsträngen — eller `null`.
 *
 * Indexen räknas på originalet och inte på jämförelseformen: `Båt` med `bat`
 * ger `[0, 3]`, så att `å` markeras och inte en förskjuten bit av namnet.
 */
export function matchRange(name, query) {
    const needle = fold(String(query ?? '').trim());

    if (needle === '') {
        return null;
    }

    const { text, starts, ends } = foldWithMap(String(name ?? ''));
    const at = text.indexOf(needle);

    if (at === -1) {
        return null;
    }

    return [starts[at], ends[at + needle.length - 1]];
}
