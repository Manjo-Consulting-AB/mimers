<script setup>
import { computed } from 'vue';
import { useFormat } from '../composables/useFormat.js';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Brickorna på Finances, en valuta i taget (ADR-0131). Sidan räknar
 * ingenting: talen är serverns, och valutan är den anroparen valt.
 *
 * Med rapport ges `comparison` (en lista, tom vid en öppen period) och
 * brickorna är *Expenses*, *Income*, *Net* och *Expenses vs. previous
 * period*. Utan rapport ges `yearTotals` och `heading`, och brickorna är de
 * fasta talen plus *Expenses this year*. *Income* och *Net* ritas bara när
 * valutan har intäkter.
 *
 * Rutnätet har lika breda kolumner, två på smal skärm och fyra från `lg:`,
 * och talet får brytas men rinner aldrig ut ur brickan.
 */
const props = defineProps({
    /* Underlaget: `[{currency, amount, income?, net?}]`. */
    totals: { type: Array, required: true },
    currency: { type: String, default: null },
    /* Rapportens jämförelse, eller null utan rapport. */
    comparison: { type: Array, default: null },
    /* *This year* per valuta, eller null med rapport. */
    yearTotals: { type: Array, default: null },
    year: { type: Number, default: null },
    /* Rubrik över brickorna (*All time*), eller null. */
    heading: { type: String, default: null },
});

const { t } = useTranslations();
const { formatAmount } = useFormat();

const row = computed(() => props.totals.find((total) => total.currency === props.currency) ?? null);
const hasIncome = computed(() => (row.value?.income ?? 0) !== 0);

const compared = computed(() => (
    props.comparison?.find((entry) => entry.currency === props.currency) ?? null
));

const yearRow = computed(() => props.yearTotals?.find((entry) => entry.currency === props.currency) ?? null);

/* Procenten bär sitt tecken: +12 % och −4 % är samma mening med olika tal. */
const signedPercent = (percent) => `${percent > 0 ? '+' : ''}${percent}`;
</script>

<template>
    <section v-if="row !== null" class="mt-6">
        <h2 v-if="heading" class="mb-2 text-title font-semibold text-ink">{{ heading }}</h2>

        <!-- Beloppet står på en rad (M184): en kolumn och mindre text på smala
             skärmar, aldrig ett brutet tal. -->
        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="min-w-0 rounded-card border border-border bg-surface px-4 py-3">
                <dd class="break-words text-title max-sm:whitespace-nowrap font-semibold text-ink sm:text-heading">{{ formatAmount(row.amount, row.currency) }}</dd>
                <dt class="text-meta text-ink-subtle">{{ t('container.costs.stat_expenses') }}</dt>
            </div>

            <template v-if="hasIncome">
                <div class="min-w-0 rounded-card border border-border bg-surface px-4 py-3">
                    <dd class="break-words text-title max-sm:whitespace-nowrap font-semibold text-ink sm:text-heading">{{ formatAmount(row.income ?? 0, row.currency) }}</dd>
                    <dt class="text-meta text-ink-subtle">{{ t('container.costs.stat_income') }}</dt>
                </div>

                <div class="min-w-0 rounded-card border border-border bg-surface px-4 py-3">
                    <dd class="break-words text-title max-sm:whitespace-nowrap font-semibold text-ink sm:text-heading">{{ formatAmount(row.net ?? 0, row.currency) }}</dd>
                    <dt class="text-meta text-ink-subtle">{{ t('container.costs.stat_net') }}</dt>
                </div>
            </template>

            <div
                v-if="comparison !== null && compared !== null"
                class="min-w-0 rounded-card border border-border bg-surface px-4 py-3"
            >
                <dd v-if="compared.percent !== null" class="break-words text-title max-sm:whitespace-nowrap font-semibold text-ink sm:text-heading">
                    {{ t('container.costs.comparison_percent', { percent: signedPercent(compared.percent) }) }}
                </dd>
                <dd v-else class="break-words text-title max-sm:whitespace-nowrap font-semibold text-ink sm:text-heading">&ndash;</dd>

                <dt class="text-meta text-ink-subtle">{{ t('container.costs.stat_vs_previous') }}</dt>

                <p v-if="compared.percent === null" class="text-meta text-ink-muted">
                    {{ t('container.costs.nothing_to_compare') }}
                </p>
            </div>

            <div
                v-if="yearTotals !== null"
                class="min-w-0 rounded-card border border-border bg-surface px-4 py-3"
            >
                <dd class="break-words text-title max-sm:whitespace-nowrap font-semibold text-ink sm:text-heading">{{ formatAmount(yearRow?.amount ?? 0, row.currency) }}</dd>
                <dt class="text-meta text-ink-subtle">{{ t('container.costs.stat_expenses_this_year', { year }) }}</dt>
            </div>
        </dl>
    </section>
</template>
