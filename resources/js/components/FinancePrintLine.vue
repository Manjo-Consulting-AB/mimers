<script setup>
import { computed } from 'vue';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Perioden och valutan som en textrad som bara syns på papper. Kontrollerna
 * som väljer dem är `print:hidden`; utan raden vet den som läser utskriften
 * inte vilket spann talen gäller. Utan rapport är perioden *All time*.
 */
const props = defineProps({
    /* Rapportens filter ({ range, from, to }) eller null utan rapport. */
    filter: { type: Object, default: null },
    currency: { type: String, default: '' },
});

const { t } = useTranslations();

const period = computed(() => {
    if (props.filter === null) {
        return t('container.costs.period_all');
    }

    const range = props.filter.range ?? '12m';

    if (range === 'custom' || (props.filter.from && ! props.filter.range)) {
        const from = props.filter.from ?? '';
        const to = props.filter.to ?? '';

        return `${from} – ${to}`.trim();
    }

    return t({
        month: 'container.costs.period_month',
        year: 'container.costs.period_year',
        all: 'container.costs.period_all',
    }[range] ?? 'container.costs.period_12m');
});
</script>

<template>
    <p class="mt-4 hidden text-body text-ink print:block">{{ period }} · {{ currency }}</p>
</template>
