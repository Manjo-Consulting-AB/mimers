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
 * **Tre utfall, tre meningar.** Ett godkänt svar kan ha verkställts direkt,
 * stannat på kontaktens kvot eller stannat på en invändning; ett nekande har
 * alltid gått igenom. `unavailable` är det fjärde läget: begäran hann besvaras
 * någon annanstans, och då visas serverns mening i stället för en gissning.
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
