<script setup>
import { computed, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Svaret där man klickade, se issue 2589 och [[ADR-0042 Designsystemet]]
 * § Tillägg 2026-12-20. Ritas bara när flashkoden är just `code`; meningen är
 * densamma som bannern hade (`flash.{code}`). Koden står i FLASH_IN_PLACE i
 * FlashMessage, så att den inte ritas två gånger. Slotten bär en handling
 * under texten. `focus()` flyttar fokus hit för ytor som byter formuläret mot
 * svaret.
 */
const props = defineProps({
    code: { type: String, required: true },
});

const { t } = useTranslations();

const root = ref(null);

const visible = computed(() => usePage().props.flash.status === props.code);

function focus() {
    root.value?.focus();
}

defineExpose({ focus });
</script>

<template>
    <div
        v-if="visible"
        ref="root"
        role="status"
        tabindex="-1"
        class="flex max-w-sm flex-col items-start gap-3 rounded border border-border bg-accent-soft px-4 py-3 text-body text-ink outline-none focus-visible:ring-2 focus-visible:ring-focus"
    >
        <p>{{ t(`flash.${code}`) }}</p>

        <slot />
    </div>
</template>
