<script setup>
/*
 * Something else, se [[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-11 (4) och § Tillägg 2026-12-18 punkt 1–3.
 *
 * **Korten är förslag som visar en film i panelen.** Ett kort är en knapp bara
 * när dess film finns (`videos`), och knappen bär `aria-pressed` eftersom den
 * väljer vad panelen visar. Ett kort utan film är ett vanligt element utan
 * hover och fokus. Ikonerna går genom `UiIcon` med rollerna i
 * `resources/js/icons/index.js`; ingen SVG ritas för hand
 * (ADR-0119 § Tillägg 2026-12-11 (4) punkt 3).
 */
import UiIcon from '../../UiIcon.vue';
import { useTranslations } from '../../../composables/useTranslations.js';

defineProps({
    videos: { type: Array, required: true },
    selected: { type: String, default: null },
});

const emit = defineEmits(['select']);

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
            <button
                v-if="videos.includes(idea.key)"
                type="button"
                :aria-pressed="selected === idea.key"
                class="flex min-h-11 w-full gap-3 rounded-card border p-3 text-left transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2 motion-reduce:transition-none"
                :class="selected === idea.key ? 'border-success bg-success-soft' : 'border-border bg-surface-sunken hover:border-success'"
                @click="emit('select', idea.key)"
            >
                <span class="mt-0.5 shrink-0 text-success"><UiIcon :name="idea.icon" :size="20" /></span>
                <span class="min-w-0">
                    <span class="block font-semibold text-ink">{{ t(`landing.use_cases.items.something_else.ideas.${idea.key}.title`) }}</span>
                    <span class="mt-1 block text-meta text-ink-muted">{{ t(`landing.use_cases.items.something_else.ideas.${idea.key}.line`) }}</span>
                </span>
            </button>
            <div v-else class="flex min-h-11 gap-3 rounded-card border border-border bg-surface-sunken p-3">
                <span class="mt-0.5 shrink-0 text-success"><UiIcon :name="idea.icon" :size="20" /></span>
                <span class="min-w-0">
                    <span class="block font-semibold text-ink">{{ t(`landing.use_cases.items.something_else.ideas.${idea.key}.title`) }}</span>
                    <span class="mt-1 block text-meta text-ink-muted">{{ t(`landing.use_cases.items.something_else.ideas.${idea.key}.line`) }}</span>
                </span>
            </div>
        </li>
    </ul>
</template>
