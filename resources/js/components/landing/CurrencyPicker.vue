<script setup>
import { useTranslations } from '../../composables/useTranslations.js';

/*
 * Valutaväljaren ovanför prisposterna, se [[ADR-0141 Priser i kronor och
 * dollar]] § Utformat av Claude 5. Den valda knappen bär `aria-pressed`, fet
 * och understruken text och en mörkare ram, så att valet inte bara syns på
 * färgen.
 */
defineProps({
    currencies: { type: Array, required: true },
    selected: { type: String, required: true },
});

const emit = defineEmits(['select']);
const { t } = useTranslations();
</script>

<template>
    <div role="group" :aria-label="t('pricing.currency')" class="flex flex-wrap justify-center gap-2">
        <button
            v-for="code in currencies"
            :key="code"
            type="button"
            :aria-pressed="code === selected"
            class="inline-flex min-h-11 min-w-16 items-center justify-center rounded-control border-2 px-3 text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
            :class="code === selected ? 'border-ink bg-surface font-semibold underline underline-offset-4' : 'border-border'"
            @click="emit('select', code)"
        >
            {{ code }}
        </button>
    </div>
</template>
