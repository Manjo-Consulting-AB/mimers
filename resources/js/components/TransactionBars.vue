<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useFormat } from '../composables/useFormat.js';
import { useTranslations } from '../composables/useTranslations.js';
import { rankedRows, sharePercent } from './financeChart.js';

/*
 * Sorterade rader, störst först — ersätter ringen på Finances
 * ([[ADR-0131 Finances en valuta och en period]] § Diagrammen). Namn, belopp,
 * andel och stapel; staplarna är HTML och använder `bg-accent`.
 *
 * De åtta största visas och resten blir en rad *Other (n)*; *Show all* fäller
 * ut och *Show fewer* fäller ihop. Andelen är beloppet av valutans total, i
 * hela procent. Har någon rad ett negativt belopp (en återbetalning) ritas
 * inga andelar, och den raden har ett belopp men ingen stapel.
 *
 * `rowHref(key)` ger radens länk, eller null; utan den ritas namnen utan länk.
 */
const props = defineProps({
    /* Periodens total per valuta: `[{currency, amount, count}]`. */
    totals: { type: Array, required: true },
    /* `[{key: {ulid, name}, totals: [...]}]`. */
    groups: { type: Array, required: true },
    rowHref: { type: Function, default: null },
});

const { t } = useTranslations();
const { formatAmount } = useFormat();

const expanded = ref(false);

const charts = computed(() => props.totals
    .map((total) => {
        const ranked = rankedRows(props.groups, total.currency);
        const shown = expanded.value ? ranked.all : ranked.rows;
        const hasNegative = ranked.all.some((row) => row.amount < 0);
        const peak = Math.max(1, ...ranked.all.map((row) => row.amount));

        const present = (row, extra = {}) => {
            const percent = hasNegative ? null : sharePercent(row.amount, total.amount);

            return {
                ...row,
                ...extra,
                text: formatAmount(row.amount, total.currency),
                share: percent === null ? null : (percent === 0 ? t('finances.share_small') : t('finances.share', { percent })),
                width: row.amount > 0 ? Math.min(Math.max((row.amount / peak) * 100, 1), 100) : 0,
                href: extra.rest || props.rowHref === null ? null : props.rowHref(row.key),
            };
        };

        const rows = shown.map((row) => present(row));

        if (!expanded.value && ranked.rest !== null) {
            rows.push(present(
                { key: 'rest', name: t('finances.other_count', { count: ranked.rest.count }), amount: ranked.rest.amount },
                { rest: true },
            ));
        }

        return {
            currency: total.currency,
            collapsible: ranked.rest !== null,
            rows,
        };
    })
    .filter((chart) => chart.rows.length > 0));
</script>

<template>
    <div class="flex flex-col gap-6">
        <div v-for="chart in charts" :key="chart.currency" class="flex flex-col gap-2">
            <ul class="flex flex-col gap-1">
                <li v-for="row in chart.rows" :key="row.key">
                    <component
                        :is="row.href ? Link : 'div'"
                        v-bind="row.href ? { href: row.href } : {}"
                        class="flex min-h-11 flex-col justify-center gap-1 rounded-control"
                        :class="row.href ? 'outline-none hover:bg-surface-sunken focus-visible:ring-2 focus-visible:ring-focus' : ''"
                    >
                        <span class="flex items-baseline justify-between gap-4 text-body">
                            <span class="min-w-0 break-words text-ink">{{ row.name }}</span>
                            <span class="shrink-0 text-ink-subtle">
                                {{ row.text }}<template v-if="row.share !== null"> · {{ row.share }}</template>
                            </span>
                        </span>

                        <span class="block h-2 w-full" aria-hidden="true">
                            <span
                                v-if="row.width > 0"
                                class="block h-full rounded-pill bg-accent [print-color-adjust:exact]"
                                :style="{ width: `${row.width}%` }"
                            ></span>
                        </span>
                    </component>
                </li>
            </ul>

            <button
                v-if="chart.collapsible"
                type="button"
                class="inline-flex min-h-11 items-center self-start text-meta font-medium text-accent hover:underline print:hidden"
                :aria-expanded="expanded"
                @click="expanded = !expanded"
            >
                {{ expanded ? t('finances.show_fewer') : t('finances.show_all') }}
            </button>
        </div>
    </div>
</template>
