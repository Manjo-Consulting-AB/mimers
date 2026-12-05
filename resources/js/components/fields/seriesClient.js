/*
 * Hämtar en series värden genom webbens JSON-rutt, se [[ADR-0115 Seriefält]]
 * § 11 och issue 620.
 *
 * **Alla sidor, inte bara den första.** Servern svarar högst 1 000 värden per
 * sida i stigande tidsordning (`ListFieldPoints`), och en serie får bära upp
 * till 10 000. Utan markören hade panelen visat de ÄLDSTA 1 000 och kallat
 * dem nyast först — den senaste mätningen hade saknats trots att servern vet
 * vilken den är. Här följs `meta.next_cursor` till sista sidan, och anroparen
 * får hela serien.
 *
 * Fel kastas vidare: en trasig hämtning ska bli en rad i panelen, aldrig en
 * tom lista som ser ut som en tom serie.
 *
 * @param {string} url adressen till `…/fields/{field}/points`
 * @returns {Promise<Array<{id: string, at: string, value: string, note: string|null}>>}
 */
export async function fetchSeriesPoints(url) {
    const points = [];
    let cursor = null;

    do {
        const query = cursor === null ? '' : `?cursor=${encodeURIComponent(cursor)}`;
        const response = await fetch(`${url}${query}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });

        if (! response.ok) {
            throw new Error(`series ${response.status}`);
        }

        const body = await response.json();

        points.push(...(body.data ?? []));
        cursor = body.meta?.next_cursor ?? null;
    } while (cursor !== null);

    return points;
}
