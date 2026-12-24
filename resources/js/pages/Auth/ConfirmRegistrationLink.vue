<script setup>
import { onMounted } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthSplitLayout from '../../components/AuthSplitLayout.vue';
import RegistrationSteps from '../../components/RegistrationSteps.vue';
import { useTranslations } from '../../composables/useTranslations.js';

/*
 * M190 · [[ADR-0137 Vägen in]] § 2. Knappens sida. Sidan skriver ingenting när
 * den öppnas, eftersom mejlfilter öppnar länkar. I webbläsaren där
 * registreringen började (`sameBrowser`) skickar sidan bekräftelsen av sig
 * själv; i en annan trycker man på knappen. Ett ogiltigt, förbrukat eller
 * utgånget token ger samma sida med en annan text.
 */
const props = defineProps({
    token: { type: String, default: '' },
    sameBrowser: { type: Boolean, default: false },
    invalid: { type: Boolean, default: false },
});

const { t } = useTranslations();
const form = useForm({});

function submit() {
    form.post(`/register/confirm/${props.token}`);
}

onMounted(() => {
    if (props.sameBrowser && ! props.invalid) {
        submit();
    }
});
</script>

<template>
    <Head :title="invalid ? t('auth.confirm.invalid_heading') : t('auth.confirm.link_heading')" />

    <AuthSplitLayout
        :heading="t('auth.confirm.shell_heading')"
        :subheading="t('auth.confirm.shell_subheading')"
        :show-links="false"
    >
        <RegistrationSteps current="email" />

        <h1 class="font-serif text-4xl font-medium lg:text-[44px]">
            {{ invalid ? t('auth.confirm.invalid_heading') : t('auth.confirm.link_heading') }}
        </h1>

        <template v-if="invalid">
            <p class="mt-2 text-body text-ink-muted">{{ t('auth.confirm.invalid_body') }}</p>
            <p class="mt-6">
                <Link href="/register" class="inline-flex min-h-11 items-center font-medium text-accent underline">{{ t('auth.confirm.again') }}</Link>
            </p>
        </template>

        <template v-else>
            <div v-if="form.errors.token" role="alert" class="mt-2">
                <p class="text-body text-danger">{{ form.errors.token }}</p>
                <Link href="/register" class="inline-flex min-h-11 items-center font-medium text-accent underline">{{ t('auth.confirm.again') }}</Link>
            </div>

            <form class="mt-6" @submit.prevent="submit">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="inline-flex min-h-12 w-full items-center justify-center rounded-full bg-cta px-4 font-medium text-ink-on-cta disabled:opacity-50"
                >
                    {{ form.processing ? t('common.pending.default') : t('auth.confirm.link_submit') }}
                </button>
            </form>
        </template>
    </AuthSplitLayout>
</template>
