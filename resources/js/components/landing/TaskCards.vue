<script setup>
/*
 * Uppgiftskorten i *Reminders and time*, se
 * [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (2) punkt 7.
 *
 * **Varje kort säger vilket item uppgiften hör till.** Det är det som skiljer
 * Mimers från en vanlig att-göra-app, och det avsnittet ska visa. All text
 * kommer ur `lang/en/ui.php` via `useTranslations`.
 *
 * **Korten är en bild av gränssnittet och dekorativa.** Roten bär
 * `aria-hidden="true"`, och komponenten har inga knappar, länkar eller fält,
 * eftersom brödtexten i avsnittet redan säger samma sak: uppgifterna hör till
 * sakerna, och påminnelsen kommer innan datumet. Cirkeln för en öppen uppgift
 * är ett element med CSS-klasser, så ingen `<svg>` ritas för hand.
 */
import { useTranslations } from '../../composables/useTranslations.js';

const { t } = useTranslations();

const TASKS = ['heat_pump', 'smoke_alarms', 'car_insurance'];
</script>

<template>
    <ul aria-hidden="true" class="flex flex-col gap-3">
        <li v-for="task in TASKS" :key="task" class="flex items-start gap-2 rounded-card border border-border bg-surface p-4 shadow-card">
            <span class="mt-1 h-4 w-4 shrink-0 rounded-full border-2 border-border"></span>
            <span class="min-w-0">
                <span class="block font-medium text-ink">{{ t(`landing.reminders.tasks.${task}.title`) }}</span>
                <span class="mt-1 flex flex-wrap items-center gap-2">
                    <span class="rounded-pill bg-surface-sunken px-2 text-meta text-ink-on-sunken">{{ t(`landing.reminders.tasks.${task}.item`) }}</span>
                    <span class="text-meta text-ink-muted">{{ t(`landing.reminders.tasks.${task}.when`) }}</span>
                </span>
            </span>
        </li>
    </ul>
</template>
