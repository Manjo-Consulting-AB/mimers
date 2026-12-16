<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import HistoryRow from './HistoryRow.vue';
import UiCard from './UiCard.vue';
import UiEmptyState from './UiEmptyState.vue';
import UiIcon from './UiIcon.vue';
import { useFitRows } from '../composables/useFitRows.js';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Aktivitetspanelen på containerns översikt (issue 172 ·
 * [[ADR-0126 Översiktens fria rutnät]] § 6).
 *
 * Raden är `HistoryRow` och ber INTE om containerraden: raderna står inuti sin
 * container här (issue 126). Det tomma läget är historikflikens eget ord.
 *
 * Panelen är sin egen komponent för att `ref="box"` ska vara ett element: en
 * sträng-ref inne i sidans `v-for` blir en array i Vue 3.
 */
const props = defineProps({
    /* Kortet fyller panelens ruta i rutnätet (ADR-0126 § 6). */
    fill: { type: Boolean, default: false },
    /* Containerns händelser, nyast först. */
    events: { type: Array, required: true },
    containerUlid: { type: String, required: true },
    /* Antalet rader under `lg:`, där panelen saknar fast höjd (ADR-0126 § 6). */
    stackLimit: { type: Number, default: null },
});

const { t } = useTranslations();

const box = ref(null);
const { shown } = useFitRows(box, computed(() => props.fill), computed(() => props.stackLimit));

const activityUrl = computed(() => `/containers/${props.containerUlid}/history`);
</script>

<template>
    <UiCard :fill="props.fill">
        <template #heading>
            <UiIcon name="history" />
            {{ t('container.overview.activity') }}
        </template>

        <UiEmptyState v-if="props.events.length === 0">
            {{ t('audit.history.empty') }}
        </UiEmptyState>

        <div v-else ref="box" class="@container min-h-0 flex-1 overflow-hidden">
            <ul class="flex flex-col divide-y divide-slate-200">
                <HistoryRow
                    v-for="(event, index) in props.events"
                    v-show="shown === null || index < shown"
                    :key="event.ulid"
                    :row="event"
                />
            </ul>
        </div>

        <Link
            v-if="shown !== null && props.events.length > shown"
            :href="activityUrl"
            class="inline-flex min-h-11 shrink-0 items-center text-accent hover:underline"
        >
            {{ t('container.overview.more', { count: props.events.length - shown }) }}
        </Link>
    </UiCard>
</template>
