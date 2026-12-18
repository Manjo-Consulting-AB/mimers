<script setup>
import { onMounted, ref } from 'vue';
import { useTranslations } from '../../composables/useTranslations.js';
import UiIcon from '../UiIcon.vue';

/*
 * Filmen i bildrutan under Something else, se
 * [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-18.
 *
 * **Förlagan är `AgentVideo.vue`.** Samma knapp som förstorar, samma pausknapp
 * som syskon (WCAG 2.2.2) och samma dialog med en andra film som har kontroller
 * och fortsätter där sidans film stod. Skillnaden är att den här fyller bildrutan.
 *
 * **Ingen observer.** Filmen startar för att besökaren klickade på ett kort
 * (punkt 5), så det finns ingenting att vänta på. Med `prefers-reduced-motion`
 * är den pausad från början och står på stillbilden.
 *
 * **Filmen skrollas in i bild** med `scrollIntoView({ block: 'nearest' })`
 * (punkt 7): kortet besökaren klickade på kan sitta långt från bildrutan, och
 * en film som startar utanför skärmen syns inte.
 *
 * **Ringen är `inset`**, eftersom panelen klipper bildrutan med `overflow-hidden`
 * och en ring utanför skulle skäras bort. Av samma skäl har knappen ingen egen
 * ram, inga hörn och ingen skugga.
 *
 * **Bredden i dialogen räknas ur fönstret**, som i `AgentVideo.vue`.
 */
const props = defineProps({
    idea: { type: String, required: true },
});

const { t } = useTranslations();

const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const base = `/images/landing/idea-${props.idea}`;
const title = t(`landing.use_cases.items.something_else.ideas.${props.idea}.title`);
const label = (key) => t(`landing.use_cases.items.something_else.video.${key}`, { title });

const root = ref(null);
const smallVideo = ref(null);
const largeVideo = ref(null);
const dialogElement = ref(null);

const userPaused = ref(reducedMotion);
const dialogOpen = ref(false);

let trigger = null;

function sync() {
    if (!smallVideo.value) {
        return;
    }

    if (!userPaused.value && !dialogOpen.value) {
        smallVideo.value.play()?.catch(() => {});
    } else {
        smallVideo.value.pause();
    }
}

function toggle() {
    userPaused.value = !userPaused.value;
    sync();
}

function enlarge(event) {
    trigger = event.currentTarget;
    dialogOpen.value = true;
    sync();
    largeVideo.value.currentTime = smallVideo.value.currentTime;
    dialogElement.value?.showModal();

    if (!reducedMotion) {
        largeVideo.value.play()?.catch(() => {});
    }
}

function onClosed() {
    smallVideo.value.currentTime = largeVideo.value.currentTime;
    largeVideo.value.pause();
    dialogOpen.value = false;
    sync();
    trigger?.focus();
}

onMounted(() => {
    root.value.scrollIntoView({ block: 'nearest', behavior: reducedMotion ? 'auto' : 'smooth' });
    sync();
});
</script>

<template>
    <div ref="root" class="relative h-full w-full">
        <button
            type="button"
            aria-haspopup="dialog"
            :aria-label="label('enlarge')"
            class="block h-full w-full cursor-zoom-in focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-focus"
            @click="enlarge"
        >
            <video
                ref="smallVideo"
                muted
                loop
                playsinline
                preload="none"
                :poster="`${base}-poster.webp`"
                aria-hidden="true"
                class="block h-full w-full bg-surface-sunken object-cover"
            >
                <source :src="`${base}.webm`" type="video/webm" />
                <source :src="`${base}.mp4`" type="video/mp4" />
            </video>
        </button>
        <button
            type="button"
            :aria-label="userPaused ? label('play') : label('pause')"
            class="absolute right-2 bottom-2 inline-flex min-h-11 min-w-11 items-center justify-center rounded-pill bg-surface text-ink shadow-card focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
            @click="toggle"
        >
            <UiIcon :name="userPaused ? 'media-play' : 'media-pause'" :size="16" />
        </button>

        <dialog
            ref="dialogElement"
            closedby="any"
            :aria-label="label('description')"
            class="m-auto max-h-[calc(100dvh-2rem)] max-w-[calc(100vw-2rem)] overflow-auto rounded-card bg-surface p-3 backdrop:bg-shell/80"
            @close="onClosed"
        >
            <div class="mb-2 flex justify-end">
                <button
                    type="button"
                    autofocus
                    :aria-label="label('close')"
                    class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-control text-ink-muted hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
                    @click="dialogElement?.close()"
                >
                    <UiIcon name="close" />
                </button>
            </div>
            <video
                ref="largeVideo"
                controls
                muted
                loop
                playsinline
                preload="none"
                :poster="`${base}-poster.webp`"
                class="block aspect-[3/2] bg-surface-sunken"
                style="width: min(calc(100vw - 3.5rem), 1500px, calc(85dvh * 1500 / 1000))"
            >
                <source :src="`${base}.webm`" type="video/webm" />
                <source :src="`${base}.mp4`" type="video/mp4" />
            </video>
        </dialog>
    </div>
</template>
