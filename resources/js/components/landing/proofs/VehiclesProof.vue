<script setup>
/*
 * Vehicles bevis, se [[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-11 (3).
 *
 * **Rutnätet är vanlig text och läses av skärmläsaren.** Till skillnad från de
 * andra bevisen, som är bilder av gränssnittet och dekorativa, bär det här
 * beviset ingen `aria-hidden`: det är en lista med fyra punkter som svarar på
 * kroken ovanför.
 *
 * Rollerna `history`, `schedule`, `document` och `cost` är befintliga roller i
 * `resources/js/icons/index.js`; `UiIcon` slår upp dem där.
 */
import UiIcon from '../../UiIcon.vue';
import { useTranslations } from '../../../composables/useTranslations.js';

const { t } = useTranslations();

const POINTS = [
    { key: 'history', icon: 'history' },
    { key: 'service', icon: 'schedule' },
    { key: 'papers', icon: 'document' },
    { key: 'costs', icon: 'cost' },
];
</script>

<template>
    <ul class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
        <li v-for="point in POINTS" :key="point.key" class="flex gap-3">
            <span class="mt-0.5 shrink-0 text-success"><UiIcon :name="point.icon" :size="20" /></span>
            <span>
                <span class="block font-semibold text-ink">{{ t(`landing.use_cases.items.vehicles.proof.${point.key}.title`) }}</span>
                <span class="mt-1 block text-ink-muted">{{ t(`landing.use_cases.items.vehicles.proof.${point.key}.body`) }}</span>
            </span>
        </li>
    </ul>
</template>
