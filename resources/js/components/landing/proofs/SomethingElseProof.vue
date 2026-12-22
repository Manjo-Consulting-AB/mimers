<script setup>
/*
 * Something else, se [[ADR-0132 Startsidans nya uttryck]] § 3.
 *
 * **Förslagen är text utan klick**: sex kolumner med titel och en rad. Texten
 * läses av skärmläsaren.
 */
import { useTranslations } from '../../../composables/useTranslations.js';

const { t } = useTranslations();

const IDEAS = ['recipes', 'pets', 'network', 'finances', 'travel', 'studies'];
</script>

<template>
    <ul class="grid content-start grid-cols-2 gap-x-4.5 gap-y-5 md:gap-x-8 md:gap-y-6.5 md:grid-cols-3 lg:grid-cols-6">
        <li v-for="idea in IDEAS" :key="idea" class="min-w-0 border-t-2 border-success pt-3 break-words">
            <h3 class="text-[17px] font-semibold leading-[1.35] text-ink">{{ t(`landing.use_cases.items.something_else.ideas.${idea}.title`) }}</h3>
            <p class="mt-0.5 text-title font-normal text-ink-muted">{{ t(`landing.use_cases.items.something_else.ideas.${idea}.line`) }}</p>
        </li>
    </ul>
</template>
