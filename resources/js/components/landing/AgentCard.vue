<script setup>
/*
 * Agentkortet i avsnitt 07, se [[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-16 (2) punkt 10.
 *
 * **Kortet visar en fråga, vad assistenten gjorde och svaret.** Frågan och
 * svaret är demonstrationsdatan i skärmbilderna i avsnitt 04. All text kommer
 * ur `lang/en/ui.php` via `useTranslations`, och nivån ur appens egen nyckel
 * `agents.level.read`, så att startsidan inte säger något annat än appen.
 *
 * **Foten finns för att assistenten arbetar inom en container och en nivå.**
 * Utan den blir kortet en generisk AI-chatt ([[Landningssida]] § 07).
 *
 * **Kortet visar varken radering eller export.** Assistenter kan inte exportera
 * data (stödtexten i [[Landningssida]] § 07), och assistenten i kortet har
 * nivån Read, som inte får radera något.
 *
 * **Kortet är en bild av gränssnittet och dekorativt.** Roten bär
 * `aria-hidden="true"`, och komponenten har inga knappar eller fält, eftersom
 * texten bredvid redan säger samma sak.
 */
import { useTranslations } from '../../composables/useTranslations.js';

const { t } = useTranslations();
</script>

<template>
    <div aria-hidden="true" class="flex flex-col gap-3 rounded-card border border-border bg-surface p-5 shadow-card">
        <p class="max-w-xs self-end rounded-card bg-accent-soft px-4 py-2 text-ink">{{ t('landing.ai.card.question') }}</p>
        <p class="text-meta text-ink-muted">{{ t('landing.ai.card.step') }}</p>
        <p class="max-w-xs self-start rounded-card bg-surface-sunken px-4 py-2 text-ink-on-sunken">{{ t('landing.ai.card.answer') }}</p>
        <p class="border-t border-border pt-3 text-meta text-ink-muted">
            {{ t('landing.ai.card.assistant') }} · {{ t('landing.ai.card.container') }} · {{ t('agents.level.read') }}
        </p>
    </div>
</template>
