<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useTranslations } from '../../composables/useTranslations.js';
import UiIcon from '../UiIcon.vue';

/*
 * Filmen i delningsavsnittet, se [[ADR-0119 Startsidan och prissidan]] § Tillägg
 * 2026-12-17 (2).
 *
 * **Filmen ersätter agentkortet och bär innehåll.** Därför är den inte
 * `aria-hidden` på knappnivå: knappen som öppnar den större har en etikett, och
 * dialogen beskriver filmen (punkt 1 och 7). Själva `<video>` i knappen är
 * dold för skärmläsare, eftersom knappen redan bär etiketten.
 *
 * **Ingen `autoplay` utan en observer.** Filmen hämtas och spelas först när
 * avsnittet syns (`IntersectionObserver`) och pausas när det lämnas (punkt 5).
 * Med `prefers-reduced-motion` startar den aldrig av sig själv.
 *
 * **Pausknappen är ett syskon till förstoringsknappen.** En film som rör sig
 * längre än 5 s ska gå att pausa (WCAG 2.2.2), och ett klick på själva filmen
 * öppnar dialogen.
 *
 * **Två filmer och inte en som flyttas.** Filmen i dialogen har kontroller, och
 * en `<video>` med `controls` får inte stå i en `<button>`. Dialogens film
 * hämtas först när den spelas (`preload="none"`) och fortsätter där sidans film
 * stod.
 *
 * **Bredden i dialogen räknas ur fönstret**, av samma skäl som i
 * `ScreenCrop.vue`: en dialog krymper till sitt innehåll. Högst filmens egen
 * bredd, aldrig högre än 85 % av fönstret och på en telefon så stor som
 * fönstret tillåter.
 */
const { t } = useTranslations();

const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const root = ref(null);
const smallVideo = ref(null);
const largeVideo = ref(null);
const dialogElement = ref(null);

const userPaused = ref(reducedMotion);
const inView = ref(false);
const dialogOpen = ref(false);

let observer = null;
let trigger = null;

function sync() {
    if (!smallVideo.value) {
        return;
    }

    if (inView.value && !userPaused.value && !dialogOpen.value) {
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
    observer = new IntersectionObserver(
        (entries) => {
            inView.value = entries.some((entry) => entry.isIntersecting);
            sync();
        },
        { threshold: 0.25 },
    );
    observer.observe(root.value);
});

onBeforeUnmount(() => {
    observer?.disconnect();
});
</script>

<template>
    <div ref="root" class="relative w-[300px] max-w-full">
        <button
            type="button"
            aria-haspopup="dialog"
            :aria-label="t('landing.ai.video.enlarge')"
            class="block w-full cursor-zoom-in overflow-hidden rounded-[30px] border-[9px] border-ink shadow-card focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
            @click="enlarge"
        >
            <video
                ref="smallVideo"
                muted
                loop
                playsinline
                preload="none"
                poster="/images/landing/agent-demo-poster.webp"
                aria-hidden="true"
                class="block aspect-[540/1018] w-full bg-surface-sunken"
            >
                <source src="/images/landing/agent-demo.webm" type="video/webm" />
                <source src="/images/landing/agent-demo.mp4" type="video/mp4" />
            </video>
        </button>
        <button
            type="button"
            :aria-label="userPaused ? t('landing.ai.video.play') : t('landing.ai.video.pause')"
            class="absolute right-4 bottom-4 inline-flex min-h-11 min-w-11 items-center justify-center rounded-pill bg-surface text-ink shadow-card focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
            @click="toggle"
        >
            <UiIcon :name="userPaused ? 'media-play' : 'media-pause'" :size="16" />
        </button>

        <dialog
            ref="dialogElement"
            closedby="any"
            :aria-label="t('landing.ai.video.description')"
            class="m-auto max-h-[calc(100dvh-2rem)] max-w-[calc(100vw-2rem)] overflow-auto rounded-card bg-surface p-3 backdrop:bg-shell/80"
            @close="onClosed"
        >
            <div class="mb-2 flex justify-end">
                <button
                    type="button"
                    autofocus
                    :aria-label="t('landing.ai.video.close')"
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
                poster="/images/landing/agent-demo-poster.webp"
                class="block aspect-[540/1018] bg-surface-sunken"
                style="width: min(calc(100vw - 3.5rem), 540px, calc(85dvh * 540 / 1018))"
            >
                <source src="/images/landing/agent-demo.webm" type="video/webm" />
                <source src="/images/landing/agent-demo.mp4" type="video/mp4" />
            </video>
        </dialog>
    </div>
</template>
