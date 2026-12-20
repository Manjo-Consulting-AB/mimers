<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import SettingsLayout from '../../layouts/SettingsLayout.vue';
import SentNotice from '../../components/SentNotice.vue';
import UiButton from '../../components/UiButton.vue';
import UiConfirmDialog from '../../components/UiConfirmDialog.vue';
import { useRelativeDate } from '../../composables/useRelativeDate.js';
import { useTranslations } from '../../composables/useTranslations.js';

defineOptions({ layout: [AppLayout, SettingsLayout] });

/*
 * Familjesidan, se M177 · issue 796 och [[ADR-0128 Pro+ Familj]] § Beslut.
 *
 * **Tre lägen, valda av servern.** `payer` visar betalarens medlemmar,
 * inbjudningar och den gemensamma potten; `member` visar vem som betalar,
 * potten och medlemmens eget tak; `none` visar vad familjen är och länkar till
 * planvyn, precis som andra Pro-funktioner som visas som en teaser.
 *
 * **Inga tal står i den här filen.** Taket (`limits.family_members`), pottens
 * gräns (`limits.storage_bytes`), takvalen (`capOptions`) och de
 * färdigformaterade bytena kommer från servern (Beslut 5). Vyn ritar bara vad
 * den får, och räknar ingenting själv.
 *
 * **Val sparas direkt, text med en knapp** (Tonys regel 2026-11-14, #1245).
 * Taket är ett val som skickar PATCH direkt; inbjudan är ett formulär med
 * *Send invitation*. Radera och lämna frågar först i `UiConfirmDialog`.
 */
const props = defineProps({
    /* `payer`, `member` eller `none`. */
    view: { type: String, required: true },

    /*
     * Gränserna ur kontots gällande plan: `{family_members, storage_bytes}`.
     * `storage_bytes` är `null` för ett tak som inte finns.
     */
    limits: { type: Object, required: true },

    /*
     * Pottens förbrukning: `{usedBytes, limitBytes, usedLabel, limitLabel,
     * percent, people}`. `people` finns bara för betalaren och är personerna i
     * potten, med sin andel av det använda utrymmet.
     */
    pool: { type: Object, default: null },

    /* Betalarens vyn: `{ulid, name, email, usedBytes, usedLabel, capBytes, capLabel}`. */
    members: { type: Array, default: () => [] },

    /* Obesvarade inbjudningar: `{ulid, email, expiresAt, capBytes, capLabel}`. */
    invitations: { type: Array, default: () => [] },

    /* Takvalen, `{value, label}`, med `null` för *No limit*. */
    capOptions: { type: Array, default: () => [] },

    /* Medlemmens vyn: betalaren `{name}`. */
    payer: { type: Object, default: null },

    /* Medlemmens tak: `{bytes, label, usedLabel}`, eller `null`. */
    cap: { type: Object, default: null },
});

const { t } = useTranslations();
const { absoluteDateTime } = useRelativeDate();

/* Färgerna i pottens staplar, en per person i ordning. */
const SEGMENT_CLASSES = [
    'bg-accent',
    'bg-tint-teal',
    'bg-tint-amber',
    'bg-tint-violet',
    'bg-tint-orange',
];

function segmentClass(index) {
    return SEGMENT_CLASSES[index % SEGMENT_CLASSES.length];
}

/*
 * Inbjudningsformuläret syns bara så länge medlemmar och obesvarade
 * inbjudningar tillsammans inte har nått taket. Taket är serverns
 * `limits.family_members`, inte en egen fyra.
 */
const canInvite = computed(
    () => props.members.length + props.invitations.length < props.limits.family_members,
);

const inviteForm = useForm({
    email: '',
    storage_cap_bytes: '',
});

/*
 * Issue 2591 · ADR-0042 § Tillägg 2026-12-20. Svaret står under knappen med
 * adressen som bjöds in; den sparas innan fältet töms och släpps när en ny
 * adress börjar skrivas.
 */
const sentTo = ref(null);

watch(() => inviteForm.email, (value) => {
    if (value !== '') {
        sentTo.value = null;
    }
});

function sendInvitation() {
    const address = inviteForm.email;

    inviteForm.post('/settings/family/invitations', {
        preserveScroll: true,
        onSuccess: () => {
            inviteForm.reset();
            sentTo.value = address;
        },
    });
}

/*
 * Taket på en medlem skickas direkt. Servern svarar med sidan igen och
 * `members` bär det sparade värdet.
 */
const capPending = ref(null);
const actionError = ref(null);

function updateCap(member, event) {
    const raw = event.target.value;

    actionError.value = null;
    capPending.value = member.ulid;

    router.patch(`/settings/family/members/${member.ulid}`, {
        storage_cap_bytes: raw === '' ? null : Number(raw),
    }, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            capPending.value = member.ulid;
        },
        onFinish: () => {
            capPending.value = null;
        },
        onError: (errors) => {
            actionError.value = errors.family ?? errors.storage_cap_bytes ?? null;
            event.target.value = member.capBytes === null ? '' : String(member.capBytes);
        },
    });
}

/*
 * Ta bort en medlem: frågan säger att kontot går till Free och att innehållet
 * stannar i personens konto.
 */
const removeTarget = ref(null);
const removeTrigger = ref(null);
const removePending = ref(false);

function askRemove(member, event) {
    removeTrigger.value = event.currentTarget;
    removeTarget.value = member;
}

function cancelRemove() {
    removeTarget.value = null;
}

function confirmRemove() {
    const target = removeTarget.value;

    if (target === null) {
        return;
    }

    actionError.value = null;

    router.delete(`/settings/family/members/${target.ulid}`, {
        preserveScroll: true,
        onStart: () => {
            removePending.value = true;
        },
        onFinish: () => {
            removePending.value = false;
            removeTarget.value = null;
        },
        onError: (errors) => {
            actionError.value = errors.family ?? null;
        },
    });
}

/*
 * Dra tillbaka en obesvarad inbjudan.
 */
const revokingUlid = ref(null);

function revokeInvitation(invitation) {
    actionError.value = null;

    router.delete(`/settings/family/invitations/${invitation.ulid}`, {
        preserveScroll: true,
        onStart: () => {
            revokingUlid.value = invitation.ulid;
        },
        onFinish: () => {
            revokingUlid.value = null;
        },
        onError: (errors) => {
            actionError.value = errors.family ?? null;
        },
    });
}

/*
 * Medlemmen lämnar: frågan säger att kontot går till Free eller till den egna
 * prenumerationen.
 */
const leaveOpen = ref(false);
const leaveTrigger = ref(null);
const leavePending = ref(false);

function askLeave(event) {
    leaveTrigger.value = event.currentTarget;
    leaveOpen.value = true;
}

function confirmLeave() {
    router.delete('/settings/family/membership', {
        preserveScroll: true,
        onStart: () => {
            leavePending.value = true;
        },
        onFinish: () => {
            leavePending.value = false;
            leaveOpen.value = false;
        },
    });
}

function expiryLabel(invitation) {
    return absoluteDateTime(invitation.expiresAt);
}
</script>

<template>
    <Head :title="t('family.title')" />

    <h2 class="text-2xl font-semibold">{{ t('family.heading') }}</h2>
    <p class="mt-2 text-sm text-slate-700">{{ t('family.intro') }}</p>

    <!-- Betalarens vy -->
    <template v-if="props.view === 'payer'">
        <section class="mt-8 rounded border border-slate-200 bg-white p-4 md:p-6">
            <h3 class="text-lg font-semibold">{{ t('family.pool.heading') }}</h3>

            <p class="mt-2 text-sm">
                {{ props.pool.limitBytes === null
                    ? t('plan.of_unlimited', { used: props.pool.usedLabel })
                    : t('plan.of', { used: props.pool.usedLabel, limit: props.pool.limitLabel }) }}
            </p>

            <!-- Stapeln ritas bara mot ett tak som finns. Den yttre delen är
                 pottens fyllda andel, och inuti delar varje persons andel på
                 det använda utrymmet. -->
            <div
                v-if="props.limits.storage_bytes !== null && props.pool.percent !== null"
                class="mt-2 max-w-sm"
            >
                <div
                    class="h-2 w-full overflow-hidden rounded bg-slate-200"
                    role="img"
                    :aria-label="t('plan.storage_bar', { percent: props.pool.percent })"
                >
                    <div class="flex h-full" :style="{ width: `${props.pool.percent}%` }">
                        <div
                            v-for="(person, index) in props.pool.people"
                            :key="person.key"
                            :class="segmentClass(index)"
                            :style="{ width: `${person.sharePercent}%` }"
                        ></div>
                    </div>
                </div>

                <ul class="mt-3 flex flex-col gap-1 text-sm">
                    <li
                        v-for="(person, index) in props.pool.people"
                        :key="person.key"
                        class="flex flex-wrap items-center gap-2"
                    >
                        <span
                            class="inline-block h-2 w-2 shrink-0 rounded-full"
                            :class="segmentClass(index)"
                            aria-hidden="true"
                        ></span>
                        <span class="min-w-0 break-words">{{ person.name }}</span>
                        <span class="text-slate-600">{{ person.usedLabel }}</span>
                    </li>
                </ul>
            </div>
        </section>

        <section class="mt-8">
            <h3 class="text-lg font-semibold">{{ t('family.payer.members_heading') }}</h3>

            <p v-if="props.members.length === 0" class="mt-2 text-sm text-slate-700">
                {{ t('family.payer.members_empty') }}
            </p>

            <ul v-else class="mt-4 flex flex-col gap-3">
                <li
                    v-for="member in props.members"
                    :key="member.ulid"
                    class="rounded border border-slate-200 bg-white p-4"
                >
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0">
                            <p class="font-medium break-words">{{ member.name }}</p>
                            <p class="text-sm text-slate-600 break-all">{{ member.email }}</p>
                            <p class="mt-1 text-sm text-slate-700">
                                {{ t('family.payer.used', { used: member.usedLabel }) }}
                            </p>
                        </div>

                        <UiButton
                            variant="danger"
                            size="compact"
                            class="shrink-0"
                            @click="askRemove(member, $event)"
                        >
                            {{ t('family.payer.remove') }}
                        </UiButton>
                    </div>

                    <div class="mt-3 flex flex-col gap-1">
                        <label :for="`member-cap-${member.ulid}`" class="text-sm font-medium text-slate-800">
                            {{ t('family.cap.label') }}
                        </label>

                        <select
                            :id="`member-cap-${member.ulid}`"
                            :value="member.capBytes === null ? '' : String(member.capBytes)"
                            :disabled="capPending === member.ulid"
                            class="self-start rounded border border-slate-300 bg-white px-3 py-2"
                            @change="updateCap(member, $event)"
                        >
                            <option
                                v-for="option in props.capOptions"
                                :key="option.value === null ? 'none' : option.value"
                                :value="option.value === null ? '' : String(option.value)"
                            >
                                {{ option.label }}
                            </option>
                        </select>
                    </div>
                </li>
            </ul>

            <p v-if="actionError" role="alert" class="mt-2 text-sm text-danger">{{ actionError }}</p>
        </section>

        <section class="mt-8">
            <h3 class="text-lg font-semibold">{{ t('family.payer.invitations_heading') }}</h3>

            <p v-if="props.invitations.length === 0" class="mt-2 text-sm text-slate-700">
                {{ t('family.payer.invitations_empty') }}
            </p>

            <ul v-else class="mt-4 flex flex-col gap-3">
                <li
                    v-for="invitation in props.invitations"
                    :key="invitation.ulid"
                    class="flex flex-col gap-2 rounded border border-slate-200 bg-white p-4 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="min-w-0">
                        <p class="font-medium break-all">{{ invitation.email }}</p>
                        <p class="text-sm text-slate-600">
                            {{ t('family.payer.invitation_expires', { date: expiryLabel(invitation) }) }}
                        </p>
                    </div>

                    <UiButton
                        variant="secondary"
                        size="compact"
                        class="shrink-0"
                        :pending="revokingUlid === invitation.ulid"
                        @click="revokeInvitation(invitation)"
                    >
                        {{ revokingUlid === invitation.ulid
                            ? t('common.pending.default')
                            : t('family.payer.cancel_invitation') }}
                    </UiButton>
                </li>
            </ul>
        </section>

        <section v-if="canInvite" class="mt-8 rounded border border-slate-200 bg-white p-4 md:p-6">
            <h3 class="text-lg font-semibold">{{ t('family.payer.invite_heading') }}</h3>

            <form class="mt-4 flex flex-col gap-3" @submit.prevent="sendInvitation">
                <div class="flex flex-col gap-1">
                    <label for="family-invite-email" class="text-sm font-medium text-slate-800">
                        {{ t('family.payer.email_label') }}
                    </label>
                    <input
                        id="family-invite-email"
                        v-model="inviteForm.email"
                        type="email"
                        maxlength="255"
                        class="min-h-11 rounded border border-slate-300 px-3"
                    >
                    <p v-if="inviteForm.errors.email" role="alert" class="text-sm text-danger">
                        {{ inviteForm.errors.email }}
                    </p>
                </div>

                <div class="flex flex-col gap-1">
                    <label for="family-invite-cap" class="text-sm font-medium text-slate-800">
                        {{ t('family.cap.label') }}
                    </label>
                    <select
                        id="family-invite-cap"
                        v-model="inviteForm.storage_cap_bytes"
                        :disabled="inviteForm.processing"
                        class="self-start rounded border border-slate-300 bg-white px-3 py-2"
                    >
                        <option
                            v-for="option in props.capOptions"
                            :key="option.value === null ? 'none' : option.value"
                            :value="option.value === null ? '' : String(option.value)"
                        >
                            {{ option.label }}
                        </option>
                    </select>
                    <p v-if="inviteForm.errors.storage_cap_bytes" role="alert" class="text-sm text-danger">
                        {{ inviteForm.errors.storage_cap_bytes }}
                    </p>
                </div>

                <p v-if="inviteForm.errors.family" role="alert" class="text-sm text-danger">
                    {{ inviteForm.errors.family }}
                </p>

                <div>
                    <UiButton type="submit" :pending="inviteForm.processing">
                        {{ inviteForm.processing ? t('common.pending.default') : t('family.payer.invite_submit') }}
                    </UiButton>
                </div>

                <SentNotice v-if="sentTo" code="family-invitation-sent">
                    <p class="break-all text-sm text-slate-700">{{ sentTo }}</p>
                </SentNotice>
            </form>
        </section>

        <p v-else class="mt-8 text-sm text-slate-700">{{ t('family.payer.limit_reached') }}</p>

        <UiConfirmDialog
            :open="removeTarget !== null"
            :heading="removeTarget === null ? '' : t('family.payer.remove_heading', { name: removeTarget.name })"
            :body="t('family.payer.remove_body')"
            :confirm-label="t('family.payer.remove_confirm')"
            tone="danger"
            :pending="removePending"
            :trigger="removeTrigger"
            @confirm="confirmRemove"
            @cancel="cancelRemove"
        />
    </template>

    <!-- Medlemmens vy -->
    <template v-else-if="props.view === 'member'">
        <section class="mt-8 rounded border border-slate-200 bg-white p-4 md:p-6">
            <dl class="flex flex-col gap-4 text-sm">
                <div class="flex flex-col gap-1 md:flex-row md:gap-2">
                    <dt class="shrink-0 text-slate-600 md:w-40">{{ t('family.member.payer_label') }}</dt>
                    <dd class="break-words">{{ props.payer.name }}</dd>
                </div>

                <div>
                    <dt class="text-slate-600">{{ t('family.pool.heading') }}</dt>
                    <dd class="mt-1">
                        {{ props.pool.limitBytes === null
                            ? t('plan.of_unlimited', { used: props.pool.usedLabel })
                            : t('plan.of', { used: props.pool.usedLabel, limit: props.pool.limitLabel }) }}
                    </dd>

                    <div
                        v-if="props.limits.storage_bytes !== null && props.pool.percent !== null"
                        class="mt-2 h-2 w-full max-w-sm overflow-hidden rounded bg-slate-200"
                        role="img"
                        :aria-label="t('plan.storage_bar', { percent: props.pool.percent })"
                    >
                        <div class="h-full bg-slate-700" :style="{ width: `${props.pool.percent}%` }"></div>
                    </div>
                </div>

                <div v-if="props.cap" class="flex flex-col gap-1 md:flex-row md:gap-2">
                    <dt class="shrink-0 text-slate-600 md:w-40">{{ t('family.member.cap_label') }}</dt>
                    <dd>
                        {{ t('plan.of', { used: props.cap.usedLabel, limit: props.cap.label }) }}
                    </dd>
                </div>
            </dl>

            <div class="mt-6">
                <UiButton variant="danger" @click="askLeave($event)">
                    {{ t('family.member.leave') }}
                </UiButton>
            </div>
        </section>

        <UiConfirmDialog
            :open="leaveOpen"
            :heading="t('family.member.leave_heading')"
            :body="t('family.member.leave_body')"
            :confirm-label="t('family.member.leave_confirm')"
            tone="danger"
            :pending="leavePending"
            :trigger="leaveTrigger"
            @confirm="confirmLeave"
            @cancel="leaveOpen = false"
        />
    </template>

    <!-- Free och Pro: vad familjen är och länken till planvyn -->
    <section v-else class="mt-8 rounded border border-slate-200 bg-white p-4 md:p-6">
        <p class="text-sm text-slate-700">{{ t('family.none.explanation') }}</p>

        <UiButton href="/settings/plan" class="mt-4">
            {{ t('family.none.link') }}
        </UiButton>
    </section>
</template>
