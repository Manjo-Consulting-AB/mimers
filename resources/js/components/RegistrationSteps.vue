<script setup>
import { useTranslations } from '../composables/useTranslations.js';

/*
 * M190 · [[ADR-0137 Vägen in]] § 1. Registreringens tre steg överst på
 * sidorna: konto, mejl, första saken. Det aktuella steget bär
 * `aria-current="step"`. På en smal skärm syns bara det aktuella stegets ord;
 * de andra finns kvar för skärmläsare (`max-sm:sr-only`).
 */
defineProps({
    current: { type: String, required: true },
});

const { t } = useTranslations();
const steps = ['account', 'email', 'first'];
</script>

<template>
    <ol :aria-label="t('auth.steps.label')" class="mb-6 flex items-center gap-3 text-body text-ink-muted">
        <li
            v-for="(step, i) in steps"
            :key="step"
            :aria-current="step === current ? 'step' : undefined"
            class="flex items-center gap-2"
            :class="step === current ? 'font-medium text-ink' : ''"
        >
            <span
                class="inline-flex size-6 items-center justify-center rounded-full border border-border text-sm"
                aria-hidden="true"
            >{{ i + 1 }}</span>
            <span :class="step === current ? '' : 'max-sm:sr-only'">{{ t('auth.steps.' + step) }}</span>
        </li>
    </ol>
</template>
