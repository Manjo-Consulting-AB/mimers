<script setup>
import { computed } from 'vue';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Verktygsradens egna kontroller på Finances (ADR-0131 § En valuta i
 * taget): valutaväljaren, bara med fler än en valuta, och *Add cost*, bara
 * när anroparen har något item att skriva på. Perioden ägs av
 * TransactionFilterBar, som ritar den här komponenten i sin `slot`.
 *
 * Valet är webbläsarens och går aldrig till servern.
 */
const props = defineProps({
    /* Valutorna i underlaget, i den ordning de ska listas. */
    currencies: { type: Array, required: true },
    /* Vald valuta. */
    modelValue: { type: String, default: null },
    /* Ritar *Add cost*. */
    canAdd: { type: Boolean, default: false },
});

defineEmits(['update:modelValue', 'add']);

const { t } = useTranslations();

const showCurrency = computed(() => props.currencies.length > 1);
</script>

<template>
    <label v-if="showCurrency" for="finance-currency" class="flex flex-col gap-1 text-meta font-medium text-ink">
        {{ t('container.costs.currency') }}
        <select
            id="finance-currency"
            :value="modelValue"
            class="min-h-11 rounded-control border border-border bg-surface px-3 font-normal text-ink"
            @change="$emit('update:modelValue', $event.target.value)"
        >
            <option v-for="currency in currencies" :key="currency" :value="currency">{{ currency }}</option>
        </select>
    </label>

    <button
        v-if="canAdd"
        type="button"
        class="inline-flex min-h-11 items-center justify-center rounded-control bg-accent px-4 font-medium text-ink-on-accent outline-none focus-visible:ring-2 focus-visible:ring-focus"
        @click="$emit('add')"
    >
        {{ t('container.costs.add') }}
    </button>
</template>
