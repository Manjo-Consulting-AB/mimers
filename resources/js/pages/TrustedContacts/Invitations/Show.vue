<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import UiButton from '../../../components/UiButton.vue';
import { useTranslations } from '../../../composables/useTranslations.js';

defineOptions({ layout: AppLayout });

/*
 * Mejlets landningssida för en betrodd kontakt, se [[ADR-0112 Konto efter
 * dödsfall]] § 2 (issue 588) — samma form som
 * resources/js/pages/Invitations/Show.vue för containerinbjudan.
 *
 * **Fyra tillstånd, och servern avgör vilket.** `ready` visar vems kontakt
 * mottagaren blir och de två svaren; `unverified` visar beskedet och låter
 * henne avböja; `mismatch` säger att inbjudan gäller en annan adress utan att
 * säga vilken; `unavailable` är ETT svar för okänt, förbrukat och återkallat
 * token. Ingen av kontrollerna görs om här — servern nekar en postning som
 * sidan borde ha dolt.
 *
 * **Tokenet finns inte i sidans props eller URL.** Länkrutten lade det i
 * sessionen och omdirigerade hit; formulären postar utan kropp, och servern
 * läser tokenet ur sessionen. Det gör att en omladdning av sidan fungerar
 * och att tokenet inte hamnar i historiken efter första klicket.
 */
const props = defineProps({
    state: { type: String, required: true },
    invitation: { type: Object, default: null },
});

const { t } = useTranslations();

const acceptForm = useForm({});
const declineForm = useForm({});

function accept() {
    acceptForm.post('/trusted-contacts/invitations/accept');
}

function decline() {
    declineForm.post('/trusted-contacts/invitations/decline');
}

function scopeText() {
    if (props.invitation === null) {
        return null;
    }

    if (props.invitation.scope === 'all') {
        return t('trusted_contacts.invitation.scope_all');
    }

    return t('trusted_contacts.invitation.scope_selected', {
        containers: props.invitation.containers.join(', '),
    });
}
</script>

<template>
    <Head :title="t('trusted_contacts.invitation.title')" />

    <h1 class="text-2xl font-semibold">{{ t('trusted_contacts.invitation.heading') }}</h1>

    <template v-if="props.invitation">
        <p class="mt-4 max-w-lg text-slate-700">
            {{ t('trusted_contacts.invitation.intro', { owner: props.invitation.owner, account: props.invitation.account }) }}
        </p>

        <p class="mt-1 max-w-lg text-sm text-slate-600">
            {{ props.invitation.permission === 'transfer'
                ? t('trusted_contacts.invitation.permission_transfer')
                : t('trusted_contacts.invitation.permission_read') }}
        </p>

        <p v-if="scopeText()" class="mt-1 max-w-lg text-sm text-slate-600">{{ scopeText() }}</p>

        <p class="mt-1 max-w-lg text-sm text-slate-600">
            {{ t('trusted_contacts.invitation.wait_days', { days: props.invitation.wait_days }) }}
        </p>
    </template>

    <p
        v-if="acceptForm.errors.invitation || declineForm.errors.invitation"
        role="alert"
        class="mt-4 max-w-lg rounded-card border border-danger/40 bg-surface px-3 py-2 text-body text-danger"
    >
        {{ acceptForm.errors.invitation || declineForm.errors.invitation }}
    </p>

    <div v-if="props.state === 'ready'" class="mt-6 flex max-w-lg flex-col gap-3">
        <form @submit.prevent="accept">
            <UiButton type="submit" :pending="acceptForm.processing">
                {{ acceptForm.processing ? t('common.pending.default') : t('trusted_contacts.invitation.accept') }}
            </UiButton>
        </form>

        <form @submit.prevent="decline">
            <UiButton type="submit" variant="secondary" :pending="declineForm.processing">
                {{ declineForm.processing ? t('common.pending.default') : t('trusted_contacts.invitation.decline') }}
            </UiButton>
        </form>
    </div>

    <div v-else-if="props.state === 'unverified'" class="mt-6 flex max-w-lg flex-col gap-3">
        <p class="text-sm text-slate-700">{{ t('trusted_contacts.invitation.unverified') }}</p>

        <form @submit.prevent="decline">
            <UiButton type="submit" variant="secondary" :pending="declineForm.processing">
                {{ declineForm.processing ? t('common.pending.default') : t('trusted_contacts.invitation.decline') }}
            </UiButton>
        </form>
    </div>

    <p v-else-if="props.state === 'mismatch'" class="mt-6 max-w-lg text-slate-700">
        {{ t('trusted_contacts.invitation.mismatch') }}
    </p>

    <div v-else class="mt-6 flex max-w-lg flex-col gap-2 text-sm">
        <p class="text-slate-700">{{ t('trusted_contacts.invitation.unavailable') }}</p>
        <Link href="/" class="inline-flex min-h-11 items-center text-accent hover:underline">
            {{ t('trusted_contacts.invitation.home') }}
        </Link>
    </div>
</template>
