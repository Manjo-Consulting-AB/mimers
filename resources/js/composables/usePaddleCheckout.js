/*
 * Kassan hos Paddle ([[ADR-0139 Betalningen genom Paddle]] § Köpet).
 *
 * **Paddle.js laddas först när någon klickar på köp**, aldrig med sidan: en
 * besökare som inte köper ska inte tala med Paddle alls. Servern har redan
 * skapat transaktionen; webbläsaren öppnar bara kassan för den, så pris,
 * belopp och kund går inte att byta härifrån.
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

export function usePaddleCheckout() {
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
        const Paddle = await loadScript();

        onCompleted = completed;

        if (!initialized) {
            if (upgrade.environment === 'sandbox') {
                Paddle.Environment.set('sandbox');
            }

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

        Paddle.Checkout.open({
            transactionId,
            settings: {
                displayMode: 'overlay',
                locale: upgrade.locale,
                allowLogout: false,
            },
        });
    }

    return { createTransaction, open };
}
