<script setup>
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import UiButton from '../UiButton.vue';
import { useRelativeDate } from '../../composables/useRelativeDate.js';
import { useTranslations } from '../../composables/useTranslations.js';

/*
 * Kontaktens egen sektion på säkerhetssidan: vems kontakt hon är, och vägen
 * att avböja, se [[ADR-0112 Konto efter dödsfall]] § 2 och
 * resources/js/pages/Settings/Security.vue (issue 588).
 *
 * **Bara levande, accepterade rader kommer hit.** Listan byggs av
 * App\Actions\TrustedContact\ListTrustedContacts::ofUser(), och en rad som
 * återkallats syns inte längre.
 *
 * **Avböja är samma DELETE som ägarens borttagning**, men kontrollern ser
 * vilken roll anroparen har: en kontakt som avböjer kräver ingen färsk
 * inloggning, eftersom avböjandet inte ger någon åtkomst.
 */
const props = defineProps({
    contacts: { type: Array, required: true },
});

const { t } = useTranslations();
const { absoluteDateTime } = useRelativeDate();

const declining = ref(null);
const requesting = ref(null);
const form = useForm({});
const requestForm = useForm({});

function decline(contact) {
    declining.value = contact.ulid;

    form.delete(`/settings/security/trusted-contacts/${contact.ulid}`, {
        preserveScroll: true,
        onStart: () => {
            declining.value = contact.ulid;
        },
        onFinish: () => {
            declining.value = null;
        },
    });
}

/*
 * Kontaktens begäran (issue 589). Två rutter: en ny begäran och ett nytt
 * försök sedan kvoten strypt den. Servern prövar tvåfaktorn; vyn förklarar
 * kravet när svaret blev ett fel.
 */
function ask(contact) {
    requesting.value = contact.ulid;

    requestForm.post(`/settings/security/trusted-contacts/${contact.ulid}/request`, {
        preserveScroll: true,
        onStart: () => {
            requesting.value = contact.ulid;
        },
        onFinish: () => {
            requesting.value = null;
        },
    });
}

function retry(contact) {
    if (contact.request === null) {
        return;
    }

    requesting.value = contact.request.ulid;

    requestForm.post(`/settings/security/trusted-contact-requests/${contact.request.ulid}/retry`, {
        preserveScroll: true,
        onStart: () => {
            requesting.value = contact.request.ulid;
        },
        onFinish: () => {
            requesting.value = null;
        },
    });
}

function requestText(contact) {
    const request = contact.request;

    if (request === null) {
        return contact.cooldown_until
            ? t('settings.security.trusted_contact_of.request_cooldown', { date: absoluteDateTime(contact.cooldown_until) })
            : null;
    }

    if (request.status === 'awaiting_approval') {
        return t('settings.security.trusted_contact_of.request_awaiting');
    }

    if (request.status === 'blocked_by_quota') {
        return t('settings.security.trusted_contact_of.request_blocked');
    }

    if (request.status === 'rejected') {
        return contact.cooldown_until
            ? t('settings.security.trusted_contact_of.request_rejected', { date: absoluteDateTime(contact.cooldown_until) })
            : t('settings.security.trusted_contact_of.request_rejected', { date: '' });
    }

    if (request.status === 'executed') {
        return t('settings.security.trusted_contact_of.request_executed');
    }

    return t('settings.security.trusted_contact_of.request_pending', { date: absoluteDateTime(request.due_at) });
}

function permissionLabel(contact) {
    return contact.permission === 'transfer'
        ? t('settings.security.trusted_contact_of.permission_transfer')
        : t('settings.security.trusted_contact_of.permission_read');
}
</script>

<template>
    <section class="mt-8 flex max-w-lg flex-col gap-4">
        <h3 class="text-lg font-semibold">{{ t('settings.security.trusted_contact_of.heading') }}</h3>

        <p class="text-sm text-slate-700">
            {{ t('settings.security.trusted_contact_of.intro') }}
        </p>

        <ul class="flex flex-col">
            <li
                v-for="contact in props.contacts"
                :key="contact.ulid"
                class="flex min-h-11 flex-wrap items-center gap-x-3 gap-y-2 border-b border-border py-2 last:border-b-0"
            >
                <span class="flex min-w-0 flex-col">
                    <span class="text-title text-ink">
                        {{ t('settings.security.trusted_contact_of.row', { owner: contact.owner, account: contact.account }) }}
                    </span>
                    <span class="text-meta text-ink-subtle">
                        {{ permissionLabel(contact) }}
                        ·
                        {{ t('settings.security.trusted_contact_of.wait_days', { days: contact.wait_days }) }}
                    </span>
                </span>

                <span class="ml-auto inline-flex">
                    <UiButton
                        variant="secondary"
                        size="compact"
                        :pending="declining === contact.ulid"
                        @click="decline(contact)"
                    >
                        {{ declining === contact.ulid ? t('common.pending.default') : t('settings.security.trusted_contact_of.decline') }}
                    </UiButton>
                </span>

                <!--
                    Kontaktens begäran (issue 589): status, och vägen att
                    begära eller försöka igen när kvoten strypte den. Servern
                    prövar tvåfaktorn; felet hamnar under listan.
                -->
                <div
                    v-if="requestText(contact) || (!contact.request && contact.can_request)"
                    class="flex w-full flex-wrap items-center gap-x-3 gap-y-2"
                >
                    <p v-if="requestText(contact)" class="text-meta text-ink-subtle">
                        {{ requestText(contact) }}
                    </p>

                    <UiButton
                        v-if="contact.request && contact.request.status === 'blocked_by_quota'"
                        type="button"
                        size="compact"
                        :pending="requesting === contact.request.ulid"
                        @click="retry(contact)"
                    >
                        {{ requesting === contact.request.ulid
                            ? t('common.pending.default')
                            : t('settings.security.trusted_contact_of.retry') }}
                    </UiButton>

                    <UiButton
                        v-else-if="!contact.request && contact.can_request"
                        type="button"
                        size="compact"
                        :pending="requesting === contact.ulid"
                        @click="ask(contact)"
                    >
                        {{ requesting === contact.ulid
                            ? t('common.pending.default')
                            : t('settings.security.trusted_contact_of.request') }}
                    </UiButton>
                </div>
            </li>
        </ul>

        <p
            v-if="requestForm.errors.trusted_contact"
            role="alert"
            class="rounded-card border border-danger/40 bg-surface px-3 py-2 text-body text-danger"
        >
            {{ requestForm.errors.trusted_contact }}
        </p>

        <!-- Avböjandet gick inte igenom. Felet bär `role="alert"` så det läses
             upp, och samma nyckel som övriga fel på `trusted_contact`. -->
        <p
            v-if="form.errors.trusted_contact"
            role="alert"
            class="rounded-card border border-danger/40 bg-surface px-3 py-2 text-body text-danger"
        >
            {{ form.errors.trusted_contact }}
        </p>
    </section>
</template>
