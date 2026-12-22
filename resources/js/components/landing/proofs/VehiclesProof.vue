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
 * Punkterna står som kolumner med en tunn linje överst, utan ikoner
 * ([[ADR-0132 Startsidans nya uttryck]] § 3).
 */
import { useTranslations } from '../../../composables/useTranslations.js';

const { t } = useTranslations();

const POINTS = ['history', 'service', 'papers', 'costs'];
</script>

<template>
    <ul class="grid content-start grid-cols-2 gap-x-4.5 gap-y-5 md:gap-x-8 md:gap-y-6.5 md:grid-cols-4">
        <li v-for="point in POINTS" :key="point" class="min-w-0 border-t-2 border-success pt-3 break-words">
            <h3 class="text-[17px] font-semibold leading-[1.35] text-ink">{{ t(`landing.use_cases.items.vehicles.proof.${point}.title`) }}</h3>
            <p class="mt-0.5 text-title font-normal text-ink-muted">{{ t(`landing.use_cases.items.vehicles.proof.${point}.body`) }}</p>
        </li>
    </ul>
</template>
