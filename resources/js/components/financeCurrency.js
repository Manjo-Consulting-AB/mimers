/*
 * Valutaval för Finances (ADR-0131 § En valuta i taget). Ren funktion: ingen
 * Vue, ingen klocka, ingenting räknas om mellan valutor.
 *
 * `totals` är underlaget, `[{currency, count, income_count?}]`. Ordningen:
 * `current` när den finns i underlaget, annars `preferred` när den finns,
 * annars valutan med flest transaktioner (`count + (income_count ?? 0)`),
 * och vid lika antal den första i bokstavsordning. Tomt underlag ger `null`.
 */
export function chooseCurrency(totals, preferred = null, current = null) {
    const rows = totals ?? [];

    if (rows.length === 0) {
        return null;
    }

    const has = (currency) => currency !== null && currency !== undefined
        && rows.some((row) => row.currency === currency);

    if (has(current)) {
        return current;
    }

    if (has(preferred)) {
        return preferred;
    }

    const size = (row) => (row.count ?? 0) + (row.income_count ?? 0);

    return [...rows]
        .sort((a, b) => size(b) - size(a) || (a.currency < b.currency ? -1 : a.currency > b.currency ? 1 : 0))[0]
        .currency;
}
