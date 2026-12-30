<script setup>
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthSplitLayout from '../../components/AuthSplitLayout.vue';
import FormField from '../../components/FormField.vue';
import RegistrationSteps from '../../components/RegistrationSteps.vue';
import { useDiscountOffer } from '../../composables/useDiscountOffer.js';
import { usePriceCurrency } from '../../composables/usePriceCurrency.js';
import { useTranslations } from '../../composables/useTranslations.js';
import { useErrorFocus } from './useErrorFocus.js';

/*
 * Registreringen, se issue 53a § Beslut 8. Samma mönster som Auth/Login.vue —
 * läs den filens kommentar för de tre stegen; den upprepas inte här.
 *
 * **Samma skal som inloggningen** (issue 1671): sidan ritas utan AppLayout i
 * `components/AuthSplitLayout.vue` — bilden till vänster, kortet till höger —
 * och fälten bär samma klasser som i Login.vue. Fälten, deras `name` och
 * `autocomplete` och beteendet är oförändrade.
 *
 * Fälten är `name`, `email`, `voucher_code` och `password` — och ingen
 * `password_confirmation`. RegisterRequest validerar dem och har inget
 * bekräftelsefält, så ett sådant här skulle se ut att göra något utan att
 * göra något. Vill någon ha ett är det en ändring i den delade
 * FormRequesten — alltså en fråga i PR:en, inte ett beslut i en vy.
 *
 * Lösenordskravet står som text under fältet och kommer ur lang/, inte ur en
 * räknad regel i JavaScript: `Password::defaults()` kan ändras utan att vyn
 * får veta det, och två formuleringar av samma regel glider isär. Ändras
 * regeln är det `auth.register.password_hint` som ska ändras, på båda
 * språken.
 *
 * `autocomplete="new-password"` får lösenordshanteraren att erbjuda ett nytt
 * lösenord i stället för att fylla i det gamla — se issue 53a § Beslut 10.
 *
 * Issue 263 § Beslut 3 · inbjudningskoden, se [[ADR-0055 Inbjudningskoder
 * och stängd registrering]] § 1, § 2 och § 3. Fältet står ÖVERST — det är
 * det första som avgör om registreringen alls går igenom — och har tre
 * skepnader ur proppen `registration`:
 *
 *   - `invite_only` utan inbjudan: koden krävs, etiketten är *Invite code*
 *     och hjälptexten säger att betan är privat.
 *   - `open`: koden är frivillig och etiketten säger det.
 *   - med en utestående inbjudan i sessionen: ingen kod behövs, och det
 *     står i stället för hjälptexten. Fältet är kvar och frivilligt — en
 *     som HAR en kod får ange den och får då kodens plan (ADR-0055 § 3).
 *
 * Kravet är proppens ord, inte en egen regel här: samma svar kommer ur
 * servern (AdmitRegistration), och en `required` i markupen ger bara
 * tangentbords- och skärmläsarstöd på vägen dit.
 */
const props = defineProps({
    registration: {
        type: Object,
        required: true,
    },
    // M190 · «Change address»: namnet och adressen ur sessionens rad.
    prefill: {
        type: Object,
        default: null,
    },
    // M197: en rabattkod är sparad i sessionen. Koden själv skickas aldrig.
    discount_saved: {
        type: Boolean,
        default: false,
    },
    // Den fördröjda proppen `{state, plans}` och zonerna för valutan; båda
    // skickas bara när en kod är sparad.
    discount: {
        type: Object,
        default: null,
    },
    currency_zones: {
        type: Object,
        default: () => ({}),
    },
});

const { t } = useTranslations();
const { focusFirstError } = useErrorFocus();
const { currency } = usePriceCurrency(props.currency_zones);
const { notice } = useDiscountOffer(props, currency);

const voucherRequired = computed(() => props.registration.mode !== 'open' && ! props.registration.invitation);

// Överst och obligatorisk bara när betan är stängd och ingen inbjudan väntar;
// annars ligger fältet sist, hopfällt, och öppnas av ett fel eller ett värde.
const voucherFirst = computed(() => voucherRequired.value);
const voucherOpen = computed(() => Boolean(form.errors.voucher_code) || form.voucher_code !== '');

const voucherLabel = computed(() => (
    props.registration.mode === 'open'
        ? t('auth.register.voucher_code_optional')
        : t('auth.register.voucher_code')
));

const voucherHelp = computed(() => {
    if (props.registration.invitation) {
        return t('auth.register.via_invitation');
    }

    return props.registration.mode === 'open' ? null : t('auth.register.voucher_help');
});

const form = useForm({
    name: props.prefill?.name ?? '',
    email: props.prefill?.email ?? '',
    voucher_code: '',
    password: '',
    terms_accepted: false,
});

// Texten bär länkarna som [text](/url); delas i bitar så att de ritas som <Link>.
const termsParts = computed(() => {
    const parts = [];
    const re = /\[([^\]]+)\]\((\/[^)]*)\)/g;
    const text = t('auth.register.terms');
    let last = 0;
    let m;

    while ((m = re.exec(text)) !== null) {
        if (m.index > last) {
            parts.push({ text: text.slice(last, m.index) });
        }
        parts.push({ text: m[1], href: m[2] });
        last = re.lastIndex;
    }
    if (last < text.length) {
        parts.push({ text: text.slice(last) });
    }

    return parts;
});

function submit() {
    form.post('/register', {
        onError: focusFirstError,
        // Lösenordet töms alltid: det finns inget steg två där det behövs
        // igen, och namnet och adressen står kvar så ett upptaget namn eller
        // en felstavad adress går att rätta utan att skriva om allt.
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <Head :title="t('auth.register.title')" />

    <AuthSplitLayout
        :heading="t('auth.shell.register_heading')"
        :subheading="t('auth.shell.register_subheading')"
        :show-links="false"
    >
        <RegistrationSteps current="account" />

        <h1 class="font-serif text-4xl font-medium lg:text-[44px]">{{ t('auth.register.heading') }}</h1>
        <p class="mt-2 text-body text-ink-muted">{{ t('auth.register.intro') }}</p>
        <p v-if="notice" role="status" class="mt-2 text-body text-ink">{{ notice }}</p>

        <form class="mt-6 flex flex-col gap-4" @submit.prevent="submit">
            <FormField
                v-if="voucherFirst"
                v-slot="{ describedBy }"
                :label="voucherLabel"
                id="voucher_code"
                :error="form.errors.voucher_code"
            >
                <input
                    id="voucher_code"
                    v-model="form.voucher_code"
                    :aria-describedby="describedBy"
                    type="text"
                    name="voucher_code"
                    autocomplete="off"
                    required
                    class="w-full rounded-control border border-border px-3 py-2"
                >
                <p v-if="voucherHelp" class="text-body text-ink-muted">{{ voucherHelp }}</p>
            </FormField>

            <FormField v-slot="{ describedBy }" :label="t('form.name')" id="name" :error="form.errors.name">
                <input
                    id="name"
                    v-model="form.name"
                    :aria-describedby="describedBy"
                    type="text"
                    name="name"
                    autocomplete="name"
                    required
                    class="w-full rounded-control border border-border px-3 py-2"
                >
            </FormField>

            <FormField v-slot="{ describedBy }" :label="t('form.email')" id="email" :error="form.errors.email">
                <input
                    id="email"
                    v-model="form.email"
                    :aria-describedby="describedBy"
                    type="email"
                    name="email"
                    autocomplete="email"
                    required
                    class="w-full rounded-control border border-border px-3 py-2"
                >
            </FormField>

            <FormField
                v-slot="{ describedBy }"
                :label="t('form.password')"
                id="password"
                :error="form.errors.password"
            >
                <input
                    id="password"
                    v-model="form.password"
                    :aria-describedby="describedBy"
                    type="password"
                    name="password"
                    autocomplete="new-password"
                    required
                    class="w-full rounded-control border border-border px-3 py-2"
                >
                <p class="text-body text-ink-muted">{{ t('auth.register.password_hint') }}</p>
            </FormField>

            <div class="flex flex-col gap-1">
                <label for="terms_accepted" class="flex items-start gap-3 text-body">
                    <input
                        id="terms_accepted"
                        v-model="form.terms_accepted"
                        :aria-describedby="form.errors.terms_accepted ? 'terms_accepted-error' : undefined"
                        type="checkbox"
                        name="terms_accepted"
                        required
                        class="mt-1 size-5"
                    >
                    <span>
                        <template v-for="(part, i) in termsParts" :key="i">
                            <a v-if="part.href" :href="part.href" target="_blank" class="font-medium text-accent underline">{{ part.text }}</a>
                            <template v-else>{{ part.text }}</template>
                        </template>
                    </span>
                </label>
                <p
                    v-if="form.errors.terms_accepted"
                    id="terms_accepted-error"
                    tabindex="-1"
                    class="text-body text-danger outline-none focus:ring-2 focus:ring-focus focus:ring-offset-2"
                >
                    {{ form.errors.terms_accepted }}
                </p>
            </div>

            <details v-if="!voucherFirst" class="group" :open="voucherOpen">
                <summary class="inline-flex min-h-11 cursor-pointer items-center text-body text-accent underline">{{ t('auth.register.voucher_toggle') }}</summary>

                <FormField
                    v-slot="{ describedBy }"
                    :label="voucherLabel"
                    id="voucher_code"
                    :error="form.errors.voucher_code"
                    class="mt-2"
                >
                    <input
                        id="voucher_code"
                        v-model="form.voucher_code"
                        :aria-describedby="describedBy"
                        type="text"
                        name="voucher_code"
                        autocomplete="off"
                        class="w-full rounded-control border border-border px-3 py-2"
                    >
                    <p v-if="voucherHelp" class="text-body text-ink-muted">{{ voucherHelp }}</p>
                </FormField>
            </details>

            <button
                type="submit"
                :disabled="form.processing"
                class="inline-flex min-h-12 w-full items-center justify-center rounded-full bg-cta px-4 font-medium text-ink-on-cta disabled:opacity-50"
            >
                {{ form.processing ? t('common.pending.default') : t('auth.register.submit') }}
            </button>
        </form>

        <p class="mt-6 text-body text-ink-muted">
            <Link href="/login" class="inline-flex min-h-11 items-center font-medium text-accent underline">{{ t('auth.register.login') }}</Link>
        </p>
    </AuthSplitLayout>
</template>
