/*
 * Rena funktioner bakom Finances-diagrammen ([[ADR-0131 Finances en valuta och
 * en period]] § Diagrammen). Ingen DOM och inget Vue, så att provet kan köra
 * dem i node. Funktionerna ritar ingenting och formaterar ingenting — de ordnar
 * serverns färdigsummerade grupper så att komponenterna kan rita dem.
 */

const PERIOD = /^(\d{4})-(\d{2})/;

const monthIndex = (period) => {
    const [, year, month] = PERIOD.exec(String(period)) ?? [];

    return Number(year) * 12 + Number(month) - 1;
};

const monthKey = (index) => `${Math.floor(index / 12)}-${String((index % 12) + 1).padStart(2, '0')}`;

/**
 * Månaderna mellan periodens gränser, i stigande ordning, även de utan rader.
 * `groups` är serverns `[{key: {period: 'YYYY-MM'}, totals}]`; `from` och `to`
 * är `YYYY-MM-DD` eller null. En öppen gräns ersätts av första respektive
 * sista månaden med rader. En månad utan rad får `totals: []`. En tom lista
 * ger en tom lista.
 */
export function fillMonths(groups, from, to) {
    const withRows = groups
        .filter((group) => PERIOD.test(String(group.key?.period)))
        .map((group) => ({ index: monthIndex(group.key.period), group }));

    if (withRows.length === 0) {
        return [];
    }

    const indexes = withRows.map((entry) => entry.index);
    const first = from && PERIOD.test(from) ? monthIndex(from) : Math.min(...indexes);
    const last = to && PERIOD.test(to) ? monthIndex(to) : Math.max(...indexes);
    const byIndex = new Map(withRows.map((entry) => [entry.index, entry.group]));

    const filled = [];

    for (let index = first; index <= last; index += 1) {
        filled.push(byIndex.get(index) ?? { key: { period: monthKey(index) }, totals: [] });
    }

    return filled;
}

const amountIn = (group, currency) => group.totals.find((row) => row.currency === currency)?.amount ?? 0;

/**
 * Kategoriträdet som en platt lista i trädordning: `[{key, name, amount,
 * level, other}]`. Syskon står störst först, *Other* (nyckeln null) sist på
 * toppnivån. En kategori vars förälder saknas i svaret — eller har beloppet 0
 * och därför tas bort — står på toppnivån. Rader med beloppet 0 tas bort.
 * `level` är 0–3: djupare nivåer ritas på den tredje.
 */
export function categoryRows(groups, currency) {
    const nodes = [];
    const byUlid = new Map();

    groups.forEach((group) => {
        const amount = amountIn(group, currency);

        if (amount === 0) {
            return;
        }

        const node = {
            key: group.key?.ulid ?? 'other',
            name: group.key?.name ?? null,
            amount,
            parent: group.key?.parent ?? null,
            other: group.key === null || group.key === undefined,
            children: [],
        };

        nodes.push(node);
        byUlid.set(node.key, node);
    });

    const roots = [];

    nodes.forEach((node) => {
        const parent = node.other ? undefined : byUlid.get(node.parent);

        if (parent === undefined || parent === node) {
            roots.push(node);
        } else {
            parent.children.push(node);
        }
    });

    const bySize = (a, b) => b.amount - a.amount;
    const rows = [];
    const seen = new Set();

    const walk = (node, level) => {
        if (seen.has(node)) {
            return;
        }

        seen.add(node);
        rows.push({
            key: node.key, name: node.name, amount: node.amount, level: Math.min(level, 3), other: node.other,
        });
        node.children.sort(bySize).forEach((child) => walk(child, level + 1));
    };

    [...roots.filter((node) => !node.other).sort(bySize), ...roots.filter((node) => node.other)]
        .forEach((node) => walk(node, 0));

    // En cykel i förälderkedjan når aldrig en rot; ta med resten på toppnivån
    // i stället för att tappa dem.
    nodes.filter((node) => !seen.has(node)).sort(bySize).forEach((node) => walk(node, 0));

    return rows;
}

/**
 * De `limit` största raderna och en rest: `{rows, rest, all}`. `rest` är
 * `{count, amount}` eller null. Är resten en enda rad ingår den i `rows` och
 * `rest` är null. `all` är alla rader, störst först. Rader med beloppet 0
 * tas bort; en negativ rad hamnar sist.
 */
export function rankedRows(groups, currency, limit = 8) {
    const all = groups
        .map((group) => ({
            key: group.key?.ulid ?? null,
            name: group.key?.name ?? '',
            amount: amountIn(group, currency),
        }))
        .filter((row) => row.amount !== 0)
        .sort((a, b) => b.amount - a.amount);

    if (all.length <= limit + 1) {
        return { rows: all, rest: null, all };
    }

    const rest = all.slice(limit);

    return {
        rows: all.slice(0, limit),
        rest: { count: rest.length, amount: rest.reduce((sum, row) => sum + row.amount, 0) },
        all,
    };
}

/**
 * Andelen i hela procent av valutans total, eller null när den inte går att
 * räkna. `0` betyder under en halv procent (visas som *<1%*).
 */
export function sharePercent(amount, total) {
    if (!(total > 0) || amount < 0) {
        return null;
    }

    return Math.round((amount / total) * 100);
}
