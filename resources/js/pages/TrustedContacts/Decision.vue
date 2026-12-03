<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import UiButton from '../../components/UiButton.vue';
import { useRelativeDate } from '../../composables/useRelativeDate.js';
import { useTranslations } from '../../composables/useTranslations.js';

defineOptions({ layout: AppLayout });

/*
 * Beslutsidan bakom mejlets signerade länk, se [[ADR-0112 Konto efter
 * dödsfall]] § 3 och issue 589.
 *
 * **En GET ritar, en POST skriver.** Sidan kommer från
 * App\Http\Controllers\TrustedContactDecisionController::show och rör
 * ingenting; först när användaren trycker på en knapp postas svaret till
 * samma signerade adress. Samma form som resources/js/pages/Estate/Objection.vue.
 *
 * **Ingen inloggning krävs.** Signaturen i adressen är beviset på att
 * mottagaren fick mejlet, och formuläret postar till `actionUrl` med
 * signaturen kvar. Servern nekar en begäran som redan besvarats.
 */
const props = defineProps({
    state: { type: String, required: true },
    actionUrl: { type: String, required: true },
    request: { type: Object, required: true },
});

const { t } = useTranslations();
const { absoluteDateTime } = useRelativeDate();

const approveForm = useForm({ decision: 'approve' });
const rejectForm = useForm({ decision: 'reject' });

function approve() {
    approveForm.post(props.actionUrl);
}

function reject() {
    rejectForm.post(props.actionUrl);
}

function scopeText() {
    if (props.request.scope === 'all') {
        return t('trusted_contact_requests.scope_all');
    }

    return t('trusted_contact_requests.scope_selected', {
        containers: (props.request.containers ?? []).join(', '),
    });
}
</script>

<template>
    <Head :title="t('trusted_contact_requests.title')" />

    <h1 class="text-2xl font-semibold">{{ t('trusted_contact_requests.heading') }}</h1>

    <p class="mt-4 max-w-lg text-slate-700">
        {{ t('trusted_contact_requests.intro', { contact: props.request.contact, account: props.request.account }) }}
    </p>

    <p class="mt-1 max-w-lg text-sm text-slate-600">
        {{ props.request.permission === 'transfer'
            ? t('trusted_contact_requests.permission_transfer')
            : t('trusted_contact_requests.permission_read') }}
    </p>

    <p class="mt-1 max-w-lg text-sm text-slate-600">{{ scopeText() }}</p>

    <p class="mt-1 max-w-lg text-sm text-slate-600">
        {{ t('trusted_contact_requests.due', { date: absoluteDateTime(props.request.due_at) }) }}
    </p>

    <p
        v-if="approveForm.errors.decision || rejectForm.errors.decision"
        role="alert"
        class="mt-4 max-w-lg rounded-card border border-danger/40 bg-surface px-3 py-2 text-body text-danger"
    >
        {{ approveForm.errors.decision || rejectForm.errors.decision }}
    </p>

    <div v-if="props.state === 'open'" class="mt-6 flex max-w-lg flex-col gap-3">
        <form @submit.prevent="approve">
            <UiButton type="submit" :pending="approveForm.processing">
                {{ approveForm.processing ? t('common.pending.default') : t('trusted_contact_requests.approve') }}
            </UiButton>
        </form>

        <form @submit.prevent="reject">
            <UiButton type="submit" variant="secondary" :pending="rejectForm.processing">
                {{ rejectForm.processing ? t('common.pending.default') : t('trusted_contact_requests.reject') }}
            </UiButton>
        </form>
    </div>

    <div v-else class="mt-6 flex max-w-lg flex-col gap-2 text-sm">
        <p class="text-slate-700">{{ t('trusted_contact_requests.closed') }}</p>
        <Link href="/" class="inline-flex min-h-11 items-center text-accent hover:underline">
            {{ t('trusted_contact_requests.home') }}
        </Link>
    </div>
</template>
