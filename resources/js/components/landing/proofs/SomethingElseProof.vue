<script setup>
/*
 * Something else, se [[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-11 (4).
 *
 * **Korten är förslag och riktiga länkar.** Till skillnad från bevisen i
 * Tillägg 2026-12-11 (3) visar de ingen påhittad data: varje kort är en väg
 * vidare till sitt avsnitt på `/use-cases`, och därför nås de med
 * tangentbordet och roten bär ingen `aria-hidden`. Ikonerna går genom `UiIcon`
 * med rollerna i `resources/js/icons/index.js`; ingen `<svg>` ritas för hand
 * (ADR-0119 § Tillägg 2026-12-11 (4) punkt 3).
 *
 * **Länken är ett vanligt `<a>` och inte Inertias `Link`.** En hel sidladdning
 * hoppar säkert till ankaret, och `/use-cases` är en annan sida.
 */
import UiIcon from '../../UiIcon.vue';
import { useTranslations } from '../../../composables/useTranslations.js';

const { t } = useTranslations();

const IDEAS = [
    { key: 'recipes', icon: 'landing-recipes' },
    { key: 'pets', icon: 'landing-pets' },
    { key: 'network', icon: 'landing-network' },
    { key: 'finances', icon: 'landing-finances' },
    { key: 'travel', icon: 'landing-travel' },
    { key: 'studies', icon: 'landing-studies' },
];
</script>

<template>
    <ul class="grid gap-3 sm:grid-cols-2">
        <li v-for="idea in IDEAS" :key="idea.key">
            <a
                :href="`/use-cases#${idea.key}`"
                class="flex min-h-11 gap-3 rounded-card border border-border bg-surface-sunken p-3 transition-colors hover:border-success focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2 motion-reduce:transition-none"
            >
                <span class="mt-0.5 shrink-0 text-success"><UiIcon :name="idea.icon" :size="20" /></span>
                <span class="min-w-0">
                    <span class="block font-semibold text-ink">{{ t(`landing.use_cases.items.something_else.ideas.${idea.key}.title`) }}</span>
                    <span class="mt-1 block text-meta text-ink-muted">{{ t(`landing.use_cases.items.something_else.ideas.${idea.key}.line`) }}</span>
                </span>
            </a>
        </li>
    </ul>
</template>
