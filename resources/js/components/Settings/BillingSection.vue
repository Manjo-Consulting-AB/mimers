<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import UiButton from '../UiButton.vue';
import UiConfirmDialog from '../UiConfirmDialog.vue';
import { useTranslations } from '../../composables/useTranslations.js';

/*
 * Avsnittet *Billing* på plansidan, se [[ADR-0139 Betalningen genom Paddle]]
 * § Byten och avslut. Servern avgör vad som visas och formulerar datum; den
 * här filen räknar ingenting. Portalen öppnas av en POST som servern svarar
 * på med en omdirigering till Paddle — adressen passerar aldrig sidan.
 */
const props = defineProps({
    /* `{portal, state, planCode, dateLabel, canChange, downgradeHint}`. */
    billing: { type: Object, required: true },

    /* Det valda kontots ULID. */
    accountUlid: { type: String, required: true },
});

const { t } = useTranslations();

const open = ref(false);
const pending = ref(false);
const failed = ref(false);
const preview = ref(null);

function xsrfToken() {
    const cookie = document.cookie.split('; ').find((part) => part.startsWith('XSRF-TOKEN='));

    return cookie === undefined ? '' : decodeURIComponent(cookie.slice('XSRF-TOKEN='.length));
}

async function post(path) {
    const response = await fetch(path, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: JSON.stringify({ account: props.accountUlid }),
    });
    const body = await response.json().catch(() => null);

    return { ok: response.ok, body };
}

function openPortal() {
    router.post('/settings/plan/portal', { account: props.accountUlid }, {
        onStart: () => { pending.value = true; },
        onFinish: () => { pending.value = false; },
    });
}

async function startChange() {
    failed.value = false;
    pending.value = true;

    try {
        const { ok, body } = await post('/settings/plan/change/preview');

        if (ok) {
            preview.value = body;
            open.value = true;
        }
    } finally {
        pending.value = false;
    }
}

async function confirmChange() {
    pending.value = true;

    try {
        const { ok } = await post('/settings/plan/change');

        open.value = false;
        failed.value = !ok;

        if (ok) {
            router.reload({
                onStart: () => { pending.value = true; },
                onFinish: () => { pending.value = false; },
            });
        }
    } finally {
        pending.value = false;
    }
}
</script>

<template>
    <section class="mt-8 rounded border border-slate-200 bg-white p-4 md:p-6">
        <p v-if="props.billing.state" class="text-sm text-slate-800">
            {{ t(`plan.billing.${props.billing.state}`, {
                date: props.billing.dateLabel,
                plan: t(`plan.names.${props.billing.planCode}`),
            }) }}
        </p>

        <p v-if="props.billing.downgradeHint" class="mt-2 text-sm text-slate-700">
            {{ t('plan.billing.downgrade_hint') }}
        </p>

        <p v-if="failed" role="alert" class="mt-3 text-sm text-red-700">{{ t('plan.billing.change_failed') }}</p>

        <div class="mt-4 flex flex-col gap-3 md:flex-row md:items-center">
            <UiButton v-if="props.billing.portal" type="button" variant="secondary" :disabled="pending" @click="openPortal">
                {{ t('plan.billing.manage') }}
            </UiButton>
            <UiButton
                v-if="props.billing.canChange"
                type="button"
                :disabled="pending"
                @click="startChange"
            >
                {{ t('plan.billing.change') }}
            </UiButton>
        </div>
        <p v-if="props.billing.portal" class="mt-2 text-sm text-slate-600">{{ t('plan.billing.manage_hint') }}</p>

        <UiConfirmDialog
            :open="open"
            :heading="t('plan.billing.change')"
            :body="preview ? t('plan.billing.change_body', preview) : ''"
            :confirm-label="t('plan.billing.change')"
            :pending="pending"
            @confirm="confirmChange"
            @cancel="open = false"
        />
    </section>
</template>
