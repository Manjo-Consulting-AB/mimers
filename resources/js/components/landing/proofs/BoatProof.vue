<script setup>
/*
 * Boat bevis, se [[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-11 (3).
 *
 * **Beviset visar årets fyra säsonger med sina uppgifter.** Vårens tre
 * uppgifter är bockade, och sommaren bär *You are here* med en grön linje
 * ovanför, så att beviset svarar på panelens krok om impellern, nödfyrarna och
 * vinterförvaringen — scheman över året. All text kommer ur `lang/en/ui.php`
 * via `useTranslations`.
 *
 * **Beviset är en bild av gränssnittet och dekorativt.** Roten bär
 * `aria-hidden="true"`, och komponenten har inga knappar, länkar eller fält,
 * eftersom kroken ovanför redan säger samma sak i text. Ikonen går genom
 * `UiIcon` med den befintliga rollen `check`; markeringen för en kommande
 * uppgift är ett element med CSS-klasser, så ingen `<svg>` ritas för hand
 * (ADR-0119 § Tillägg 2026-12-11 (3) punkt 4).
 */
import UiIcon from '../../UiIcon.vue';
import { useTranslations } from '../../../composables/useTranslations.js';

const { t } = useTranslations();

const SEASONS = [
    { key: 'spring', tasks: [{ key: 'antifouling', done: true }, { key: 'engine', done: true }, { key: 'launch', done: true }] },
    { key: 'summer', current: true, tasks: [{ key: 'safety', done: false }] },
    { key: 'autumn', tasks: [{ key: 'haul_out', done: false }, { key: 'winterise', done: false }] },
    { key: 'winter', tasks: [{ key: 'storage', done: false }] },
];
</script>

<template>
    <ol aria-hidden="true" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <li
            v-for="season in SEASONS"
            :key="season.key"
            class="border-t-2 pt-3"
            :class="season.current ? 'border-success' : 'border-border'"
        >
            <p class="flex flex-wrap items-center gap-2">
                <span class="text-meta font-semibold uppercase tracking-widest text-ink-muted">{{ t(`landing.use_cases.items.boat.proof.seasons.${season.key}`) }}</span>
                <span v-if="season.current" class="rounded-full bg-success-soft px-2 text-meta font-semibold text-success">{{ t('landing.use_cases.items.boat.proof.current') }}</span>
            </p>

            <ul class="mt-2 space-y-2">
                <li v-for="task in season.tasks" :key="task.key" class="flex items-start gap-2 text-ink">
                    <span v-if="task.done" class="mt-0.5 shrink-0 text-success"><UiIcon name="check" :size="16" /></span>
                    <span v-else class="mt-1 h-3 w-3 shrink-0 rounded-full border-2 border-border"></span>
                    {{ t(`landing.use_cases.items.boat.proof.tasks.${task.key}`) }}
                </li>
            </ul>
        </li>
    </ol>
</template>
