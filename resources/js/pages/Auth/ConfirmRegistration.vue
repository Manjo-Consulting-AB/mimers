<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthSplitLayout from '../../components/AuthSplitLayout.vue';
import FormField from '../../components/FormField.vue';
import RegistrationSteps from '../../components/RegistrationSteps.vue';
import { useTranslations } from '../../composables/useTranslations.js';
import { useErrorFocus } from './useErrorFocus.js';

/*
 * M190 · [[ADR-0137 Vägen in]] § 2. Steg två: titta i mejlet. Knappen i
 * mejlet är huvudvägen; koden är till för den som läser det på en annan enhet
 * och fungerar bara i den här webbläsaren. Adressen kommer ur sessionens rad.
 */
defineProps({
    email: { type: String, required: true },
    resent: { type: Boolean, default: false },
});

const { t } = useTranslations();
const { focusFirstError } = useErrorFocus();

const form = useForm({ code: '' });
const resendForm = useForm({});

function submit() {
    form.post('/register/confirm', {
        onError: focusFirstError,
        onFinish: () => form.reset('code'),
    });
}

function resend() {
    resendForm.post('/register/confirm/resend', { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('auth.confirm.heading')" />

    <AuthSplitLayout
        :heading="t('auth.confirm.shell_heading')"
        :subheading="t('auth.confirm.shell_subheading')"
        :show-links="false"
    >
        <RegistrationSteps current="email" />

        <h1 class="font-serif text-4xl font-medium lg:text-[44px]">{{ t('auth.confirm.heading') }}</h1>
        <p class="mt-2 text-body text-ink-muted">{{ t('auth.confirm.body', { email }) }}</p>

        <form class="mt-6 flex flex-col gap-4" @submit.prevent="submit">
            <FormField v-slot="{ describedBy }" :label="t('auth.confirm.code')" id="code" :error="form.errors.code">
                <input
                    id="code"
                    v-model="form.code"
                    :aria-describedby="describedBy"
                    type="text"
                    name="code"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    maxlength="12"
                    required
                    class="w-full rounded-control border border-border px-3 py-2"
                >
            </FormField>

            <button
                type="submit"
                :disabled="form.processing"
                class="inline-flex min-h-12 w-full items-center justify-center rounded-full bg-cta px-4 font-medium text-ink-on-cta disabled:opacity-50"
            >
                {{ form.processing ? t('common.pending.default') : t('auth.confirm.submit') }}
            </button>
        </form>

        <section class="mt-8">
            <h2 class="font-medium">{{ t('auth.confirm.missing_heading') }}</h2>
            <p class="mt-1 text-body text-ink-muted">{{ t('auth.confirm.missing_body') }}</p>

            <p v-if="resent" class="mt-3 text-body" role="status">{{ t('auth.confirm.resent') }}</p>
            <p v-if="resendForm.errors.resend" class="mt-3 text-body text-danger" role="alert">{{ resendForm.errors.resend }}</p>

            <div class="mt-3 flex flex-wrap items-center gap-4">
                <button
                    type="button"
                    :disabled="resendForm.processing"
                    class="inline-flex min-h-11 items-center font-medium text-accent underline disabled:opacity-50"
                    @click="resend"
                >
                    {{ t('auth.confirm.resend') }}
                </button>
                <Link href="/register" class="inline-flex min-h-11 items-center font-medium text-accent underline">{{ t('auth.confirm.change') }}</Link>
            </div>
        </section>
    </AuthSplitLayout>
</template>
