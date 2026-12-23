<script setup>
import { computed, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import SentNotice from '../SentNotice.vue';
import UiButton from '../UiButton.vue';
import UiConfirmDialog from '../UiConfirmDialog.vue';
import { useRelativeDate } from '../../composables/useRelativeDate.js';
import { useTranslations } from '../../composables/useTranslations.js';

/*
 * Familjeavsnittet på plansidan, se issue 862, [[ADR-0135 Inställningarnas
 * indelning]] § 2 och [[ADR-0128 Pro+ Familj]]. Innehållet bodde förut på
 * sidan Settings/Family.vue (M177 · issue 796).
 *
 * **Tre lägen, valda av servern** (App\Actions\Family\ReadFamilyView).
 * `payer` visar betalarens medlemmar, inbjudningar och den gemensamma
 * potten; `member` visar medlemmens eget tak och *Leave the family* — den
 * delade lagringen står redan under *Usage and limits*; `none` visar bara
 * vad familjen är.
 *
 * **Inga tal står i den här filen.** Taket (`limits.family_members`), pottens
 * gräns, takvalen (`capOptions`) och de färdigformaterade bytena kommer från
 * servern. Vyn ritar bara vad den får, och räknar ingenting själv.
 *
 * **Val sparas direkt, text med en knapp** (Tonys regel 2026-11-14, #1245).
 * Taket är ett val som skickar PATCH direkt; inbjudan är ett formulär med
 * *Send invitation*. Radera och lämna frågar först i `UiConfirmDialog`.
 */
const props = defineProps({
    /*
     * Underlaget: `{view, limits, pool, members, invitations, capOptions,
     * payer, cap}`. `view` är `payer`, `member` eller `none`; resten finns
     * bara i de lägen där de behövs.
     */
    family: { type: Object, required: true },
});

const view = computed(() => props.family.view);
const limits = computed(() => props.family.limits);
const pool = computed(() => props.family.pool ?? null);
const members = computed(() => props.family.members ?? []);
const invitations = computed(() => props.family.invitations ?? []);
const capOptions = computed(() => props.family.capOptions ?? []);
const cap = computed(() => props.family.cap ?? null);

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
    () => members.value.length + invitations.value.length < limits.value.family_members,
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
    <section id="family" class="mt-8">
        <h3 class="text-lg font-semibold">{{ t('family.heading') }}</h3>

        <p v-if="view === 'none'" class="mt-2 text-sm text-slate-700">{{ t('family.none.explanation') }}</p>
        <p v-else-if="view === 'payer'" class="mt-2 text-sm text-slate-700">{{ t('family.intro') }}</p>

    <!-- Betalarens vy -->
    <template v-if="view === 'payer'">
        <div class="mt-6 rounded border border-slate-200 bg-white p-4 md:p-6">
            <h4 class="text-base font-semibold">{{ t('family.pool.heading') }}</h4>

            <p class="mt-2 text-sm">
                {{ pool.limitBytes === null
                    ? t('plan.of_unlimited', { used: pool.usedLabel })
                    : t('plan.of', { used: pool.usedLabel, limit: pool.limitLabel }) }}
            </p>

            <!-- Stapeln ritas bara mot ett tak som finns. Den yttre delen är
                 pottens fyllda andel, och inuti delar varje persons andel på
                 det använda utrymmet. -->
            <div
                v-if="limits.storage_bytes !== null && pool.percent !== null"
                class="mt-2 max-w-sm"
            >
                <div
                    class="h-2 w-full overflow-hidden rounded bg-slate-200"
                    role="img"
                    :aria-label="t('plan.storage_bar', { percent: pool.percent })"
                >
                    <div class="flex h-full" :style="{ width: `${pool.percent}%` }">
                        <div
                            v-for="(person, index) in pool.people"
                            :key="person.key"
                            :class="segmentClass(index)"
                            :style="{ width: `${person.sharePercent}%` }"
                        ></div>
                    </div>
                </div>

                <ul class="mt-3 flex flex-col gap-1 text-sm">
                    <li
                        v-for="(person, index) in pool.people"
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
        </div>

        <div class="mt-6">
            <h4 class="text-base font-semibold">{{ t('family.payer.members_heading') }}</h4>

            <p v-if="members.length === 0" class="mt-2 text-sm text-slate-700">
                {{ t('family.payer.members_empty') }}
            </p>

            <ul v-else class="mt-4 flex flex-col gap-3">
                <li
                    v-for="member in members"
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
                                v-for="option in capOptions"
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
        </div>

        <div class="mt-6">
            <h4 class="text-base font-semibold">{{ t('family.payer.invitations_heading') }}</h4>

            <p v-if="invitations.length === 0" class="mt-2 text-sm text-slate-700">
                {{ t('family.payer.invitations_empty') }}
            </p>

            <ul v-else class="mt-4 flex flex-col gap-3">
                <li
                    v-for="invitation in invitations"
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
        </div>

        <div v-if="canInvite" class="mt-6 rounded border border-slate-200 bg-white p-4 md:p-6">
            <h4 class="text-base font-semibold">{{ t('family.payer.invite_heading') }}</h4>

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
                            v-for="option in capOptions"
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
        </div>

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

    <!-- Medlemmens vy: den delade lagringen står redan under Usage and
         limits och upprepas inte. -->
    <template v-else-if="view === 'member'">
        <div class="mt-4 rounded border border-slate-200 bg-white p-4 md:p-6">
            <p v-if="cap" class="text-sm">
                <span class="text-slate-600">{{ t('family.member.cap_label') }}</span>
                {{ t('plan.of', { used: cap.usedLabel, limit: cap.label }) }}
            </p>

            <div :class="cap ? 'mt-6' : ''">
                <UiButton variant="danger" @click="askLeave($event)">
                    {{ t('family.member.leave') }}
                </UiButton>
            </div>
        </div>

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
    </section>
</template>
