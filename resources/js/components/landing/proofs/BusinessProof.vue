<script setup>
/*
 * Business bevis, se [[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-11 (3).
 *
 * **Beviset visar åtkomstlistan för hyllplatsen *Rack B3 · Spare pumps*.** Tre
 * rader svarar på panelens krok: kollegan som redigerar, leverantören som läser
 * och konsulten vars åtkomst tar slut. All text kommer ur `lang/en/ui.php` via
 * `useTranslations`; bara avatarens initialer står i komponenten, eftersom de är
 * bildens bokstäver och inte text för en läsare.
 *
 * **Beviset är en bild av gränssnittet och dekorativt.** Roten bär
 * `aria-hidden="true"`, och komponenten har inga knappar, länkar eller fält,
 * eftersom kroken ovanför redan säger samma sak i text. Ikonerna går genom
 * `UiIcon` med de befintliga rollerna `calendar` och `share`; avataren är ett
 * element med CSS-klasser, så ingen `<svg>` ritas för hand
 * (ADR-0119 § Tillägg 2026-12-11 (3) punkt 4).
 */
import UiIcon from '../../UiIcon.vue';
import { useTranslations } from '../../../composables/useTranslations.js';

const { t } = useTranslations();

const PEOPLE = [
    { key: 'colleague', initials: 'AL' },
    { key: 'supplier', initials: 'FP' },
    { key: 'consultant', initials: 'JE', expires: true },
];
</script>

<template>
    <div aria-hidden="true" class="rounded-card border border-border bg-surface-sunken p-4">
        <p class="font-semibold text-ink">{{ t('landing.use_cases.items.business.proof.title') }}</p>

        <ul class="mt-3 divide-y divide-border">
            <li v-for="person in PEOPLE" :key="person.key" class="flex items-center gap-3 py-2">
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-accent-soft text-meta font-semibold text-accent">
                    {{ person.initials }}
                </span>

                <span class="min-w-0 grow">
                    <span class="block truncate text-ink">{{ t(`landing.use_cases.items.business.proof.people.${person.key}.name`) }}</span>
                    <span class="block text-meta text-ink-muted">{{ t(`landing.use_cases.items.business.proof.people.${person.key}.role`) }}</span>
                </span>

                <span class="flex shrink-0 items-center gap-1 text-meta text-ink-muted">
                    <UiIcon v-if="person.expires" name="calendar" :size="16" />
                    {{ t(`landing.use_cases.items.business.proof.people.${person.key}.access`) }}
                </span>
            </li>
        </ul>

        <p class="mt-3 flex items-center gap-2 text-accent">
            <UiIcon name="share" :size="16" />
            {{ t('landing.use_cases.items.business.proof.share') }}
        </p>
    </div>
</template>
