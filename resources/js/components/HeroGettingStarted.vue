<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import UiIcon from './UiIcon.vue';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Hjältens kom igång-bricka, se issue #2209 · [[ADR-0118 Kom igång-centret]]
 * § Tillägg 2026-12-08 — brickan i hjälten.
 *
 * **Brickan ersätter kortet i högerkolumnen.** En ny användare, som behöver
 * kom igång mest, såg kortet sist på sidan; brickan står i stället sist i
 * hjältens sifferrad, efter *Storage*, och under `md:` sist i blocket under
 * bandet. Den är tillfällig, och eftersom den står sist flyttar sig inte de
 * fasta brickorna när den försvinner.
 *
 * **Formen är lagringskortets** (`HeroStorage`): glaset i hjälten, rubriken
 * med en pil, det rekommenderade stegets rubrik på en rad, en tunn stapel för
 * andelen klara steg och raden *N of M steps done*. Stegets rubrik hålls på en
 * rad med `truncate` och en `max-w-56`, för att sifferraden sträcker alla barn
 * till den högsta (AppHero § *Sifferraden sträcker sina barn*) — en lång titel
 * får inte göra raden högre.
 *
 * **Hela brickan är en länk till `/getting-started`**, utan en knapp till
 * stegets mål: sidan börjar med rekommendationen och dess knapp. Den har
 * heller inget kryss — den döljs och visas med knapparna på sidan
 * (ADR-0118 § 9), och `dismissed_tip` skrivs oförändrat av sidan.
 *
 * **Stapeln är `aria-hidden`**: raden under säger samma sak en gång, och
 * bredden är `completed / total` ordagrant, utan golv. Länken har ingen egen
 * `aria-label` — rubriken, steget och förloppet är texten skärmläsaren läser.
 *
 * **Proppen är serverns** `{ recommended, completed, total }`, ur
 * App\Http\Controllers\DashboardController — eller `null` när brickan är dold
 * eller allt är klart, och då står `v-if` hos anroparen. Komponenten ritar
 * ingen egen grind.
 *
 * **Ytan är hjältens glas** i formen `on-image`
 * ([[ADR-0057 Ikoner och typsnitt]] § 6), som brickorna, `HeroCosts` och
 * `HeroStorage`. Utan `tone` ritas brickan på den ljusa ytan, där dashboarden
 * ritar den under bandet på en telefon.
 */
const props = defineProps({
    /*
     * `{ recommended, completed, total }` ur serverns EvaluateProgress.
     * Krävd: anroparen ritar brickan bara när proppen finns.
     */
    gettingStarted: { type: Object, required: true },
    /* `on-image` i hjälten, `null` på ytan — samma former som `UiStat`. */
    tone: { type: String, default: null },
});

const { t } = useTranslations();

const recommendedTitle = computed(
    () => t(`getting_started.steps.${props.gettingStarted.recommended}.title`),
);

/* Andelen klara steg, ordagrant ur räknarna — ingen minsta bredd. */
const progress = computed(() => {
    const { completed, total } = props.gettingStarted;

    return total > 0 ? (completed / total) * 100 : 0;
});

const TONES = {
    surface: {
        box: 'border-border bg-surface',
        heading: 'text-ink',
        body: 'text-ink',
        subtle: 'text-ink-subtle',
        track: 'bg-surface-sunken',
    },
    'on-image': {
        box: 'border-glass-border bg-glass',
        heading: 'text-ink-on-accent',
        body: 'text-ink-on-accent',
        subtle: 'text-ink-on-accent',
        track: 'bg-ink-on-accent/25',
    },
};

const toneClasses = computed(() => TONES[props.tone] ?? TONES.surface);
</script>

<template>
    <Link
        href="/getting-started"
        class="flex min-w-40 flex-col gap-1 rounded-card border px-4 py-3 outline-none hover:shadow-sm focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
        :class="toneClasses.box"
    >
        <span class="flex items-center justify-between gap-4">
            <span class="text-title font-semibold" :class="toneClasses.heading">
                {{ t('getting_started.title') }}
            </span>

            <UiIcon name="arrow-right" :size="16" class="shrink-0" :class="toneClasses.subtle" />
        </span>

        <!--
            Stegets rubrik på en rad: sifferraden sträcker alla barn till den
            högsta, så en lång titel får inte bryta och göra raden högre.
        -->
        <span class="max-w-56 truncate text-body font-semibold" :class="toneClasses.body">
            {{ recommendedTitle }}
        </span>

        <!-- Stapeln är andelen klara steg, utan golv. `aria-hidden` för att
             förloppsraden under säger samma sak. -->
        <span
            class="relative h-2 w-full overflow-hidden rounded-pill"
            :class="toneClasses.track"
            aria-hidden="true"
        >
            <span class="block h-2 rounded-pill bg-accent" :style="{ width: `${progress}%` }"></span>
        </span>

        <span class="text-meta" :class="toneClasses.subtle">
            {{ t('getting_started.progress', { done: props.gettingStarted.completed, total: props.gettingStarted.total }) }}
        </span>
    </Link>
</template>
