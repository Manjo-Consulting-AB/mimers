<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import SettingsLayout from '../../layouts/SettingsLayout.vue';
import FormField from '../../components/FormField.vue';
import HelpLink from '../../components/HelpLink.vue';
import PasskeyList from '../../components/PasskeyList.vue';
import PasswordForm from '../../components/PasswordForm.vue';
import TrustedContactOfSection from '../../components/Settings/TrustedContactOfSection.vue';
import TrustedContactSection from '../../components/Settings/TrustedContactSection.vue';
import TwoFactorRequirementToggle from '../../components/TwoFactorRequirementToggle.vue';
import TotpQrCode from '../../components/TotpQrCode.vue';
import UiButton from '../../components/UiButton.vue';
import UiListRow from '../../components/UiListRow.vue';
import UserDeletionForm from '../../components/UserDeletionForm.vue';
import { formatDateOnly } from '../../components/itemPresentation.js';
import { useTranslations } from '../../composables/useTranslations.js';
import { useFormat } from '../../composables/useFormat.js';
import { useRelativeDate } from '../../composables/useRelativeDate.js';
import { useErrorFocus } from '../Auth/useErrorFocus.js';

defineOptions({ layout: [AppLayout, SettingsLayout] });

/*
 * Säkerhetssidan, se issue 53b.
 *
 * Fyra fristående formulär, ett useForm var — samma mönster som issue 53a:s
 * Auth/Login. Ingen ny rutt tar emot något: varje formulär postar till de
 * rutter som redan finns sedan issue 6a–6c och som redan validerar, flashar
 * och testas. Serverns fel går genom FormField precis som på inloggningen.
 *
 * **Lösenordsformuläret kom med issue 129 och ligger i sin egen komponent**,
 * PasswordForm.vue, överst på sidan: det är kontots första faktor. Det är
 * det enda av sidans formulär som har två lägen (sätt ett lösenord, byt ett)
 * och det enda som behöver veta något om kontot för att ritas rätt —
 * `hasPassword` — så det äger sin egen form och sin egen rutt
 * (PUT /settings/security/password).
 *
 * Sidan har tre lägen, och de följer av propsen (Beslut 5):
 *
 *   1. Ingen TOTP (`totpEnabled` false, inget `totpUri`): en knapp.
 *   2. Hemlighet genererad, inte bekräftad (`totpUri` finns): QR-kod, URI,
 *      hemlighet och ett kodfält som postar /totp/confirm.
 *   3. Bekräftad (`totpEnabled` true): datum, antal koder kvar, knappen som
 *      genererar ett nytt ark och fältet som stänger av.
 *
 * Läge 2 renderas BARA när `totpUri` finns i props. Hemligheten går inte att
 * hämta tillbaka — den flashas en gång av POST /totp och finns sedan bara i
 * användarens app — så en användare som laddar om eller lämnar sidan hamnar i
 * läge 1 igen och börjar om med knappen. Att ha kvar något i en komponent, en
 * cookie, localStorage eller en URL-parameter vore att göra en engångshemlighet
 * beständig, precis det TotpBroker § Beslut 2 och RecoveryCodeBroker
 * § Beslut 1 förhindrar på serversidan.
 *
 * Läge 3 kan aldrig framkalla `abort(422)`: POST /totp vägrar mot ett konto
 * som redan har en bekräftad TOTP (TotpController::store()), och knappen som
 * postar dit finns bara i läge 1.
 *
 * Etiketten på båda kodfälten säger engångskod, inte "engångskod eller
 * återställningskod" som på inloggningen: TotpBroker::confirm() och
 * ::disable() prövar bara TOTP-koden. Återställningskodsgrenen finns uteslutande
 * i LoginRequest::authenticate() (Beslut 8).
 *
 * **Inloggningshistoriken, issue 117.** Under tvåfaktorskortet står
 * användarens tjugo senaste inloggningar — den enda ytan där säkerhetsloggen
 * läses av någon annan än oss ([[ADR-0043 Tre loggar]] § Säkerhetsloggen).
 * Raderna är `logins` ur SecurityController och kommer FÄRDIGA: `device_name`
 * är enhetsnamnet som tolkades när raden skrevs, `succeeded` är utfallet.
 * Vyn tolkar ingenting — den väljer ett ord ur `lang/` och skriver ut
 * datumet med datumregeln (issue 104) — och `ip_group` finns varken här eller
 * i proparna: pseudonymen är vår. Formen är `UiListRow` (issue 99), och
 * `device_name` null möts av `logins.unknown_device`, aldrig av ett tomt
 * fält.
 */
const props = defineProps({
    hasPassword: { type: Boolean, required: true },
    totpEnabled: { type: Boolean, required: true },
    totpConfirmedAt: { type: String, default: null },
    recoveryCodesRemaining: { type: Number, required: true },
    totpUri: { type: String, default: null },
    recoveryCodes: { type: Array, default: null },
    /* Personens passkeys (issue 549): namn och tider, aldrig nyckelmaterial. */
    passkeys: { type: Array, required: true },
    logins: { type: Array, required: true },
    /* Aktiva webbsessioner (ADR-0104 § 2): `key` är SHA-256 av sessions-id:t, aldrig id:t. */
    sessions: { type: Array, required: true },
    deletion: { type: Object, required: true },
    /* Tvåfaktorkravet på kontot (issue 450, ADR-0092); null utan eget konto. */
    sharing: { type: Object, default: null },
    /* Ägarens betrodda kontakter (issue 588); null utan eget konto. */
    trustedContacts: { type: Object, default: null },
    /* Rader där personen själv är betrodd kontakt (issue 588). */
    trustedContactOf: { type: Array, required: true },
});

const { t } = useTranslations();
const page = usePage();
const { formatLocale } = useFormat();
const { eventDate } = useRelativeDate();
const { focusFirstError } = useErrorFocus();

const setupForm = useForm({});
const confirmForm = useForm({ code: '' });
const disableForm = useForm({ code: '' });
const recoveryForm = useForm({});

const showsSetup = computed(() => !props.totpEnabled && props.totpUri !== null);

// `secret`-parametern ur otpauth://-URI:n. QR-koden ritas bredvid nyckeln
// (issue 261 · GitHub #786), och den manuella inmatningen finns kvar för den
// som hellre skriver in hemligheten för hand — i grupper om fyra går den att
// läsa av och skriva in.
const secret = computed(() => {
    const match = /[?&]secret=([^&]+)/.exec(props.totpUri ?? '');

    return match ? match[1] : null;
});

const secretGroups = computed(() => (secret.value ? secret.value.match(/.{1,4}/g) : []));

const copied = ref(false);

function copyUri() {
    if (!navigator.clipboard) {
        return;
    }

    navigator.clipboard.writeText(props.totpUri).then(() => {
        copied.value = true;
    });
}

function enableTotp() {
    setupForm.post('/totp', { onError: focusFirstError });
}

function confirmTotp() {
    confirmForm.post('/totp/confirm', {
        onError: focusFirstError,
        onSuccess: () => confirmForm.reset('code'),
    });
}

function disableTotp() {
    disableForm.delete('/totp', {
        onError: focusFirstError,
        onSuccess: () => disableForm.reset('code'),
    });
}

// Ingen kod: RecoveryCodeBroker § Beslut 4 — att kräva en TOTP-kod för att
// omgenerera koder som finns till för fallet "appen är borta" vore
// självmotsägande. Asymmetrin mot avstängningen är medveten.
function generateRecoveryCodes() {
    recoveryForm.post('/totp/recovery-codes');
}

// Enheten och utfallet, som ord. Reserven är en nyckel och inte en tom sträng:
// en rad utan enhetsnamn är en rad vi inte kunde namnge — inte en trasig rad.
function deviceLabel(login) {
    return login.device_name ?? t('settings.security.logins.unknown_device');
}

// Raden bär nyckeln (hashen) och inget annat om sessionen; Delete skickar den
// tillbaka. Den aktuella sessionen har ingen knapp.
const revokingKey = ref(null);

function revokeSession(session) {
    revokingKey.value = session.key;
    router.delete(`/settings/security/sessions/${session.key}`, {
        preserveScroll: true,
        onStart: () => {
            revokingKey.value = session.key;
        },
        onFinish: () => {
            revokingKey.value = null;
        },
    });
}

function sessionSubtitle(session) {
    return session.network
        ? t('settings.security.sessions.network', { group: session.network })
        : null;
}

// M126 · 623 · *Sign out everywhere else*: alla andra rader och alla
// remember-kakor. Knappen syns alltid — en ihågkommen webbläsare utan aktiv
// session står inte i listan, och det är just den vägen knappen stänger.
const revokingOthers = ref(false);

function revokeOtherSessions() {
    revokingOthers.value = true;

    router.delete('/settings/security/sessions', {
        preserveScroll: true,
        onFinish: () => {
            revokingOthers.value = false;
        },
    });
}

function outcomeLabel(login) {
    return login.succeeded
        ? t('settings.security.logins.succeeded')
        : t('settings.security.logins.failed');
}
</script>

<template>
    <Head :title="t('settings.security.title')" />

    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
        <h2 class="text-2xl font-semibold">{{ t('settings.security.heading') }}</h2>

        <span class="flex items-center">
            <HelpLink context="account.security" icon-only class="sm:hidden" />
            <HelpLink context="account.security" class="max-sm:hidden" />
        </span>
    </div>

    <PasswordForm :has-password="props.hasPassword" :totp-enabled="props.totpEnabled" />

    <section class="mt-8 flex max-w-lg flex-col gap-4">
        <h3 class="text-lg font-semibold">{{ t('settings.security.totp.heading') }}</h3>

        <!-- Läge 1 · ingen TOTP. -->
        <template v-if="!props.totpEnabled && !showsSetup">
            <p class="text-sm text-slate-700">{{ t('settings.security.totp.intro') }}</p>

            <form @submit.prevent="enableTotp">
                <button
                    type="submit"
                    :disabled="setupForm.processing"
                    class="inline-flex min-h-11 items-center rounded bg-blue-700 px-4 font-medium text-white disabled:opacity-50"
                >
                    {{ setupForm.processing ? t('common.pending.default') : t('settings.security.totp.enable') }}
                </button>
            </form>
        </template>

        <!-- Läge 2 · hemlighet genererad, inte bekräftad. -->
        <template v-else-if="showsSetup">
            <p class="text-sm text-slate-700">{{ t('settings.security.totp.setup_intro') }}</p>

            <!-- QR-koden till vänster och den manuella nyckeln till höger,
                 staplade under md: — användaren väljer själv om hon skannar
                 eller skriver in (issue 261 · GitHub #786). -->
            <div class="flex flex-col gap-4 md:flex-row md:items-start">
                <TotpQrCode :uri="props.totpUri" />

                <div class="flex flex-col gap-1">
                    <p class="text-sm font-medium text-slate-800">{{ t('settings.security.totp.secret_label') }}</p>
                    <p class="font-mono text-lg tracking-widest">{{ secretGroups.join(' ') }}</p>
                </div>
            </div>

            <div class="flex flex-col gap-1">
                <p class="text-sm font-medium text-slate-800">{{ t('settings.security.totp.uri_label') }}</p>
                <code class="block break-all rounded border border-slate-300 bg-white px-3 py-2 text-xs">{{ props.totpUri }}</code>
                <button
                    type="button"
                    class="self-start inline-flex min-h-11 items-center text-sm text-blue-700 hover:underline"
                    @click="copyUri"
                >
                    {{ copied ? t('settings.security.totp.copied') : t('settings.security.totp.copy') }}
                </button>
            </div>

            <form class="flex flex-col gap-4" @submit.prevent="confirmTotp">
                <FormField
                    v-slot="{ describedBy }"
                    :label="t('settings.security.totp.code_label')"
                    id="code"
                    :error="confirmForm.errors.code"
                >
                    <input
                        id="code"
                        v-model="confirmForm.code"
                        :aria-describedby="describedBy"
                        type="text"
                        name="code"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        class="rounded border border-slate-300 bg-white px-3 py-2"
                    >
                </FormField>

                <button
                    type="submit"
                    :disabled="confirmForm.processing"
                    class="self-start inline-flex min-h-11 items-center rounded bg-blue-700 px-4 font-medium text-white disabled:opacity-50"
                >
                    {{ confirmForm.processing ? t('common.pending.default') : t('settings.security.totp.confirm') }}
                </button>
            </form>
        </template>

        <!-- Läge 3 · bekräftad. -->
        <template v-else>
            <p class="text-sm text-slate-700">
                {{ t('settings.security.totp.confirmed_at', { date: formatDateOnly(props.totpConfirmedAt, formatLocale) }) }}
            </p>

            <div class="flex flex-col gap-2 rounded border border-slate-200 bg-white p-4">
                <h4 class="font-medium">{{ t('settings.security.totp.recovery_heading') }}</h4>
                <p class="text-sm text-slate-700">
                    {{ t('settings.security.totp.recovery_remaining', { count: props.recoveryCodesRemaining }) }}
                </p>

                <!-- Varningen står i vyn och läses av skärmläsaren innan
                     knappen klickas — inte i en confirm()-dialog, som
                     varken går att översätta eller att testa (Beslut 7).
                     RecoveryCodeBroker § Beslut 3: hela radmängden raderas
                     i en transaktion. -->
                <p class="text-sm text-amber-800">{{ t('settings.security.totp.recovery_warning') }}</p>

                <form @submit.prevent="generateRecoveryCodes">
                    <button
                        type="submit"
                        :disabled="recoveryForm.processing"
                        class="inline-flex min-h-11 items-center rounded border border-slate-400 bg-white px-4 font-medium disabled:opacity-50"
                    >
                        {{ recoveryForm.processing ? t('common.pending.default') : t('settings.security.totp.recovery_generate') }}
                    </button>
                </form>

                <div v-if="props.recoveryCodes" class="flex flex-col gap-2">
                    <p class="text-sm text-slate-700">{{ t('settings.security.totp.recovery_once') }}</p>
                    <ul class="flex flex-col gap-1 font-mono text-sm">
                        <li v-for="code in props.recoveryCodes" :key="code">{{ code }}</li>
                    </ul>
                </div>
            </div>

            <div class="flex flex-col gap-4 rounded border border-slate-200 bg-white p-4">
                <h4 class="font-medium">{{ t('settings.security.totp.disable_heading') }}</h4>

                <!-- RecoveryCodeBroker § Beslut 5: disable() anropar
                     purge(). Ett nytt ark vid en ny aktivering, aldrig de
                     gamla koderna tillbaka. -->
                <p class="text-sm text-amber-800">{{ t('settings.security.totp.disable_warning') }}</p>

                <p v-if="props.sharing && (props.sharing.blocking.account || props.sharing.blocking.containers > 0)" class="text-sm text-amber-800">
                    {{ t('settings.security.totp.locked_by_sharing', { containers: props.sharing.blocking.containers }) }}
                </p>

                <form class="flex flex-col gap-4" @submit.prevent="disableTotp">
                    <FormField
                        v-slot="{ describedBy }"
                        :label="t('settings.security.totp.code_label')"
                        id="code"
                        :error="disableForm.errors.code"
                    >
                        <input
                            id="code"
                            v-model="disableForm.code"
                            :aria-describedby="describedBy"
                            type="text"
                            name="code"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            class="rounded border border-slate-300 bg-white px-3 py-2"
                        >
                    </FormField>

                    <button
                        type="submit"
                        :disabled="disableForm.processing"
                        class="self-start inline-flex min-h-11 items-center rounded bg-red-700 px-4 font-medium text-white disabled:opacity-50"
                    >
                        {{ disableForm.processing ? t('common.pending.default') : t('settings.security.totp.disable_submit') }}
                    </button>
                </form>
            </div>
        </template>
    </section>

    <PasskeyList :passkeys="props.passkeys" :totp-enabled="props.totpEnabled" />

    <!-- Tvåfaktorkravet för dem kontot delar med (issue 450, ADR-0092). -->
    <section v-if="props.sharing" class="mt-8 flex max-w-lg flex-col gap-2">
        <TwoFactorRequirementToggle
            id="account-require-two-factor"
            :label="t('sharing.two_factor.account_label')"
            url="/settings/security/require-two-factor"
            :data="{ account: props.sharing.account }"
            :checked="props.sharing.require"
            :needs-own="!props.totpEnabled && !props.sharing.require"
            :needs-own-note="t('sharing.two_factor.account_needs_own')"
            :lacking="props.sharing.lacking"
            :error="page.props.errors.require_two_factor ?? null"
        />
    </section>

    <!--
        Inloggningshistoriken, issue 117. En <ul> med UiListRow i, som
        varje annan lista: en skärmläsare ska höra hur många rader det
        finns innan den läser den första. Ingen rad är klickbar — en
        inloggning går inte att öppna, och en rad som ser klickbar ut utan
        att leda någonstans är värre än en rad som inte gör det.
    -->
    <section class="mt-8 flex max-w-lg flex-col gap-4">
        <h3 class="text-lg font-semibold">{{ t('settings.security.logins.heading') }}</h3>

        <p v-if="props.logins.length === 0" class="text-sm text-slate-700">
            {{ t('settings.security.logins.empty') }}
        </p>

        <ul v-else class="flex flex-col">
            <UiListRow v-for="(login, index) in props.logins" :key="`${login.created_at}-${index}`">
                <template #title>{{ deviceLabel(login) }}</template>

                <template #subtitle>{{ outcomeLabel(login) }}</template>

                <template #meta>
                    <time :datetime="login.created_at">{{ eventDate(login.created_at).text }}</time>
                </template>
            </UiListRow>
        </ul>
    </section>

    <!--
        Aktiva sessioner, ADR-0104 § 2. Raderna är `sessions` ur
        SecurityController: nyckeln är hashen av sessions-id:t, IP-gruppen är
        pseudonymen och aldrig adressen. Delete finns på varje rad utom den
        aktuella.
    -->
    <section class="mt-8 flex max-w-lg flex-col gap-4">
        <h3 class="text-lg font-semibold">{{ t('settings.security.sessions.heading') }}</h3>

        <p class="text-sm text-slate-700">
            {{ t('settings.security.sessions.agents_note') }}
            <Link href="/settings/agents" class="underline">{{ t('settings.security.sessions.agents_link') }}</Link>
        </p>

        <ul class="flex flex-col">
            <UiListRow v-for="session in props.sessions" :key="session.key">
                <template #title>
                    {{ deviceLabel(session) }}
                    <span v-if="session.current" class="ml-2 text-meta text-ink-muted">
                        {{ t('settings.security.sessions.this_device') }}
                    </span>
                </template>

                <template #subtitle>
                    {{ sessionSubtitle(session) }}
                    <time :datetime="session.last_activity">{{ eventDate(session.last_activity).text }}</time>
                </template>

                <template v-if="!session.current" #meta>
                    <UiButton
                        variant="secondary"
                        size="compact"
                        :pending="revokingKey === session.key"
                        @click="revokeSession(session)"
                    >
                        {{ t('settings.security.sessions.delete') }}
                    </UiButton>
                </template>
            </UiListRow>
        </ul>

        <!--
            M126 · 623 · *Sign out everywhere else*, se [[ADR-0116 Känd
            webbläsare och Kom ihåg mig]] § 7. Den syns alltid: en webbläsare
            med *Remember me* men utan aktiv session står inte i listan ovan,
            och dess kaka ska ändå sluta gälla.
        -->
        <p class="text-sm text-slate-700">{{ t('settings.security.sessions.sign_out_others_note') }}</p>

        <UiButton
            variant="secondary"
            :pending="revokingOthers"
            @click="revokeOtherSessions"
        >
            {{ t('settings.security.sessions.sign_out_others') }}
        </UiButton>
    </section>

    <!--
        Betrodda kontakter, [[ADR-0112 Konto efter dödsfall]] § 2 (issue 588).
        Ägarens lista och formulär ritas bara för den som äger ett konto;
        kontaktens egen rad bara när personen faktiskt är kontakt hos någon.
    -->
    <div id="trusted-contacts" class="scroll-mt-20">
        <TrustedContactSection
            v-if="props.trustedContacts"
            :contacts="props.trustedContacts.contacts"
            :containers="props.trustedContacts.containers"
            :max="props.trustedContacts.max"
        />

        <TrustedContactOfSection v-if="props.trustedContactOf.length > 0" :contacts="props.trustedContactOf" />
    </div>

    <!--
        Personraderingen, issue 145. Sist på sidan och inte bland
        inställningarna ovanför: det är den enda handlingen här som inte
        går att ångra, och den ska inte ligga där en tumme landar när
        någon söker tvåfaktorn. Formuläret äger sin egen form och sin egen
        rutt, som lösenordsformuläret — uppdelningen av konton och
        spärrarna kommer färdiga ur `deletion` och räknas inte om här.
    -->
    <UserDeletionForm
        :accounts-to-delete="props.deletion.accountsToDelete"
        :accounts-to-leave="props.deletion.accountsToLeave"
        :blockers="props.deletion.blockers"
        :warnings="props.deletion.warnings"
        :totp-enabled="props.totpEnabled"
    />
</template>
