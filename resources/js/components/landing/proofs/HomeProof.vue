<script setup>
/*
 * Home bevis, se [[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-11 (3).
 *
 * **Beviset visar två kort som svarar på panelens krok.** *Coming up* med tre
 * uppgifter, där den sista är gjord och genomstruken, och *Dishwasher* med
 * kvitto, garanti och manual. All text kommer ur `lang/en/ui.php` via
 * `useTranslations`.
 *
 * **Beviset är innehåll och läses upp**: det står öppet på sidan och inte som en
 * bild av gränssnittet ([[ADR-0132 Startsidans nya uttryck]] § 3). Komponenten
 * har inga knappar, länkar eller fält. Ikonerna går genom
 * `UiIcon` med befintliga roller; cirkeln för en öppen uppgift är ett element
 * med CSS-klasser, så ingen `<svg>` ritas för hand
 * (ADR-0119 § Tillägg 2026-12-11 (3) punkt 4).
 */
import UiIcon from '../../UiIcon.vue';
import { useTranslations } from '../../../composables/useTranslations.js';

const { t } = useTranslations();

const TASKS = [
    { key: 'filter', done: false },
    { key: 'gutters', done: false },
    { key: 'heat_pump', done: true },
];

const DETAILS = [
    { key: 'receipt', icon: 'document' },
    { key: 'warranty', icon: 'calendar' },
    { key: 'manual', icon: 'document' },
];
</script>

<template>
    <div class="grid content-start grid-cols-2 gap-x-4.5 gap-y-5 md:gap-x-8 md:gap-y-6.5">
        <section class="min-w-0 border-t-2 border-success pt-3 break-words">
            <h3 class="text-[17px] font-semibold leading-[1.35] text-ink">{{ t('landing.use_cases.items.home.proof.tasks.title') }}</h3>
            <ul>
                <li v-for="task in TASKS" :key="task.key" class="flex items-start gap-2 pt-2 leading-snug">
                    <span v-if="task.done" class="mt-0.5 shrink-0 text-success"><UiIcon name="task" :size="16" /></span>
                    <span v-else class="mt-0.5 h-4 w-4 shrink-0 rounded-full border-2 border-success"></span>
                    <span class="min-w-0">
                        <span class="block text-ink" :class="{ 'text-ink-muted line-through': task.done }">{{ t(`landing.use_cases.items.home.proof.tasks.items.${task.key}.title`) }}</span>
                        <span class="block text-body text-ink-muted">{{ t(`landing.use_cases.items.home.proof.tasks.items.${task.key}.when`) }}</span>
                    </span>
                </li>
            </ul>
        </section>

        <section class="min-w-0 border-t-2 border-success pt-3 break-words">
            <h3 class="text-[17px] font-semibold leading-[1.35] text-ink">{{ t('landing.use_cases.items.home.proof.item.title') }}</h3>
            <ul>
                <li v-for="detail in DETAILS" :key="detail.key" class="flex items-start gap-2 pt-2 leading-snug text-ink">
                    <span class="mt-0.5 shrink-0 text-success"><UiIcon :name="detail.icon" :size="16" /></span>
                    <span class="min-w-0 hyphens-auto">{{ t(`landing.use_cases.items.home.proof.item.details.${detail.key}`) }}</span>
                </li>
            </ul>
        </section>
    </div>
</template>
