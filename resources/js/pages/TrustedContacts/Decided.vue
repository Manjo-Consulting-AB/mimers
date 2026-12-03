<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import { useTranslations } from '../../composables/useTranslations.js';

defineOptions({ layout: AppLayout });

/*
 * Kvittot efter mejlets svar, se [[ADR-0112 Konto efter dödsfall]] § 3 och
 * issue 589, och App\Http\Controllers\TrustedContactDecisionController.
 *
 * **Sex utfall, egna meningar.** Ett godkänt svar kan ha verkställts
 * direkt, stannat på kontaktens kvot, stannat på en invändning eller på ett
 * hinder i kontaktens konto (`held`: TOTP saknas, kontot är fryst); ett
 * nekande har alltid gått igenom. `unavailable` och `skipped` är de två
 * fall där ingenting kunde göras — mottagaren eller containrarna finns inte
 * längre, eller raden hann stängas någon annanstans — och då säger kvittot
 * det i stället för att påstå att begäran godkändes. `unavailable` är
 * dessutom det läge där servern stänger raden. Ett fel som kastas av
 * actionen (`state !== 'recorded'`) visar serverns mening.
 */
const props = defineProps({
    state: { type: String, required: true },
    decision: { type: String, required: true },
    outcome: { type: String, default: null },
    message: { type: String, default: null },
});

const { t } = useTranslations();

const text = computed(() => {
    if (props.state !== 'recorded') {
        return props.message ?? t('trusted_contact_requests.unavailable');
    }

    if (props.decision === 'reject') {
        return t('trusted_contact_requests.recorded_reject');
    }

    if (props.outcome === 'blocked_by_quota') {
        return t('trusted_contact_requests.recorded_blocked');
    }

    if (props.outcome === 'objection') {
        return t('trusted_contact_requests.recorded_objection');
    }

    if (props.outcome === 'held') {
        return t('trusted_contact_requests.recorded_held');
    }

    if (props.outcome === 'unavailable') {
        return t('trusted_contact_requests.recorded_unavailable');
    }

    if (props.outcome === 'skipped') {
        return t('trusted_contact_requests.recorded_skipped');
    }

    return t('trusted_contact_requests.recorded_approve');
});
</script>

<template>
    <Head :title="t('trusted_contact_requests.title')" />

    <h1 class="text-2xl font-semibold">{{ t('trusted_contact_requests.heading') }}</h1>

    <p class="mt-4 max-w-lg text-slate-700">{{ text }}</p>

    <Link href="/" class="mt-6 inline-flex min-h-11 items-center text-accent hover:underline">
        {{ t('trusted_contact_requests.home') }}
    </Link>
</template>
