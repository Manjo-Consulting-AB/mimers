<script setup>
/*
 * Projects bevis, se [[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-11 (3).
 *
 * **Beviset visar kostnaderna för *Bathroom renovation* per post.** Summan
 * står i den första kolumnen, och varje post har en egen: rörmokaren, plattorna,
 * elektrikern och ritningarna ([[ADR-0132 Startsidans nya uttryck]] § 3).
 * Mimers räknar inga planerade kostnader, så beviset visar bara vad som kostat.
 *
 * **Beviset är innehåll och läses upp**: det står öppet på sidan och inte som en
 * bild av gränssnittet ([[ADR-0132 Startsidans nya uttryck]] § 3). Komponenten
 * har inga knappar, länkar eller fält. */
import { useTranslations } from '../../../composables/useTranslations.js';

const { t } = useTranslations();

const COSTS = ['plumber', 'tiles', 'electrician', 'drawings'];
</script>

<template>
    <ul class="grid content-start grid-cols-2 gap-x-4.5 gap-y-5 md:gap-x-8 md:gap-y-6.5 md:grid-cols-3 lg:grid-cols-5">
        <li class="min-w-0 border-t-2 border-success pt-3 break-words">
            <h3 class="text-[17px] font-semibold leading-[1.35] text-ink">{{ t('landing.use_cases.items.projects.proof.title') }}</h3>
            <p class="mt-1 font-serif text-[34px] font-medium leading-[1.1] tabular-nums text-ink">{{ t('landing.use_cases.items.projects.proof.total') }}</p>
        </li>
        <li v-for="cost in COSTS" :key="cost" class="min-w-0 border-t-2 border-success pt-3 break-words">
            <h3 class="text-[17px] font-semibold leading-[1.35] text-ink">{{ t(`landing.use_cases.items.projects.proof.costs.${cost}.label`) }}</h3>
            <p class="mt-0.5 text-title font-normal text-ink-muted tabular-nums">{{ t(`landing.use_cases.items.projects.proof.costs.${cost}.amount`) }}</p>
        </li>
    </ul>
</template>
