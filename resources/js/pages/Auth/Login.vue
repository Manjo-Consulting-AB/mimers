<script setup>
import { computed, nextTick, onMounted } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthSplitLayout from '../../components/AuthSplitLayout.vue';
import FormField from '../../components/FormField.vue';
import UiCheckbox from '../../components/UiCheckbox.vue';
import { usePasskey } from '../../composables/usePasskey.js';
import { useTranslations } from '../../composables/useTranslations.js';
import { useErrorFocus } from './useErrorFocus.js';

/*
 * Issue 203 · Inloggningssidan i den nya formen, se `docs/Design/frontpage.png`
 * och [[ADR-0050 Desktopdesignen]].
 *
 * **Sidan ritas utan AppLayout** (Beslut 1). Skalet — två kolumner, bilden
 * och löftena till vänster, FlashMessage överst till höger och länkarna till
 * informationssidorna under kortet — bor sedan issue 1671 i
 * `components/AuthSplitLayout.vue`, delat med `/register`. Den här filen bär
 * kortets innehåll i skalets slot. Vänsterkolumnens bild (issue 490) och
 * punkter (Beslut 2) beskrivs i skalet.
 *
 * **Högerkolumnen** (Beslut 3) är dagens formulär i en ny ram. Fälten, deras
 * `id`, `name` och `autocomplete`, `useForm`, `submit()` och kodfältet när
 * `codeRequested` står oförändrade — bara klasserna byter skepnad. *Glömt
 * lösenordet?* leder till `/login/magic-link` och ersätter den separata
 * magic link-länken (Beslut 4): det finns ingen återställning av lösenord för
 * en utloggad, och en inloggningslänk är vägen in. Under kortet ligger de
 * fyra länkarna till informationssidorna ur issue 202.
 *
 * Texten är engelsk och kommer ur `lang/en/ui.php` under `auth` (Beslut 5).
 *
 * **Issue 263 § Beslut 4 · den privata betan.** Proppen `registrationMode`
 * bär `konton.registration` ([[ADR-0055 Inbjudningskoder och stängd
 * registrering]] § 1). Är läget `invite_only` står rubriken *Private beta ·
 * Invite only* — den som inte har någon kod ska veta varför hon inte kommer
 * in, innan hon fyllt i formuläret. Länken till registreringen är den under
 * kortet, *Don't have an account?*; en andra länk till samma sida (issue 1670)
 * var en dubblett. I läget `open` ritas ingenting: det
 * finns ingen grind att förklara, och en rubrik om inbjudningar hade varit
 * osann.
 */
defineProps({
    registrationMode: {
        type: String,
        required: true,
    },
});

/*
 * Den arbetade förlagan för varje formulär i M10, se issue 51 § Beslut 9.
 *
 * Mönstret, i tre steg:
 *
 *   1. `useForm({...})` håller värdena, skickar dem och bär serverns svar.
 *   2. `form.post('/login')` postar till den befintliga rutten som redan
 *      validerar. Ingen egen FormRequest, ingen ny rutt som tar emot data,
 *      ingen klientvalidering — skiljer sig valideringen mellan webben och
 *      /api är det en bugg, inte en designfråga ([[ADR-0021
 *      Frontendteknik]]).
 *   3. `form.errors.<fält>` fylls av Inertia ur sessionens felpåse efter en
 *      ValidationException. Ingen delar `errors` — Inertias middleware gör
 *      det redan — och ingen skriver `<p v-if="errors.x">` för hand;
 *      FormField renderar felet och kopplar det till fältet.
 *
 * Etiketterna och knapptexten kommer ur lang/{locale}/ui.php sedan issue 52 —
 * `form.email` och `auth.login.*`. Serverns valideringsfel är redan översatta
 * när de når hit: `form.errors.email` bär meningen ur validation.php på
 * användarens språk.
 *
 * Issue 53a § Beslut 4 · engångskoden. `code` skickas med i varje anrop men
 * RENDERAS först när `form.errors.code` finns, alltså när servern har bett om
 * den — AuthenticatedSessionController binder TotpRequiredException dit.
 * Fältet får aldrig synas i förväg: att visa det för en besökare som ännu inte
 * angett rätt lösenord avslöjar både att adressen finns och att kontot har
 * tvåfaktor, precis den sidokanal LoginRequest::authenticate() prövar
 * lösenordet före koden för att undvika. Ett felaktigt lösenord sätter
 * `errors.email`, aldrig `errors.code`, och fältet förblir dolt.
 *
 * Etiketten nämner återställningskoden: LoginRequest provar samma inskickade
 * värde som engångskod och som återställningskod och ger samma fel oavsett
 * vilket som misslyckades (tests/Feature/Auth/AterstallningskoderTest.php).
 * En vy som frågade efter "kod från appen" och gömde återställningskoden
 * bakom en egen länk skulle återinföra en skillnad servern med flit raderat.
 *
 * Fältet är `type="text"` utan `inputmode`: engångskoden är sex siffror, men
 * återställningskoden är tio tecken ur `Str::random()`s alfanumeriska alfabet
 * (App\Support\Auth\RecoveryCodeBroker), och en numerisk tangentbordsknapp
 * hade stängt ute den på en telefon.
 *
 * **När servern ber om koden hamnar fokus i inmatningen** (issue 267 § Beslut
 * 2). `focusFirstError` fokuserar `<fält>-error`, alltså meningen och inte
 * fältet — rätt för ett fel, fel för en fråga: den som fick kodfältet ritat
 * måste då klicka i det innan hon kan skriva. Felhanteraren nedan grenar
 * därför på `errors.code`: finns det felet fokuseras `#code` efter
 * `nextTick`, annars `focusFirstError(errors)` som förut. Fältet bär redan
 * `:aria-describedby="describedBy"`, så en skärmläsare läser serverns mening
 * när inmatningen får fokus — det är det som ersätter fokuset på `#code-error`.
 *
 * Fortfarande en mekanism, inte två. Ett tidigare försök hade ett eget `watch`
 * på `codeRequested` som fokuserade inmatningen samtidigt som `useErrorFocus`
 * fokuserade `#code-error`, i samma serversvar och utan inbördes ordning — vann
 * inmatningen tystades exakt det Beslut 10 kräver. Nu väljer samma
 * felhanterare, i samma anrop, vilket av de två som gäller.
 */
const { t } = useTranslations();
const { focusFirstError } = useErrorFocus();

/*
 * Issue 550 · Inloggning med passkey, se [[ADR-0105 Passkeys]] § 2 och
 * composables/usePasskey.js. Knappen ritas bara när webbläsaren har
 * `window.PublicKeyCredential`; lösenordet och mail-länken står kvar. Felet
 * är ett enda, vad som än gick snett. E-postfältet bär `webauthn` i
 * `autocomplete` så att webbläsarens autofyll kan erbjuda passkeys där.
 *
 * M126 · 623: rutan *Remember me* ligger i samma formulär och gäller båda
 * vägarna. `usePasskey` får en getter, inte ett värde — den villkorade
 * inloggningen kan svara efter att rutan kryssats i, och det är värdet vid
 * svaret som ska skickas.
 */
const form = useForm({
    email: '',
    password: '',
    code: '',
    remember: false,
});

const passkey = usePasskey({ remember: () => form.remember });

onMounted(() => passkey.startConditional());

const codeRequested = computed(() => Boolean(form.errors.code));

/*
 * Serverns svar är antingen ett fel eller en fråga, och de vill ha fokus på
 * olika ställen — se kommentaren vid `useErrorFocus` ovan. `errors.code` är
 * frågan: fokus i inmatningen, så att nästa tangenttryck hamnar i koden.
 */
function focusOnError(errors) {
    if (errors.code) {
        nextTick(() => {
            document.getElementById('code')?.focus();
        });

        return;
    }

    focusFirstError(errors);
}

function submit() {
    form.post('/login', {
        onError: focusOnError,

        // Lösenordet töms när svaret kommit. Undantaget är när servern bad om
        // engångskoden: då är lösenordet redan rätt och att tömma det tvingar
        // fram en omskrivning av ett fält användaren just skrev — samma skäl
        // som gör att takgränsen i bootstrap/app.php inte skickar tillbaka
        // lösenordet. Ett felaktigt lösenord sätter `errors.email` och töms.
        onFinish: () => {
            if (!codeRequested.value) {
                form.reset('password');
            }
        },
    });
}
</script>

<template>
    <Head :title="t('auth.login.title')" />

    <AuthSplitLayout :heading="t('auth.shell.login_heading')" :subheading="t('auth.shell.login_subheading')">
        <h1 class="font-serif text-4xl font-medium lg:text-[44px]">{{ t('auth.login.title') }}</h1>
        <p class="mt-2 text-body text-ink-muted">{{ t('auth.login.subheading') }}</p>

        <form class="mt-6 flex flex-col gap-4" @submit.prevent="submit">
            <FormField v-slot="{ describedBy }" :label="t('form.email')" id="email" :error="form.errors.email">
                <input
                    id="email"
                    v-model="form.email"
                    :aria-describedby="describedBy"
                    type="email"
                    name="email"
                    autocomplete="email webauthn"
                    required
                    class="w-full rounded-control border border-border px-3 py-2"
                >
            </FormField>

            <FormField v-slot="{ describedBy }" :label="t('form.password')" id="password" :error="form.errors.password">
                <input
                    id="password"
                    v-model="form.password"
                    :aria-describedby="describedBy"
                    type="password"
                    name="password"
                    autocomplete="current-password"
                    required
                    class="w-full rounded-control border border-border px-3 py-2"
                >
            </FormField>

            <!--
                M126 · 623 · *Remember me*, urkryssad från början, se
                [[ADR-0116 Känd webbläsare och Kom ihåg mig]] § 4. Värdet
                följer med lösenordsformuläret och passkey-anropet.
            -->
            <UiCheckbox id="remember" v-model="form.remember">
                {{ t('auth.login.remember') }}
            </UiCheckbox>

            <!--
                *Glömt lösenordet?* ersätter den separata magic
                link-länken (Beslut 4). Den står direkt under
                lösenordsfältet och före knappen, högerställd.
            -->
            <div class="text-right">
                <Link href="/login/magic-link" class="text-body text-accent underline">{{ t('auth.login.forgot') }}</Link>
            </div>

            <FormField
                v-if="codeRequested"
                v-slot="{ describedBy }"
                :label="t('auth.code.label')"
                id="code"
                :error="form.errors.code"
            >
                <input
                    id="code"
                    v-model="form.code"
                    :aria-describedby="describedBy"
                    type="text"
                    name="code"
                    autocomplete="one-time-code"
                    class="w-full rounded-control border border-border px-3 py-2"
                >
            </FormField>

            <button
                type="submit"
                :disabled="form.processing"
                class="inline-flex min-h-12 w-full items-center justify-center rounded-full bg-cta px-4 font-medium text-ink-on-cta disabled:opacity-50"
            >
                {{ form.processing ? t('common.pending.default') : t('auth.login.submit') }}
            </button>
        </form>

        <div v-if="passkey.supported" class="mt-4">
            <button
                type="button"
                :disabled="passkey.pending.value"
                class="inline-flex min-h-12 w-full items-center justify-center rounded-full border border-border px-4 font-medium disabled:opacity-50"
                @click="passkey.signIn(t('auth.login.passkey_failed'))"
            >
                {{ t('auth.login.passkey') }}
            </button>
            <p v-if="passkey.error.value" role="alert" class="mt-2 text-body text-danger">{{ passkey.error.value }}</p>
        </div>

        <!--
            Den privata betan, se Beslut 4. Bara i läget
            `invite_only` — se scriptets kommentar.
        -->
        <div v-if="registrationMode === 'invite_only'" class="mt-6">
            <p class="text-body font-semibold">{{ t('auth.login.beta_heading') }}</p>
        </div>

        <p class="mt-6 text-body text-ink-muted">
            {{ t('auth.login.no_account') }}
            <Link href="/register" class="font-medium text-accent underline">{{ t('auth.register.link') }}</Link>
        </p>
    </AuthSplitLayout>
</template>
