/*
 * Jämförelse rad för rad, ADR-0127 § 6. Inget beroende.
 *
 * `diffLines(oldText, newText)` delar på `\n` (ett avslutande `\r` per rad
 * tas bort), räknar den längsta gemensamma delföljden och ger en lista
 * `{ type: 'same' | 'removed' | 'added', text }`. Är produkten av radantalen
 * större än 4 000 000 ges `null`. `collapse(parts, context = 2)` behåller
 * `context` oförändrade rader före och efter varje ändring och fäller resten
 * till `{ type: 'skipped', count }`.
 *
 * Exempel:
 *   diffLines('a\nb', 'a\nc')
 *     → [same a, removed b, added c]
 *   diffLines('a\r\nb', 'a\nb')
 *     → [same a, same b]
 *   collapse([same 1, same 2, same 3, same 4, same 5, removed 6], 2)
 *     → [skipped 3, same 4, same 5, removed 6]
 */

const MAX_CELLS = 4000000;

function split(text) {
    return (text ?? '').split('\n').map((line) => line.replace(/\r$/, ''));
}

export function diffLines(oldText, newText) {
    const a = split(oldText);
    const b = split(newText);

    if (a.length * b.length > MAX_CELLS) {
        return null;
    }

    const width = b.length + 1;
    const table = new Uint32Array((a.length + 1) * width);

    for (let i = a.length - 1; i >= 0; i--) {
        for (let j = b.length - 1; j >= 0; j--) {
            table[i * width + j] = a[i] === b[j]
                ? table[(i + 1) * width + j + 1] + 1
                : Math.max(table[(i + 1) * width + j], table[i * width + j + 1]);
        }
    }

    const parts = [];
    let i = 0;
    let j = 0;

    while (i < a.length && j < b.length) {
        if (a[i] === b[j]) {
            parts.push({ type: 'same', text: a[i] });
            i++;
            j++;
        } else if (table[(i + 1) * width + j] >= table[i * width + j + 1]) {
            parts.push({ type: 'removed', text: a[i++] });
        } else {
            parts.push({ type: 'added', text: b[j++] });
        }
    }

    while (i < a.length) {
        parts.push({ type: 'removed', text: a[i++] });
    }

    while (j < b.length) {
        parts.push({ type: 'added', text: b[j++] });
    }

    return parts;
}

export function collapse(parts, context = 2) {
    const keep = parts.map((part) => part.type !== 'same');

    const near = keep.map((changed, index) => {
        if (changed) {
            return true;
        }

        for (let d = 1; d <= context; d++) {
            if (keep[index - d] || keep[index + d]) {
                return true;
            }
        }

        return false;
    });

    const result = [];
    let skipped = 0;

    parts.forEach((part, index) => {
        if (near[index]) {
            if (skipped > 0) {
                result.push({ type: 'skipped', count: skipped });
                skipped = 0;
            }

            result.push(part);
        } else {
            skipped++;
        }
    });

    if (skipped > 0) {
        result.push({ type: 'skipped', count: skipped });
    }

    return result;
}
