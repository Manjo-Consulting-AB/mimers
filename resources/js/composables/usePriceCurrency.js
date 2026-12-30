import { computed, ref } from 'vue';

/*
 * Valutan på startsidan, prissidan och plansidan, se [[ADR-0141 Priser i kronor och
 * dollar]] § Utformat av Claude 4–5.
 *
 * **Tidszonen avgör gissningen**, aldrig språket eller `Accept-Language`.
 * Zonerna per valuta kommer ur `App\Support\Plan\PriceCurrency::zones()`, så
 * att landet bara står på ett ställe. En zon utan träff, eller en zon som inte
 * går att läsa, ger euro.
 *
 * **Valet bor i minnet.** `chosen` delas av sidorna under samma besök och
 * försvinner vid en omladdning. Inget skrivs i en kaka eller i webbläsarens
 * lagring. Till servern går valet bara på plansidan med en rabattkod, som
 * `?currency=` ({@link currencyReloadUrl}).
 */
export const DEFAULT_CURRENCY = 'EUR';

const chosen = ref(null);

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

export function usePriceCurrency(zones) {
    const detected = currencyForTimeZone(browserTimeZone(), zones);

    return {
        currency: computed(() => chosen.value ?? detected),
        currencies: [DEFAULT_CURRENCY, ...Object.keys(zones)],
        setCurrency: (currency) => {
            chosen.value = currency;
        },
    };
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
