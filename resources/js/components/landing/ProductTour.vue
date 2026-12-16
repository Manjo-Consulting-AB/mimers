<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useTranslations } from '../../composables/useTranslations.js';

/*
 * Rundturen i *Everything connected*, se [[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-14.
 *
 * **Alla bilder visar samma item.** Avsnittet säger att allt hör ihop med saken
 * det gäller, så bilden följer en och samma bil genom detaljer, dokument,
 * kostnader, uppgifter, historik och relationskartans tre nivåer. Blandade
 * bilder ur olika delar av tjänsten hade sett ut som en funktionskatalog.
 *
 * **Ramen är 16:10**, samma yta som `LandingImage.vue` ritar, så avsnittets
 * höjd ändras inte. Bilderna ligger ovanpå varandra och tonar över. Bara den
 * som visas läses upp; de andra är `aria-hidden`.
 *
 * **När loopen står still.** När besökaren har pausat den eller klickat på en
 * etikett, när ramen inte syns, när muspekaren är över rundturen och när fokus
 * är inne i den. Med `prefers-reduced-motion: reduce` startar den inte av sig
 * själv, och bilderna byts utan övertoning. Frågans `change` lyssnas på.
 */
const INTERVAL_MS = 5000;

const SLIDES = [
    { file: 'product-details.webp', label: 'details', alt: 'details' },
    { file: 'product-documents.webp', label: 'documents', alt: 'documents' },
    { file: 'product-costs.webp', label: 'costs', alt: 'costs' },
    { file: 'product-tasks.webp', label: 'tasks', alt: 'tasks' },
    { file: 'product-history.webp', label: 'history', alt: 'history' },
    { file: 'product-relations-focus.webp', label: 'relations', alt: 'relations_focus' },
    { file: 'product-relations-neighbourhood.webp', label: 'relations', alt: 'relations_neighbourhood' },
    { file: 'product-relations-whole.webp', label: 'relations', alt: 'relations_whole' },
];

const LABELS = [...new Set(SLIDES.map((slide) => slide.label))];

const { t } = useTranslations();

const frame = ref(null);
const active = ref(0);
const playing = ref(true);
const visible = ref(false);
const hovered = ref(false);
const focused = ref(false);

const running = computed(() => playing.value && visible.value && !hovered.value && !focused.value);

let timer = null;
let observer = null;
let media = null;

/* Har besökaren själv stoppat eller startat loopen rör vi inte valet. */
let chosen = false;

function schedule() {
    window.clearTimeout(timer);

    if (running.value) {
        timer = window.setTimeout(() => {
            active.value = (active.value + 1) % SLIDES.length;
        }, INTERVAL_MS);
    }
}

watch([running, active], schedule);

function show(label) {
    active.value = SLIDES.findIndex((slide) => slide.label === label);
    playing.value = false;
    chosen = true;
}

function toggle() {
    playing.value = !playing.value;
    chosen = true;
}

function motionChanged() {
    if (media.matches) {
        playing.value = false;
    } else if (!chosen) {
        playing.value = true;
    }
}

/* Flyttas fokus mellan två knappar i rundturen är det kvar inne i den. */
function focusLeft(event) {
    focused.value = event.currentTarget.contains(event.relatedTarget);
}

onMounted(() => {
    media = window.matchMedia('(prefers-reduced-motion: reduce)');
    media.addEventListener('change', motionChanged);
    motionChanged();

    observer = new IntersectionObserver(([entry]) => {
        visible.value = entry.isIntersecting;
    });
    observer.observe(frame.value);
});

onBeforeUnmount(() => {
    media?.removeEventListener('change', motionChanged);
    observer?.disconnect();
    observer = null;
    window.clearTimeout(timer);
});
</script>

<template>
    <div
        @mouseenter="hovered = true"
        @mouseleave="hovered = false"
        @focusin="focused = true"
        @focusout="focusLeft"
    >
        <div
            ref="frame"
            class="relative aspect-[16/10] overflow-hidden rounded-card border border-border bg-surface-muted"
        >
            <img
                v-for="(slide, index) in SLIDES"
                :key="slide.file"
                :src="`/images/landing/${slide.file}`"
                :alt="t(`landing.product.tour.alts.${slide.alt}`)"
                :aria-hidden="index === active ? undefined : 'true'"
                width="1600"
                height="1000"
                loading="lazy"
                decoding="async"
                class="absolute inset-0 h-full w-full object-cover transition-opacity duration-700 motion-reduce:transition-none"
                :class="index === active ? 'opacity-100' : 'opacity-0'"
            />
        </div>

        <div role="group" :aria-label="t('landing.product.tour.label')" class="mt-4 flex flex-wrap gap-2">
            <button
                v-for="label in LABELS"
                :key="label"
                type="button"
                :aria-pressed="SLIDES[active].label === label"
                class="inline-flex min-h-11 items-center justify-center rounded-control border px-3 text-body text-ink transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2 motion-reduce:transition-none"
                :class="SLIDES[active].label === label ? 'border-success bg-success-soft' : 'border-border bg-surface hover:bg-surface-sunken'"
                @click="show(label)"
            >
                {{ t(`landing.product.tour.labels.${label}`) }}
            </button>

            <button
                type="button"
                class="ml-auto inline-flex min-h-11 min-w-11 items-center justify-center rounded-control px-3 text-body text-ink-muted hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                @click="toggle"
            >
                {{ playing ? t('landing.product.tour.pause') : t('landing.product.tour.play') }}
            </button>
        </div>
    </div>
</template>
