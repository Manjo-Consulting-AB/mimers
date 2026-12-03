<script setup>
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import TrustedContactForm from './TrustedContactForm.vue';
import UiButton from '../UiButton.vue';
import { useRelativeDate } from '../../composables/useRelativeDate.js';
import { useTranslations } from '../../composables/useTranslations.js';

/*
 * Ägarens sektion på säkerhetssidan: de betrodda kontakterna, se
 * [[ADR-0112 Konto efter dödsfall]] § 2 och
 * resources/js/pages/Settings/Security.vue (issue 588).
 *
 * **Listan visar levande kontakter och deras villkor.** En väntande inbjudan
 * har ingen person ännu och visas med adressen och "inte accepterad"; en
 * accepterad rad visar personens namn. Tokenet finns aldrig i propparna.
 *
 * **Taket är fem.** När det är nått ritas inget formulär, och servern nekar
 * en sjätte rad oavsett vad vyn visar.
 *
 * **Ta bort är en knapp, inte en dialog.** Att ta bort en kontakt går att
 * göra om genom att lägga till den igen, och serverns svar är det som
 * avgör — samma avvägning som för de andra raderna på sidan.
 */
const props = defineProps({
    contacts: { type: Array, required: true },
    containers: { type: Array, required: true },
    max: { type: Number, required: true },
});

const { t } = useTranslations();
const { absoluteDateTime } = useRelativeDate();

const adding = ref(false);
const editing = ref(null);
const removing = ref(null);
const deciding = ref(null);

const removal = useForm({});
const decision = useForm({});

const atLimit = computed(() => props.contacts.length >= props.max);

const editingContact = computed(
    () => props.contacts.find((contact) => contact.ulid === editing.value) ?? null,
);

function startAdd() {
    editing.value = null;
    adding.value = true;
}

function startEdit(contact) {
    adding.value = false;
    editing.value = contact.ulid;
}

function stopEditing() {
    adding.value = false;
    editing.value = null;
}

function remove(contact) {
    removing.value = contact.ulid;

    removal.delete(`/settings/security/trusted-contacts/${contact.ulid}`, {
        preserveScroll: true,
        onStart: () => {
            removing.value = contact.ulid;
        },
        onFinish: () => {
            removing.value = null;
        },
    });
}

function permissionLabel(contact) {
    return contact.permission === 'transfer'
        ? t('settings.security.trusted_contacts.permission_transfer')
        : t('settings.security.trusted_contacts.permission_read');
}

/*
 * Ägarens svar på en öppen begäran (issue 589). Knappen postar till
 * säkerhetssidans rutt; mejlets signerade väg är en annan väg till samma
 * action. Vänteläget sitter på UiButton och nollställs i onFinish, även när
 * svaret blev ett fel.
 */
function decide(contact, value) {
    deciding.value = `${contact.request.ulid}:${value}`;

    decision.post(`/settings/security/trusted-contact-requests/${contact.request.ulid}/${value}`, {
        preserveScroll: true,
        onStart: () => {
            deciding.value = `${contact.request.ulid}:${value}`;
        },
        onFinish: () => {
            deciding.value = null;
        },
    });
}

function requestText(contact) {
    const request = contact.request;

    if (request === null) {
        return null;
    }

    if (request.status === 'awaiting_approval') {
        return t('settings.security.trusted_contacts.request_awaiting');
    }

    if (request.status === 'blocked_by_quota') {
        return t('settings.security.trusted_contacts.request_blocked');
    }

    // Godkänd men inte verkställd: en invändning eller ett hinder i
    // kontaktens konto håller kvar den. "Tar effekt den …" vore fel här.
    if (request.status === 'approved') {
        return t('settings.security.trusted_contacts.request_approved');
    }

    return t('settings.security.trusted_contacts.request_due', {
        // `due_at` är en tidsstämpel; den relativa formen läser bara ett
        // DATE och hade gett texten `null`. Den absoluta formen är rätt för
        // ett ögonblick, och meningen bär sin egen preposition.
        date: absoluteDateTime(request.due_at),
    });
}
</script>

<template>
    <section class="mt-8 flex max-w-lg flex-col gap-4">
        <h3 class="text-lg font-semibold">{{ t('settings.security.trusted_contacts.heading') }}</h3>

        <p class="text-sm text-slate-700">
            {{ t('settings.security.trusted_contacts.intro', { max: props.max }) }}
        </p>

        <p v-if="props.contacts.length === 0" class="text-sm text-slate-700">
            {{ t('settings.security.trusted_contacts.empty') }}
        </p>

        <ul v-else class="flex flex-col">
            <li
                v-for="contact in props.contacts"
                :key="contact.ulid"
                class="flex min-h-11 flex-wrap items-center gap-x-3 gap-y-2 border-b border-border py-2 last:border-b-0"
            >
                <span class="flex min-w-0 flex-col">
                    <span class="text-title text-ink">
                        {{ contact.name ?? contact.email }}
                    </span>
                    <span class="text-meta text-ink-subtle">
                        {{ contact.accepted
                            ? t('settings.security.trusted_contacts.accepted_by', { name: contact.name })
                            : t('settings.security.trusted_contacts.pending') }}
                        ·
                        {{ permissionLabel(contact) }}
                        ·
                        {{ t('settings.security.trusted_contacts.wait_days_option', { days: contact.wait_days }) }}
                    </span>
                </span>

                <span class="ml-auto inline-flex gap-2">
                    <UiButton variant="secondary" size="compact" @click="startEdit(contact)">
                        {{ t('settings.security.trusted_contacts.edit') }}
                    </UiButton>

                    <UiButton
                        variant="secondary"
                        size="compact"
                        :pending="removing === contact.ulid"
                        @click="remove(contact)"
                    >
                        {{ removing === contact.ulid ? t('common.pending.default') : t('settings.security.trusted_contacts.remove') }}
                    </UiButton>
                </span>

                <!--
                    En öppen begäran (issue 589): ägaren svarar här eller i
                    mejlet. Knapparna är samma handling som mejlets, men
                    kräver inloggning och ägarskap i stället för signaturen.
                -->
                <div
                    v-if="contact.request"
                    class="w-full rounded-card border border-border bg-surface px-3 py-2"
                >
                    <p class="text-body text-ink">
                        {{ t('settings.security.trusted_contacts.request_from', { contact: contact.name ?? contact.email }) }}
                    </p>
                    <p class="text-meta text-ink-subtle">{{ requestText(contact) }}</p>

                    <div class="mt-2 flex flex-wrap gap-2">
                        <UiButton
                            type="button"
                            size="compact"
                            :pending="deciding === `${contact.request.ulid}:approve`"
                            @click="decide(contact, 'approve')"
                        >
                            {{ deciding === `${contact.request.ulid}:approve`
                                ? t('common.pending.default')
                                : t('settings.security.trusted_contacts.approve') }}
                        </UiButton>

                        <UiButton
                            type="button"
                            variant="secondary"
                            size="compact"
                            :pending="deciding === `${contact.request.ulid}:reject`"
                            @click="decide(contact, 'reject')"
                        >
                            {{ deciding === `${contact.request.ulid}:reject`
                                ? t('common.pending.default')
                                : t('settings.security.trusted_contacts.reject') }}
                        </UiButton>
                    </div>
                </div>
            </li>
        </ul>

        <p
            v-if="decision.errors.trusted_contact"
            role="alert"
            class="rounded-card border border-danger/40 bg-surface px-3 py-2 text-body text-danger"
        >
            {{ decision.errors.trusted_contact }}
        </p>

        <!-- Borttagningen gick inte igenom. Felet bär `role="alert"` så det
             läses upp, och samma nyckel som övriga fel på `trusted_contact`. -->
        <p
            v-if="removal.errors.trusted_contact"
            role="alert"
            class="rounded-card border border-danger/40 bg-surface px-3 py-2 text-body text-danger"
        >
            {{ removal.errors.trusted_contact }}
        </p>

        <p v-if="atLimit" class="text-sm text-slate-700">
            {{ t('settings.security.trusted_contacts.limit_note', { max: props.max }) }}
        </p>

        <UiButton v-else-if="!adding && editing === null" variant="secondary" @click="startAdd">
            {{ t('settings.security.trusted_contacts.add') }}
        </UiButton>

        <TrustedContactForm
            v-if="adding"
            :containers="props.containers"
            :url="'/settings/security/trusted-contacts'"
            @done="stopEditing"
            @cancel="stopEditing"
        />

        <TrustedContactForm
            v-if="editingContact"
            :key="editingContact.ulid"
            :containers="props.containers"
            :contact="editingContact"
            :url="`/settings/security/trusted-contacts/${editingContact.ulid}`"
            @done="stopEditing"
            @cancel="stopEditing"
        />
    </section>
</template>
