<script setup>
import { computed, onMounted, onUnmounted } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import ExportRow from './ExportRow.vue';
import { isOpenExport } from './exportPresentation.js';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Kontoexporten på profilen, se issue 1702 och [[ADR-0098 Kontoexporten]].
 *
 * Avsnittet har tre delar: vad filen innehåller, knappen som beställer den och
 * listan över personens egna kontoexporter. Raderna ritas av ExportRow, samma
 * komponent som containerns exportsida (issue 1932); den bär status, datum,
 * storlek, tillgänglighet och nedladdning, och raderar mot den `delete-url`
 * avsnittet skickar — `/settings/account-exports/{ulid}`.
 *
 * Väntan hanteras som på containerns exportsida: så länge en rad är `pending`
 * eller `running` laddas bara `accountExports`-propen om, med en timer som
 * armar om sig efter varje svar och slutar när raden är klar. Knappen är
 * stängd medan en rad packas — servern svarar annars
 * `account_export.in_progress` (409), som på webben är ett formulärfel på
 * nyckeln `export`.
 *
 * Layouten är en kolumn med radbrytande element, så den ryms på 375 px utan
 * vågrät rullning.
 */
const props = defineProps({
    /* Personens kontoexporter, nyast först, ur App\Http\Resources\ExportResource. */
    exports: { type: Array, required: true },
});

const { t } = useTranslations();
const page = usePage();

const POLL_INTERVAL_MS = 3000;

const form = useForm({});

const hasOpenRow = computed(() => props.exports.some(isOpenExport));

function request() {
    form.post('/settings/account-export', {
        preserveScroll: true,
        onFinish: schedulePoll,
    });
}

let timer = null;
let stopped = false;

function clearPoll() {
    if (timer !== null) {
        clearTimeout(timer);
        timer = null;
    }
}

function schedulePoll() {
    clearPoll();

    if (stopped || ! hasOpenRow.value) {
        return;
    }

    timer = setTimeout(reloadExports, POLL_INTERVAL_MS);
}

function reloadExports() {
    timer = null;

    router.reload({ only: ['accountExports'], onFinish: schedulePoll });
}

onMounted(schedulePoll);

onUnmounted(() => {
    stopped = true;
    clearPoll();
});

const errorText = computed(() => page.props.errors?.export ?? null);
</script>

<template>
    <section class="mt-8 flex max-w-lg flex-col gap-4" aria-labelledby="account-export-heading">
        <h3 id="account-export-heading" class="text-lg font-semibold">{{ t('settings.profile.account_export.heading') }}</h3>

        <p class="text-sm text-slate-700">{{ t('settings.profile.account_export.intro') }}</p>

        <p
            v-if="errorText"
            role="alert"
            class="rounded border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900"
        >
            {{ errorText }}
        </p>

        <form class="flex flex-col gap-2" @submit.prevent="request">
            <button
                type="submit"
                :disabled="form.processing || hasOpenRow"
                class="self-start inline-flex min-h-11 items-center rounded bg-blue-700 px-4 font-medium text-white disabled:opacity-50"
            >
                {{ form.processing ? t('common.pending.export') : t('settings.profile.account_export.create') }}
            </button>

            <p class="text-sm text-slate-600">{{ t('settings.profile.account_export.retention') }}</p>
        </form>

        <div>
            <h4 class="text-base font-semibold">{{ t('settings.profile.account_export.list_heading') }}</h4>

            <p v-if="exports.length === 0" class="mt-2 text-sm text-slate-600">
                {{ t('settings.profile.account_export.empty') }}
            </p>

            <ul v-else class="mt-2 flex flex-col gap-2">
                <ExportRow
                    v-for="row in exports"
                    :key="row.ulid"
                    :row="row"
                    :delete-url="`/settings/account-exports/${row.ulid}`"
                />
            </ul>
        </div>
    </section>
</template>
