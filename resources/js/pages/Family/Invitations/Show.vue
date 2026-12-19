<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import UiButton from '../../../components/UiButton.vue';
import { useTranslations } from '../../../composables/useTranslations.js';

defineOptions({ layout: AppLayout });

/*
 * Mejlets landningssida för en familjeinbjudan, se [[ADR-0128 Pro+ Familj]]
 * § Utformat av Claude (issue 794) — samma form som
 * resources/js/pages/TrustedContacts/Invitations/Show.vue.
 *
 * **Tre tillstånd, och servern avgör vilket.** `ready` visar vem som bjuder
 * in och de två svaren; `unverified` ber om bekräftad e-post och låter
 * mottagaren ändå avböja; `unavailable` är ETT svar för okänt, utgånget,
 * återkallat och redan använt token.
 *
 * **Tokenet finns inte i sidans props eller URL efter första klicket.**
 * Länkrutten lade det i sessionen, och formulären postar utan kropp.
 */
const props = defineProps({
    state: { type: String, required: true },
    invitation: { type: Object, default: null },
});

const { t } = useTranslations();

const acceptForm = useForm({});
const declineForm = useForm({});

function accept() {
    acceptForm.post('/family/invitations/accept');
}

function decline() {
    declineForm.post('/family/invitations/decline');
}
</script>

<template>
    <Head :title="t('family.invitation.title')" />

    <h1 class="text-2xl font-semibold">{{ t('family.invitation.heading') }}</h1>

    <template v-if="props.invitation">
        <p class="mt-4 max-w-lg text-slate-700">
            {{ t('family.invitation.intro', { inviter: props.invitation.inviter, account: props.invitation.account }) }}
        </p>

        <p class="mt-1 max-w-lg text-sm text-slate-600">
            {{ t('family.invitation.keeps_account') }}
        </p>

        <p v-if="props.invitation.cap" class="mt-1 max-w-lg text-sm text-slate-600">
            {{ t('family.invitation.cap', { cap: props.invitation.cap }) }}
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
                {{ acceptForm.processing ? t('common.pending.default') : t('family.invitation.accept') }}
            </UiButton>
        </form>

        <form @submit.prevent="decline">
            <UiButton type="submit" variant="secondary" :pending="declineForm.processing">
                {{ declineForm.processing ? t('common.pending.default') : t('family.invitation.decline') }}
            </UiButton>
        </form>
    </div>

    <div v-else-if="props.state === 'unverified'" class="mt-6 flex max-w-lg flex-col gap-3">
        <p class="text-sm text-slate-700">{{ t('family.invitation.unverified') }}</p>

        <form @submit.prevent="decline">
            <UiButton type="submit" variant="secondary" :pending="declineForm.processing">
                {{ declineForm.processing ? t('common.pending.default') : t('family.invitation.decline') }}
            </UiButton>
        </form>
    </div>

    <div v-else class="mt-6 flex max-w-lg flex-col gap-2 text-sm">
        <p class="text-slate-700">{{ t('family.invitation.unavailable') }}</p>
        <Link href="/" class="inline-flex min-h-11 items-center text-accent hover:underline">
            {{ t('family.invitation.home') }}
        </Link>
    </div>
</template>
