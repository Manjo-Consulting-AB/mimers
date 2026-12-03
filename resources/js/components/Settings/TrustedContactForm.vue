<script setup>
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import FormField from '../FormField.vue';
import UiButton from '../UiButton.vue';
import { useTranslations } from '../../composables/useTranslations.js';

/*
 * Formuläret för att lägga till eller ändra en betrodd kontakt, se
 * [[ADR-0112 Konto efter dödsfall]] § 2 och
 * resources/js/pages/Settings/Security.vue (issue 588).
 *
 * **Ett formulär, två lägen.** `contact` null betyder lägg till och bär då
 * adressfältet; ett objekt betyder ändra, och då finns adressen inte med —
 * den byts genom att ta bort och lägga till igen. Servern äger reglerna;
 * formuläret skickar bara det användaren valt.
 *
 * **Omfånget styr containervalet.** `all` döljer kryssrutorna och betyder
 * kontots containrar utom inboxen; `selected` visar dem. Inboxen finns aldrig
 * i listan — servern filtrerar den, och vyn visar bara det servern gav.
 *
 * **Vänteläget ligger på UiButton**, och etiketten byter till
 * `common.pending.default` medan svaret är på väg — en knapp som ser likadan
 * ut medan servern svarar är en användare som trycker igen.
 */
const props = defineProps({
    containers: { type: Array, required: true },
    /* null = lägg till; ett objekt = ändra. */
    contact: { type: Object, default: null },
    url: { type: String, required: true },
});

const emit = defineEmits(['done', 'cancel']);

const { t } = useTranslations();

/* Väntetiderna är domänens fyra värden, se ADR-0112 § 2. */
const WAIT_DAYS = [7, 14, 30, 60];

const form = useForm({
    email: props.contact?.email ?? '',
    scope: props.contact?.scope ?? 'all',
    permission: props.contact?.permission ?? 'read',
    wait_days: props.contact?.wait_days ?? 30,
    containers: [...(props.contact?.containers ?? [])],
});

const isEdit = computed(() => props.contact !== null);

const formId = computed(() => (isEdit.value ? `trusted-contact-${props.contact.ulid}` : 'trusted-contact-new'));

const showsContainers = computed(() => form.scope === 'selected');

function toggleContainer(ulid) {
    form.containers = form.containers.includes(ulid)
        ? form.containers.filter((value) => value !== ulid)
        : [...form.containers, ulid];
}

function submit() {
    form.submit(isEdit.value ? 'patch' : 'post', props.url, {
        preserveScroll: true,
        onSuccess: () => emit('done'),
    });
}
</script>

<template>
    <form class="flex max-w-lg flex-col gap-4 rounded-card border border-border bg-surface p-4" @submit.prevent="submit">
        <FormField
            v-if="!isEdit"
            v-slot="{ describedBy }"
            :label="t('settings.security.trusted_contacts.email_label')"
            :id="`${formId}-email`"
            :error="form.errors.email"
        >
            <input
                :id="`${formId}-email`"
                v-model="form.email"
                :aria-describedby="describedBy"
                type="email"
                name="email"
                autocomplete="email"
                required
                class="rounded-control border border-border bg-surface px-3 py-2 text-ink"
            >
            <p class="mt-1 text-meta text-ink-muted">
                {{ t('settings.security.trusted_contacts.email_hint') }}
            </p>
        </FormField>

        <FormField
            v-slot="{ describedBy }"
            :label="t('settings.security.trusted_contacts.scope_label')"
            :id="`${formId}-scope`"
            :error="form.errors.scope"
        >
            <select
                :id="`${formId}-scope`"
                v-model="form.scope"
                :aria-describedby="describedBy"
                name="scope"
                class="rounded-control border border-border bg-surface px-3 py-2 text-ink"
            >
                <option value="all">{{ t('settings.security.trusted_contacts.scope_all') }}</option>
                <option value="selected">{{ t('settings.security.trusted_contacts.scope_selected') }}</option>
            </select>
        </FormField>

        <fieldset v-if="showsContainers" class="flex flex-col gap-2">
            <legend class="text-body font-medium text-ink">
                {{ t('settings.security.trusted_contacts.containers_label') }}
            </legend>

            <p v-if="containers.length === 0" class="text-meta text-ink-muted">
                {{ t('settings.security.trusted_contacts.containers_none') }}
            </p>

            <label
                v-for="container in containers"
                :key="container.ulid"
                :for="`${formId}-container-${container.ulid}`"
                class="flex min-h-11 items-center gap-3 text-body text-ink"
            >
                <input
                    :id="`${formId}-container-${container.ulid}`"
                    type="checkbox"
                    class="h-5 w-5"
                    :checked="form.containers.includes(container.ulid)"
                    @change="toggleContainer(container.ulid)"
                >
                <span>{{ container.name }}</span>
            </label>

            <p v-if="form.errors.containers" role="alert" class="text-meta text-danger">
                {{ form.errors.containers }}
            </p>
        </fieldset>

        <FormField
            v-slot="{ describedBy }"
            :label="t('settings.security.trusted_contacts.permission_label')"
            :id="`${formId}-permission`"
            :error="form.errors.permission"
        >
            <select
                :id="`${formId}-permission`"
                v-model="form.permission"
                :aria-describedby="describedBy"
                name="permission"
                class="rounded-control border border-border bg-surface px-3 py-2 text-ink"
            >
                <option value="transfer">{{ t('settings.security.trusted_contacts.permission_transfer') }}</option>
                <option value="read">{{ t('settings.security.trusted_contacts.permission_read') }}</option>
            </select>
        </FormField>

        <FormField
            v-slot="{ describedBy }"
            :label="t('settings.security.trusted_contacts.wait_days_label')"
            :id="`${formId}-wait-days`"
            :error="form.errors.wait_days"
        >
            <select
                :id="`${formId}-wait-days`"
                v-model="form.wait_days"
                :aria-describedby="describedBy"
                name="wait_days"
                class="rounded-control border border-border bg-surface px-3 py-2 text-ink"
            >
                <option v-for="dagar in WAIT_DAYS" :key="dagar" :value="dagar">
                    {{ t('settings.security.trusted_contacts.wait_days_option', { days: dagar }) }}
                </option>
            </select>
        </FormField>

        <p v-if="form.errors.trusted_contact" role="alert" class="rounded-card border border-danger/40 bg-surface px-3 py-2 text-body text-danger">
            {{ form.errors.trusted_contact }}
        </p>

        <div class="flex flex-wrap gap-3">
            <UiButton type="submit" :pending="form.processing">
                {{ form.processing ? t('common.pending.default') : (isEdit ? t('settings.security.trusted_contacts.save') : t('settings.security.trusted_contacts.add')) }}
            </UiButton>

            <UiButton type="button" variant="secondary" @click="emit('cancel')">
                {{ t('settings.security.trusted_contacts.cancel') }}
            </UiButton>
        </div>
    </form>
</template>
