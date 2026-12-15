/*
 * Läsordningen för panelerna på containerns översikt, se
 * [[ADR-0126 Översiktens fria rutnät]] § 5.
 *
 * En ren funktion: under `lg:` staplas panelerna sorterade på `y` och sedan
 * `x`. Listan den fick ändras aldrig.
 */
export function readingOrder(tiles) {
    return [...tiles].sort((a, b) => a.y - b.y || a.x - b.x);
}
