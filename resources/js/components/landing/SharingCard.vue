<script setup>
/*
 * Delningskortet i *Share without losing control*, se
 * [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (2) punkt 8.
 *
 * **Kortet visar vem som kommer åt containern och vad var och en får göra.**
 * Roller och nivåer läses ur appens egna nycklar `sharing.role.*`,
 * `sharing.level.*.label` och `agents.level.*`, aldrig ur egna texter under
 * `landing.*`. Byter appen ett ord byter startsidan det också, så att sidan
 * aldrig säger något annat än appen. Containerns namn, personernas namn och de
 * extra raderna kommer ur `landing.sharing.card`.
 *
 * **Kortet är en bild av gränssnittet och dekorativt.** Roten bär
 * `aria-hidden="true"`, och komponenten har inga knappar, länkar eller fält,
 * eftersom texten bredvid redan säger samma sak. Ikonen går genom `UiIcon`,
 * och initialen är namnets första bokstav i en rund bricka.
 */
import UiIcon from '../UiIcon.vue';
import { useTranslations } from '../../composables/useTranslations.js';

const { t } = useTranslations();

const PEOPLE = [
    { key: 'partner', role: 'member', level: 'write', extra: 'assistant' },
    { key: 'service_yard', role: 'managed', level: 'create', extra: null },
    { key: 'insurer', role: 'guest', level: 'read', extra: 'until' },
];

const name = (person) => t(`landing.sharing.card.people.${person.key}.name`);

const extraLine = (person) =>
    person.extra === 'assistant'
        ? t('landing.sharing.card.assistant', { level: t('agents.level.read') })
        : t(`landing.sharing.card.${person.extra}`);
</script>

<template>
    <div aria-hidden="true" class="rounded-card border border-border bg-surface p-5 shadow-card">
        <p class="flex items-center gap-2 font-medium text-ink">
            <UiIcon name="landing-boat" />
            {{ t('landing.sharing.card.container') }}
        </p>
        <p class="mt-4 text-meta font-semibold uppercase tracking-widest text-ink-muted">{{ t('landing.sharing.card.heading') }}</p>

        <ul class="mt-1 divide-y divide-border">
            <li v-for="person in PEOPLE" :key="person.key" class="flex items-center gap-3 py-3">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-accent-soft font-semibold text-accent">{{ name(person).charAt(0) }}</span>
                <span class="min-w-0 flex-1">
                    <span class="block font-medium text-ink">{{ name(person) }}</span>
                    <span class="block text-meta text-ink-muted">{{ t(`sharing.role.${person.role}`) }}</span>
                    <span v-if="person.extra" class="block text-meta text-ink-muted">{{ extraLine(person) }}</span>
                </span>
                <span class="shrink-0 rounded-pill border border-border px-3 text-meta text-ink">{{ t(`sharing.level.${person.level}.label`) }}</span>
            </li>
        </ul>
    </div>
</template>
