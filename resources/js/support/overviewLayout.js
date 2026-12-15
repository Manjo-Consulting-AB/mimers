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

/*
 * Tangentbordet på översiktens rutnät, se [[ADR-0126 Översiktens fria rutnät]]
 * § 3, 8–9. Listan har paketets form, `{ i, x, y, w, h, minW, minH, maxW, maxH }`.
 * Alla tre funktioner är rena: de ger en ny lista och rör aldrig listan eller
 * posterna de fick. Ett steg som inte går att ta ger en kopia av listan.
 */
const COLUMNS = 12;

const copyTiles = (tiles) => tiles.map((tile) => ({ ...tile }));

/* Samma villkor som på servern (issue 734). */
const overlaps = (a, b) => a.x < b.x + b.w && b.x < a.x + a.w && a.y < b.y + b.h && b.y < a.y + a.h;

const sharesColumn = (a, b) => a.x < b.x + b.w && b.x < a.x + a.w;

/*
 * Panelen `key` står still. Det som överlappar den trycks ned under den, och
 * det som trycks ned trycker i sin tur det under sig. Sedan kompakteras allt
 * uppåt, rad för rad, i ordningen `y` och sedan `x`.
 */
export function settle(tiles, key) {
    const list = copyTiles(tiles);
    const queue = list.filter((tile) => tile.i === key);

    while (queue.length > 0) {
        const pusher = queue.shift();

        list.forEach((other) => {
            if (other.i !== key && other.i !== pusher.i && overlaps(pusher, other)) {
                other.y = pusher.y + pusher.h;
                queue.push(other);
            }
        });
    }

    const placed = [];

    [...list].sort((a, b) => a.y - b.y || a.x - b.x).forEach((tile) => {
        while (tile.y > 0 && !placed.some((other) => overlaps({ ...tile, y: tile.y - 1 }, other))) {
            tile.y -= 1;
        }

        placed.push(tile);
    });

    return list;
}

export function moveTile(tiles, key, direction) {
    const list = copyTiles(tiles);
    const tile = list.find((candidate) => candidate.i === key);

    if (!tile) {
        return list;
    }

    if (direction === 'left' || direction === 'right') {
        const x = tile.x + (direction === 'left' ? -1 : 1);

        if (x < 0 || x > COLUMNS - tile.w) {
            return list;
        }

        tile.x = x;
    } else {
        const up = direction === 'up';
        const others = list.filter((other) => other.i !== key && sharesColumn(tile, other)
            && (up ? other.y < tile.y : other.y > tile.y));

        if (others.length === 0) {
            return list;
        }

        const target = others.reduce((best, other) => {
            const better = up
                ? other.y > best.y || (other.y === best.y && other.x < best.x)
                : other.y < best.y || (other.y === best.y && other.x < best.x);

            return better ? other : best;
        });

        tile.y = up ? target.y : target.y + target.h;
    }

    return settle(list, key);
}

export function resizeTile(tiles, key, direction) {
    const list = copyTiles(tiles);
    const tile = list.find((candidate) => candidate.i === key);

    if (!tile) {
        return list;
    }

    const before = `${tile.w}x${tile.h}`;

    if (direction === 'left') {
        tile.w = Math.max(tile.minW, tile.w - 1);
    } else if (direction === 'right') {
        tile.w = Math.min(tile.maxW, tile.w + 1, COLUMNS - tile.x);
    } else if (direction === 'up') {
        tile.h = Math.max(tile.minH, tile.h - 1);
    } else if (direction === 'down') {
        tile.h = Math.min(tile.maxH, tile.h + 1);
    }

    return before === `${tile.w}x${tile.h}` ? list : settle(list, key);
}
