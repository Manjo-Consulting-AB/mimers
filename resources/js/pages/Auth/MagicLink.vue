<script setup>
import { nextTick, ref, computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { publicLayout } from '../../layouts/publicLayout.js';
import SentNotice from '../../components/SentNotice.vue';
import FormField from '../../components/FormField.vue';
import { useTranslations } from '../../composables/useTranslations.js';
import { useErrorFocus } from './useErrorFocus.js';

defineOptions({ layout: publicLayout });

/*
 * Magic link — formuläret som begär länken, se issue 53a § Beslut 5. Samma
 * mönster som Auth/Login.vue; de tre stegen upprepas inte här.
 *
 * Sidan säger INGENTING om huruvida ett mejl gick iväg. Servern svarar
 * likadant för en adress som finns och en som inte finns —
 * MagicLinkRequestController flashar `magic-link-sent` i båda fallen, och
 * App\Support\Auth\MagicLinkBroker::issue() grenas aldrig på — så
 * bekräftelsen är "Om adressen finns hos oss har vi skickat en länk" och
 * aldrig "vi har skickat en länk till dig". Texten kommer ur
 * `flash.magic-link-sent` och ritas av SentNotice i formulärets ställe
 * (issue 2589, FLASH_IN_PLACE i FlashMessage). Meningen är oförändrad.
 *
 * En ogiltig eller utgången länk ger abort(403) i MagicLinkLoginController
 * och renderar Error-sidan med status 403. Den här vyn fångar ingenting och
 * skiljer inte på ogiltig och utgången — webben gör det med flit inte, den
 * distinktionen finns bara i API-höljet.
 */
const { t } = useTranslations();
const { focusFirstError } = useErrorFocus();

const form = useForm({
    email: '',
});

const notice = ref(null);
const sentTo = ref('');
const again = ref(false);

const answered = computed(() => usePage().props.flash.status === 'magic-link-sent' && !again.value);

function submit() {
    again.value = false;
    sentTo.value = form.email;
    form.post('/login/magic-link', {
        preserveState: true,
        onError: focusFirstError,
        onSuccess: () => nextTick(() => notice.value?.focus()),
    });
}

function useAnother() {
    again.value = true;
    nextTick(() => document.getElementById('email')?.focus());
}
</script>

<template>
    <Head :title="t('auth.magic_link.title')" />

    <h1 class="text-2xl font-semibold">{{ t('auth.magic_link.heading') }}</h1>
    <p class="mt-3 max-w-sm text-sm text-slate-600">{{ t('auth.magic_link.intro') }}</p>

    <SentNotice v-if="answered" ref="notice" code="magic-link-sent" class="mt-6">
        <p class="break-all text-sm">{{ sentTo }}</p>

        <button
            type="button"
            class="inline-flex min-h-11 items-center rounded border border-border bg-white px-3 text-sm font-medium"
            @click="useAnother"
        >
            {{ t('flash_action.use_another_address') }}
        </button>
    </SentNotice>

    <form v-else class="mt-6 flex max-w-sm flex-col gap-4" @submit.prevent="submit">
        <FormField v-slot="{ describedBy }" :label="t('form.email')" id="email" :error="form.errors.email">
            <input
                id="email"
                v-model="form.email"
                :aria-describedby="describedBy"
                type="email"
                name="email"
                autocomplete="email"
                required
                class="rounded border border-slate-300 bg-white px-3 py-2"
            >
        </FormField>

        <button
            type="submit"
            :disabled="form.processing"
            class="inline-flex min-h-11 items-center rounded bg-blue-700 px-4 font-medium text-white disabled:opacity-50"
        >
            {{ form.processing ? t('common.pending.default') : t('auth.magic_link.submit') }}
        </button>
    </form>

    <p class="mt-6 max-w-sm text-sm">
        <Link href="/login" class="inline-flex min-h-11 items-center text-blue-700 hover:underline">{{ t('auth.magic_link.login') }}</Link>
    </p>
</template>
