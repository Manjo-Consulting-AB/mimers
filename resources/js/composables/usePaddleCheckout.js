/*
 * Kassan hos Paddle ([[ADR-0139 Betalningen genom Paddle]] § Köpet).
 *
 * **Paddle.js laddas bara när avsnittet *Upgrade* visas**, alltså när kontot
 * kan köpa: då frågas Paddle om valutan
 * ([[ADR-0141 Priser i kronor och dollar]] § Tillägg 2026-12-30). Övriga sidor
 * talar aldrig med Paddle. Laddningen och `Paddle.Initialize` delas av frågan
 * och kassan och körs en gång. Vid köpet har servern redan skapat
 * transaktionen; webbläsaren öppnar bara kassan för den, så pris, belopp och
 * kund går inte att byta härifrån.
 *
 * **En främmande `_ptxn` tas bort ur adressen före `Paddle.Initialize`**
 * ({@link urlWithoutForeignTransaction}). Paddle.js öppnar annars själv kassan
 * för den transaktion adressen pekar ut.
 */
const PADDLE_URL = 'https://cdn.paddle.com/paddle/v2/paddle.js';

let loading = null;
let initialized = false;
let onCompleted = () => {};

function loadScript() {
    if (window.Paddle) {
        return Promise.resolve(window.Paddle);
    }

    if (loading === null) {
        loading = new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = PADDLE_URL;
            script.async = true;
            script.onload = () => resolve(window.Paddle);
            script.onerror = () => {
                loading = null;
                reject(new Error('paddle_script'));
            };
            document.head.appendChild(script);
        });
    }

    return loading;
}

function xsrfToken() {
    const cookie = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='));

    return cookie === undefined ? '' : decodeURIComponent(cookie.slice('XSRF-TOKEN='.length));
}

/*
 * Adressen utan `_ptxn`, när någon förekomst är en annan transaktion än den
 * servern godkänt; annars null. Alla tas då bort, för PHP läser den sista och
 * `URLSearchParams.get` den första. En godkänd står kvar, så att omladdningen
 * med `?currency=` behåller betalningslänkens kontoval.
 */
export function urlWithoutForeignTransaction(href, approved) {
    const url = new URL(href);

    if (url.searchParams.getAll('_ptxn').every((value) => value === approved)) {
        return null;
    }

    url.searchParams.delete('_ptxn');

    return `${url.pathname}${url.search}${url.hash}`;
}

function removeForeignTransaction(approved) {
    const url = urlWithoutForeignTransaction(window.location.href, approved);

    if (url !== null) {
        window.history.replaceState(window.history.state, '', url);
    }
}

async function loadPaddle(upgrade, approved) {
    const Paddle = await loadScript();

    if (!initialized) {
        if (upgrade.environment === 'sandbox') {
            Paddle.Environment.set('sandbox');
        }

        removeForeignTransaction(approved);
        Paddle.Initialize({
            token: upgrade.clientToken,
            eventCallback: (event) => {
                if (event?.name === 'checkout.completed') {
                    onCompleted();
                }
            },
        });
        initialized = true;
    }

    return Paddle;
}

/* `approvedTransaction` svarar med transaktionen servern pekat ut, eller null. */
export function usePaddleCheckout(approvedTransaction) {
    /*
     * Frågar Paddle vad ett pris kostar här, för valutans skull. Varken
     * adress, IP-adress eller valuta skickas med: Paddle utgår från den
     * IP-adress anropet kommer från.
     */
    async function previewPrice(upgrade) {
        const Paddle = await loadPaddle(upgrade, approvedTransaction());

        return Paddle.PricePreview({ items: [{ priceId: upgrade.previewPriceId, quantity: 1 }] });
    }

    /*
     * Ber servern skapa köpet. Svaret är `{transactionId, discountUnknown}`;
     * ett fel kastas som `Error` med servrens felkod i `message`.
     */
    async function createTransaction(accountUlid, plan, discount) {
        const response = await fetch('/settings/plan/checkout', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            body: JSON.stringify({ account: accountUlid, plan, discount: discount ?? null }),
        });

        const body = await response.json().catch(() => null);

        /* Taket svarar webben med en omdirigering, inte JSON: ett svar utan id är ett fel. */
        if (!response.ok || typeof body?.transactionId !== 'string') {
            throw new Error(body?.error?.code ?? 'billing.unavailable');
        }

        return body;
    }

    /*
     * Öppnar kassan som en ruta över sidan. `completed` anropas när Paddle
     * säger att betalningen gått igenom.
     */
    async function open(upgrade, transactionId, completed) {
        const Paddle = await loadPaddle(upgrade, approvedTransaction());

        onCompleted = completed;

        Paddle.Checkout.open({
            transactionId,
            settings: {
                displayMode: 'overlay',
                locale: upgrade.locale,
                allowLogout: false,
            },
        });
    }

    return { createTransaction, open, previewPrice };
}
