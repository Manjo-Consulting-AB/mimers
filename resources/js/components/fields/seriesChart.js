/*
 * Gallring av en lång serie för diagrammet, se [[ADR-0115 Seriefält]] § 11.
 * Rena funktioner utan Vue, så att de kan köras i node i provet.
 */

/* Högst så många värden får ha en egen punkt i diagrammet. */
export const MAX_MARKERS = 60;

/* En serie med högst så många punkter ritas oförändrad. */
export const MAX_LINE_POINTS = 400;

/* Antalet lika långa tidsintervall en längre serie delas i. */
export const INTERVALS = 200;

export function showsMarkers(count) {
    return count <= MAX_MARKERS;
}

/*
 * Punkter i stigande tidsordning, `{time, value, ...}`. Ur varje intervall
 * behålls lägsta och högsta värdet (vid lika värden den tidigaste), och
 * seriens första och sista punkt. Inga medelvärden: varje punkt är ett
 * riktigt värde.
 */
export function thinSeries(points) {
    if (points.length <= MAX_LINE_POINTS) {
        return points;
    }

    const first = points[0].time;
    const last = points[points.length - 1].time;
    const span = last - first;

    const keep = new Set([0, points.length - 1]);
    const lows = new Map();
    const highs = new Map();

    points.forEach((point, index) => {
        const bucket = span === 0
            ? 0
            : Math.min(INTERVALS - 1, Math.floor(((point.time - first) / span) * INTERVALS));

        if (!lows.has(bucket) || point.value < points[lows.get(bucket)].value) {
            lows.set(bucket, index);
        }

        if (!highs.has(bucket) || point.value > points[highs.get(bucket)].value) {
            highs.set(bucket, index);
        }
    });

    lows.forEach((index) => keep.add(index));
    highs.forEach((index) => keep.add(index));

    return [...keep].sort((a, b) => a - b).map((index) => points[index]);
}

/*
 * Punkten vars `time` ligger närmast `time`; vid lika avstånd den tidigare.
 * En tom lista ger null. Används för avläsningen när man pekar på diagrammet.
 */
export function nearestByTime(points, time) {
    let best = null;

    for (const point of points) {
        if (best === null || Math.abs(point.time - time) < Math.abs(best.time - time)) {
            best = point;
        }
    }

    return best;
}
