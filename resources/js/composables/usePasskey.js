import { ref } from 'vue';
import { startAuthentication, browserSupportsWebAuthn } from '@simplewebauthn/browser';

/*
 * Inloggning med passkey, se issue 550 och [[ADR-0105 Passkeys]] § 2.
 *
 * Två anrop mot servern med webbläsarens ceremoni emellan: `/login/passkey/options`
 * ger en challenge utan `allowCredentials`, `startAuthentication()` frågar enheten,
 * `/login/passkey` verifierar svaret. Alla fel — servern, avbrutet dialogfönster,
 * nätverket — blir samma `failed`; orsaken hjälper bara den som försöker.
 *
 * `supported` är falskt när webbläsaren saknar `window.PublicKeyCredential`, och då
 * ritar Login.vue ingen knapp. `startConditional()` startar webbläsarens autofyll
 * (`mediation: conditional`) i e-postfältet när den stöds; en avbruten väntan är inget
 * fel.
 *
 * **`remember` är en getter och inte ett värde** (M126 · 623). Rutan *Remember me*
 * kan kryssas i medan webbläsarens autofyll väntar, och det som ska gälla är
 * värdet när svaret skickas — inte det som stod där när väntan startade. Därför
 * läses gettern först i `post()`-anropet, efter ceremonin.
 */
function xsrfToken() {
    const cookie = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='));

    return cookie === undefined ? '' : decodeURIComponent(cookie.slice('XSRF-TOKEN='.length));
}

async function post(url, body) {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: JSON.stringify(body ?? {}),
    });

    let data = null;

    try {
        data = await response.json();
    } catch {
        data = null;
    }

    if (!response.ok) {
        throw new Error(data?.message ?? '');
    }

    return data;
}

export function usePasskey({ remember = () => false } = {}) {
    const supported = typeof window !== 'undefined' && Boolean(window.PublicKeyCredential) && browserSupportsWebAuthn();
    const pending = ref(false);
    const error = ref('');

    async function finish(optionsJSON, useBrowserAutofill) {
        const credential = await startAuthentication({ optionsJSON, useBrowserAutofill });
        const result = await post('/login/passkey', { credential, remember: Boolean(remember()) });

        window.location.assign(result.redirect);
    }

    async function signIn(fallbackMessage) {
        pending.value = true;
        error.value = '';

        try {
            await finish(await post('/login/passkey/options'), false);
        } catch (failure) {
            error.value = failure?.name === 'NotAllowedError' ? '' : (failure?.message || fallbackMessage);
        } finally {
            pending.value = false;
        }
    }

    async function startConditional() {
        if (!supported || !(await window.PublicKeyCredential.isConditionalMediationAvailable?.())) {
            return;
        }

        try {
            await finish(await post('/login/passkey/options'), true);
        } catch {
            // Avbruten eller nekad autofyll: användaren har fortfarande formuläret och knappen.
        }
    }

    return { supported, pending, error, signIn, startConditional };
}
