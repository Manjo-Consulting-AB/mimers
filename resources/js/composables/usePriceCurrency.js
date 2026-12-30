import { ref } from 'vue';

/*
 * Valutan på startsidan, prissidan och plansidan, se [[ADR-0141 Priser i kronor och
 * dollar]] § Utformat av Claude 4 och § Tillägg 2026-12-30 (2).
 *
 * **Plansidan frågar Paddle** ({@link checkoutCurrency}) och använder
 * tidszonen bara som reserv (§ Tillägg 2026-12-30).
 *
 * **Tidszonen avgör gissningen**, aldrig språket eller `Accept-Language`.
 * Zonerna per valuta kommer ur `App\Support\Plan\PriceCurrency::zones()`, så
 * att landet bara står på ett ställe. En zon utan träff, eller en zon som inte
 * går att läsa, ger euro.
 *
 * **Valutan går inte att välja.** Startsidan och prissidan visar den som
 * tidszonen pekar ut. Inget skrivs i en kaka eller i webbläsarens lagring och
 * går inte till servern. Plansidans valuta går dit med en rabattkod, som
 * `?currency=` ({@link currencyReloadUrl}).
 */
export const DEFAULT_CURRENCY = 'EUR';

export const PREVIEW_TIMEOUT_MS = 2000;

export function browserTimeZone() {
    try {
        return Intl.DateTimeFormat().resolvedOptions().timeZone ?? null;
    } catch {
        return null;
    }
}

export function currencyForTimeZone(timeZone, zones) {
    const match = Object.entries(zones).find(([, list]) => list.includes(timeZone));

    return match ? match[0] : DEFAULT_CURRENCY;
}

/*
 * Valutan plansidan visar. `preview` frågar Paddle och svarar med
 * `{data: {currencyCode}}`. En valuta utanför `currencies` räknas som euro.
 * Vid fel, ett svar utan valuta eller inget svar inom `timeout` gäller
 * `fallback`. Löftet uppfylls en gång, så ett senare svar ändrar inget.
 */
export function checkoutCurrency(preview, { currencies, fallback, timeout = PREVIEW_TIMEOUT_MS }) {
    return new Promise((resolve) => {
        const timer = setTimeout(() => resolve(fallback), timeout);
        const settle = (currency) => {
            clearTimeout(timer);
            resolve(currency);
        };

        Promise.resolve()
            .then(preview)
            .then((response) => {
                const code = response?.data?.currencyCode;

                if (typeof code !== 'string' || code === '') {
                    settle(fallback);

                    return;
                }

                settle(currencies.includes(code) ? code : DEFAULT_CURRENCY);
            })
            .catch(() => settle(fallback));
    });
}

export function usePriceCurrency(zones) {
    return { currency: ref(currencyForTimeZone(browserTimeZone(), zones)) };
}

/*
 * Adressen plansidan laddas om med när rabatten ska hämtas i en annan valuta,
 * eller null när ingen omladdning behövs: utan rabattkod, eller när `asked`
 * redan är den valda valutan. Övriga parametrar i adressen står kvar.
 */
export function currencyReloadUrl(href, { discount, asked, selected }) {
    if (!discount || selected === asked) {
        return null;
    }

    const url = new URL(href);
    url.searchParams.set('currency', selected);

    return `${url.pathname}${url.search}`;
}
