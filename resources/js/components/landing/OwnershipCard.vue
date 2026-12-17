<script setup>
/*
 * Ägarbyteskortet i *When it changes hands*, se
 * [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (2) punkt 9.
 *
 * **Kortet visar vad som följer med containern till den nya ägaren och vad
 * säljaren behåller.** Posterna under *Goes with it* är dokument, scheman, fält
 * och kostnader, och det behållna är två item som säljaren valt att undanta, så att det syns
 * att det kan vara fler än ett ([[ADR-0119 Startsidan och prissidan]] §
 * Tillägg 2026-12-17 punkt 4).
 *
 * **Tidigare versioner står inte bland posterna.** Versionshistorik och
 * agentregler följer inte med vid ett ägarbyte, och inget på sidan får antyda
 * att de gör det (docs/Design/Landningssida.md § 06).
 *
 * **Kortet är en bild av gränssnittet och dekorativt.** Roten bär
 * `aria-hidden="true"`, och komponenten har inga knappar, länkar eller fält,
 * eftersom texten bredvid redan säger samma sak. Ikonerna går genom `UiIcon`
 * och all text kommer ur `landing.ownership.card`.
 */
import UiIcon from '../UiIcon.vue';
import { useTranslations } from '../../composables/useTranslations.js';

const { t } = useTranslations();

const RECORDS = ['documents', 'schedules', 'fields', 'costs'];
const KEPT = [{ key: 'receipt', icon: 'document' }, { key: 'logbook', icon: 'landing-logbook' }];
</script>

<template>
    <div aria-hidden="true" class="rounded-card border border-border bg-surface p-5 shadow-card">
        <p class="flex items-center gap-2">
            <span class="rounded-pill bg-surface-sunken px-3 text-body text-ink-on-sunken">{{ t('landing.ownership.card.from') }}</span>
            <span class="text-ink-muted"><UiIcon name="arrow-right" :size="16" /></span>
            <span class="rounded-pill bg-surface-sunken px-3 text-body text-ink-on-sunken">{{ t('landing.ownership.card.to') }}</span>
        </p>

        <p class="mt-4 flex items-center gap-2 font-medium text-ink">
            <UiIcon name="landing-boat" />
            {{ t('landing.ownership.card.container') }}
        </p>

        <p class="mt-4 text-meta font-semibold uppercase tracking-widest text-ink-muted">{{ t('landing.ownership.card.goes') }}</p>
        <ul class="mt-2 space-y-2">
            <li v-for="record in RECORDS" :key="record" class="flex items-center gap-2 text-ink">
                <span class="shrink-0 text-success"><UiIcon name="check" :size="16" /></span>
                {{ t(`landing.ownership.card.records.${record}`) }}
            </li>
        </ul>

        <div class="mt-4 border-t border-border pt-4">
            <p class="text-meta font-semibold uppercase tracking-widest text-ink-muted">{{ t('landing.ownership.card.keep') }}</p>
            <ul class="mt-2 space-y-2">
                <li v-for="kept in KEPT" :key="kept.key" class="flex items-center gap-2 text-ink">
                    <span class="shrink-0 text-ink-muted"><UiIcon :name="kept.icon" :size="16" /></span>
                    {{ t(`landing.ownership.card.kept.${kept.key}`) }}
                </li>
            </ul>
        </div>
    </div>
</template>
