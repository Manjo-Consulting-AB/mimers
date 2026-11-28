<script setup>
import { computed } from 'vue';
import { useTranslations } from '../composables/useTranslations.js';

// Märket: symbolen följd av namnet. Texten är det skärmläsaren läser, så
// bilden är dekorativ. `light` = vitt M för mörka ytor, `dark` = mörkt M.
const props = defineProps({
    tone: { type: String, default: 'dark', validator: (v) => ['light', 'dark'].includes(v) },
});

const { t } = useTranslations();
const src = computed(() => `/images/brand/mimers-symbol-${props.tone}.svg`);
</script>

<template>
    <span class="inline-flex items-center gap-2">
        <img :src="src" alt="" aria-hidden="true" class="h-[1.2em] w-auto" />
        <span>{{ t('common.brand') }}</span>
    </span>
</template>
