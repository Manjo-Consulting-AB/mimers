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
 * **Beviset är innehåll och läses upp**: det står öppet på sidan och inte som en
 * bild av gränssnittet ([[ADR-0132 Startsidans nya uttryck]] § 3). Komponenten
 * har inga knappar, länkar eller fält. Ikonen går genom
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
    <ol class="grid content-start grid-cols-2 gap-x-4.5 gap-y-5 md:gap-x-8 md:gap-y-6.5 md:grid-cols-4 lg:grid-cols-4">
        <li v-for="season in SEASONS" :key="season.key" class="min-w-0 border-t-2 border-success pt-3 break-words">
            <h3 class="flex flex-wrap items-center gap-2 text-[17px] font-semibold leading-[1.35] text-ink">
                {{ t(`landing.use_cases.items.boat.proof.seasons.${season.key}`) }}
                <span v-if="season.current" class="whitespace-nowrap rounded-pill bg-landing-sun px-2.5 py-0.5 text-[13px] text-ink">{{ t('landing.use_cases.items.boat.proof.current') }}</span>
            </h3>

            <ul>
                <li v-for="task in season.tasks" :key="task.key" class="flex items-start gap-2 pt-2 leading-snug text-ink">
                    <span v-if="task.done" class="mt-0.5 shrink-0 text-success"><UiIcon name="check" :size="16" /></span>
                    <span v-else class="mt-0.5 h-4 w-4 shrink-0 rounded-full border-2 border-success"></span>
                    <span class="min-w-0 hyphens-auto">{{ t(`landing.use_cases.items.boat.proof.tasks.${task.key}`) }}</span>
                </li>
            </ul>
        </li>
    </ol>
</template>
