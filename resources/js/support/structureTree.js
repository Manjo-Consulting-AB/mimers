/*
 * Trädets beräkningar, se issue 592 · [[M120 Strukturpanelens träd]] och
 * [[ADR-0068 Itemets sida och skapandet]] § Tillägg 2026-12-02.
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
