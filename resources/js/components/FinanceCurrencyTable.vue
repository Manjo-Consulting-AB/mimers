<script setup>
import { useFormat } from '../composables/useFormat.js';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * *By currency* (ADR-0131): en rad per valuta ur samma underlag som
 * brickorna. Ingenting räknas om mellan valutor och ingen summarad ritas.
 * Anroparen ritar tabellen bara med fler än en valuta.
 */
defineProps({
    /* Underlaget: `[{currency, amount, income?, net?}]`. */
    totals: { type: Array, required: true },
});

const { t } = useTranslations();
const { formatAmount } = useFormat();
</script>

<template>
    <section class="mt-6">
        <h2 class="text-title font-semibold text-ink">{{ t('container.costs.by_currency') }}</h2>

        <table class="mt-2 w-full table-fixed border-collapse text-left">
            <thead>
                <tr class="border-b border-border">
                    <th scope="col" class="py-2 pr-4 text-meta font-medium text-ink-subtle">{{ t('container.costs.currency') }}</th>
                    <th scope="col" class="py-2 pr-4 text-right text-meta font-medium text-ink-subtle">{{ t('container.costs.stat_expenses') }}</th>
                    <th scope="col" class="py-2 pr-4 text-right text-meta font-medium text-ink-subtle">{{ t('container.costs.stat_income') }}</th>
                    <th scope="col" class="py-2 text-right text-meta font-medium text-ink-subtle">{{ t('container.costs.stat_net') }}</th>
                </tr>
            </thead>

            <tbody>
                <tr v-for="total in totals" :key="total.currency" class="border-b border-border">
                    <th scope="row" class="py-1 pr-4 text-body font-normal text-ink">{{ total.currency }}</th>
                    <td class="break-words py-1 pr-4 text-right text-body text-ink">{{ formatAmount(total.amount, total.currency) }}</td>
                    <td class="break-words py-1 pr-4 text-right text-body text-ink">{{ formatAmount(total.income ?? 0, total.currency) }}</td>
                    <td class="break-words py-1 text-right text-body text-ink">{{ formatAmount(total.net ?? 0, total.currency) }}</td>
                </tr>
            </tbody>
        </table>
    </section>
</template>
