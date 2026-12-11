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
 * **Beviset är en bild av gränssnittet och dekorativt.** Roten bär
 * `aria-hidden="true"`, och komponenten har inga knappar, länkar eller fält,
 * eftersom kroken ovanför redan säger samma sak i text. Ikonerna går genom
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
    <div aria-hidden="true" class="grid gap-3 sm:grid-cols-2">
        <div class="rounded-card border border-border bg-surface-sunken p-4">
            <p class="text-meta font-semibold uppercase tracking-widest text-ink-muted">{{ t('landing.use_cases.items.home.proof.tasks.title') }}</p>
            <ul class="mt-3 space-y-3">
                <li v-for="task in TASKS" :key="task.key" class="flex items-start gap-2">
                    <span v-if="task.done" class="mt-0.5 shrink-0 text-success"><UiIcon name="task" :size="16" /></span>
                    <span v-else class="mt-0.5 h-4 w-4 shrink-0 rounded-full border-2 border-border"></span>
                    <span class="min-w-0">
                        <span class="block text-ink" :class="{ 'text-ink-muted line-through': task.done }">{{ t(`landing.use_cases.items.home.proof.tasks.items.${task.key}.title`) }}</span>
                        <span class="block text-meta text-ink-muted">{{ t(`landing.use_cases.items.home.proof.tasks.items.${task.key}.when`) }}</span>
                    </span>
                </li>
            </ul>
        </div>

        <div class="rounded-card border border-border bg-surface-sunken p-4">
            <p class="font-semibold text-ink">{{ t('landing.use_cases.items.home.proof.item.title') }}</p>
            <ul class="mt-3 space-y-2">
                <li v-for="detail in DETAILS" :key="detail.key" class="flex items-center gap-2 text-ink">
                    <span class="shrink-0 text-ink-muted"><UiIcon :name="detail.icon" :size="16" /></span>
                    {{ t(`landing.use_cases.items.home.proof.item.details.${detail.key}`) }}
                </li>
            </ul>
        </div>
    </div>
</template>
