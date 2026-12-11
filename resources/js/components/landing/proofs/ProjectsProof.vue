<script setup>
/*
 * Projects bevis, se [[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-11 (3).
 *
 * **Beviset visar kostnaderna för *Bathroom renovation* per post.** Summan
 * står överst, och varje rad svarar på panelens krok: rörmokaren, plattorna,
 * elektrikern och ritningarna, med kvittoikonen som underlag. Mimers räknar
 * inga planerade kostnader, så beviset visar bara vad som kostat; staplarnas
 * bredd är beloppen i förhållande till den största posten och står som hela
 * klassnamn, så att Tailwind hittar dem.
 *
 * **Beviset är en bild av gränssnittet och dekorativt.** Roten bär
 * `aria-hidden="true"`, och komponenten har inga knappar, länkar eller fält,
 * eftersom kroken ovanför redan säger samma sak i text. Ikonen går genom
 * `UiIcon` med den befintliga rollen `document`; staplarna är element med
 * CSS-klasser, så ingen `<svg>` ritas för hand
 * (ADR-0119 § Tillägg 2026-12-11 (3) punkt 4).
 */
import UiIcon from '../../UiIcon.vue';
import { useTranslations } from '../../../composables/useTranslations.js';

const { t } = useTranslations();

const COSTS = [
    { key: 'plumber', width: 'w-full' },
    { key: 'tiles', width: 'w-7/12' },
    { key: 'electrician', width: 'w-5/12' },
    { key: 'drawings', width: 'w-1/12' },
];
</script>

<template>
    <div aria-hidden="true" class="rounded-card border border-border bg-surface-sunken p-4">
        <p class="flex items-baseline justify-between gap-3">
            <span class="font-semibold text-ink">{{ t('landing.use_cases.items.projects.proof.title') }}</span>
            <span class="font-semibold tabular-nums text-ink">{{ t('landing.use_cases.items.projects.proof.total') }}</span>
        </p>

        <ul class="mt-3 space-y-3">
            <li v-for="cost in COSTS" :key="cost.key" class="flex items-center gap-3">
                <span class="w-24 shrink-0 truncate text-ink">{{ t(`landing.use_cases.items.projects.proof.costs.${cost.key}.label`) }}</span>
                <span class="h-2 grow rounded-full bg-surface">
                    <span class="block h-2 rounded-full bg-accent" :class="cost.width"></span>
                </span>
                <span class="w-16 shrink-0 text-right tabular-nums text-ink-muted">{{ t(`landing.use_cases.items.projects.proof.costs.${cost.key}.amount`) }}</span>
                <span class="shrink-0 text-ink-muted"><UiIcon name="document" :size="16" /></span>
            </li>
        </ul>
    </div>
</template>
