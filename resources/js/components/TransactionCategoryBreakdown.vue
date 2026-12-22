<script setup>
import { computed } from 'vue';
import { useFormat } from '../composables/useFormat.js';
import { useTranslations } from '../composables/useTranslations.js';
import { categoryRows } from './financeChart.js';

/*
 * Kostnader per kategori — se [[ADR-0131 Finances en valuta och en period]]
 * § Diagrammen och [[ADR-0040 Underträdets summor]].
 *
 * **Raderna överlappar.** Motorn rullar upp kategorin över underträdet: en
 * kostnad räknas i sin egen kategori OCH i varje förfader. Därför visas ingen
 * procent — en andel av totalen per rad hade påstått en partition som inte
 * finns. Stapeln är relativ till den största raden.
 *
 * Varje rad har namnet till vänster, beloppet till höger och stapeln under,
 * som HTML. Underkategorier dras in ett steg per nivå (högst tre) under sin
 * förälder, med en svagare stapel. Trädet byggs i `categoryRows()`.
 *
 * **Komponenten räknar ingenting** utöver stapellängden. Rader utan belopp i
 * valutan ritas inte. Rader på items utan kategori kommer med `key: null` och
 * ritas som *Other*. En negativ rad har ett belopp men ingen stapel.
 *
 * **En graf per valuta, och aldrig ett tal över två.**
 */
const props = defineProps({
    /* Periodens total per valuta: `[{currency, amount, count}]`. */
    totals: { type: Array, required: true },
    /* Periodens nedbrytning: `[{key: {ulid, name, parent}|null, totals: [...]}]`. */
    groups: { type: Array, required: true },
});

const { t } = useTranslations();
const { formatAmount } = useFormat();

const INDENT = ['', 'pl-4', 'pl-8', 'pl-12'];

const charts = computed(() => props.totals
    .map((total) => {
        const rows = categoryRows(props.groups, total.currency);
        const peak = Math.max(1, ...rows.map((row) => row.amount));

        return {
            currency: total.currency,
            nested: rows.some((row) => row.level > 0),
            rows: rows.map((row) => ({
                ...row,
                name: row.name ?? t('container.costs.other'),
                text: formatAmount(row.amount, total.currency),
                indent: INDENT[row.level],
                width: row.amount > 0 ? Math.max((row.amount / peak) * 100, 1) : 0,
            })),
        };
    })
    .filter((chart) => chart.rows.length > 0));
</script>

<template>
    <div class="flex flex-col gap-6">
        <div v-for="chart in charts" :key="chart.currency" class="flex flex-col gap-2">
            <p class="text-meta font-medium text-ink-subtle">{{ chart.currency }}</p>

            <p v-if="chart.nested" class="text-meta text-ink-muted">{{ t('finances.category_includes') }}</p>

            <ul class="flex flex-col gap-3">
                <li v-for="row in chart.rows" :key="row.key" :class="row.indent">
                    <div class="flex items-baseline justify-between gap-4 text-body">
                        <span class="min-w-0 break-words text-ink">{{ row.name }}</span>
                        <span class="shrink-0 text-ink-subtle">{{ row.text }}</span>
                    </div>

                    <div class="mt-1 h-2 w-full" aria-hidden="true">
                        <div
                            v-if="row.width > 0"
                            class="h-full rounded-pill bg-accent [print-color-adjust:exact]"
                            :class="row.level > 0 ? 'opacity-50' : ''"
                            :style="{ width: `${row.width}%` }"
                        ></div>
                    </div>
                </li>
            </ul>
        </div>
    </div>
</template>
