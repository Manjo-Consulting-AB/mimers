<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import ItemLinkSuggestions from './ItemLinkSuggestions.vue';
import { useItemLinkInput } from '../composables/useItemLinkInput.js';

/*
 * Textrutan, se issue 98 och [[ADR-0042 Designsystemet]] § Beslut.
 *
 * Samma kontrakt som UiInput: etiketten, felet och `aria-describedby` ägs av
 * FormField (issue 51 § Beslut 9), ingen validering bor här, och `rows`
 * bestämmer höjden — `description` och `notes` är TEXT utan längdregel, så
 * det finns ingen `maxlength` att sätta och ingen gräns att rita.
 *
 * **`itemLinks` bär `[[`-listan** (M134 · issue 2188, [[ADR-0120 Länkar
 * mellan items i fler fält]] § 3). Satt prop ritar fältet i en `relative`-
 * förälder med `ItemLinkSuggestions` under sig, och sökordet, frågan och
 * tangentbordet kommer ur `useItemLinkInput` — samma del som anteckningen
 * använder. Utan prop ritas fältet ensamt, precis som förut.
 *
 * Fokusringen är `--color-focus` och får aldrig tas bort; skälet står i
 * FormField och UiButton. Den är `focus-visible:`, som på knappen och de tre
 * andra kontrollerna.
 */
const props = defineProps({
    id: { type: String, required: true },
    describedBy: { type: String, default: null },
    modelValue: { type: String, default: '' },
    rows: { type: [String, Number], default: 4 },
    disabled: { type: Boolean, default: false },
    itemLinks: { type: Boolean, default: false },
});

// Anroparens attribut hör till fältet, inte till omslaget. Med `itemLinks`
// är rotelementet en `div`, och utan det här hamnar `required`, `maxlength`,
// `placeholder`, `class` och `@blur` på den i stället för på `<textarea>`.
defineOptions({ inheritAttrs: false });

const emit = defineEmits(['update:modelValue']);

const value = computed({
    get: () => props.modelValue,
    set: (varde) => emit('update:modelValue', varde),
});

const field = ref(null);

const {
    suggestions,
    suggestionOpen,
    suggestionIndex,
    term,
    refreshSuggestions,
    closeSuggestions,
    chooseSuggestion,
    onFieldKeyup,
    onFieldClick,
    onFieldKeydown,
    dispose,
} = useItemLinkInput({
    field,
    enabled: () => props.itemLinks,
    onInsert: (next) => {
        value.value = next;
    },
});

onBeforeUnmount(dispose);
</script>

<template>
    <div v-if="itemLinks" class="relative flex flex-col">
        <textarea
            v-bind="$attrs"
            :id="id"
            ref="field"
            v-model="value"
            :rows="rows"
            :aria-describedby="describedBy"
            :disabled="disabled"
            class="rounded-control border border-border bg-surface px-3 py-2 text-body text-ink outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2 disabled:bg-surface-sunken"
            @input="refreshSuggestions"
            @blur="closeSuggestions"
            @click="onFieldClick"
            @keyup="onFieldKeyup"
            @keydown="onFieldKeydown"
        />

        <ItemLinkSuggestions
            v-if="suggestionOpen"
            :items="suggestions"
            :active-index="suggestionIndex"
            :term="term"
            @activate="suggestionIndex = $event"
            @select="chooseSuggestion"
        />
    </div>

    <textarea
        v-else
        v-bind="$attrs"
        :id="id"
        v-model="value"
        :rows="rows"
        :aria-describedby="describedBy"
        :disabled="disabled"
        class="rounded-control border border-border bg-surface px-3 py-2 text-body text-ink outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2 disabled:bg-surface-sunken"
    />
</template>
