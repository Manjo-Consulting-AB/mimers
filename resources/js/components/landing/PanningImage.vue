<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';

/*
 * En hög skärmbild som panorerar i en liggande ram, se
 * [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-13.
 *
 * **Varför bilden rör sig.** En skärmbild ur telefonen är mycket högre än
 * ytan sektionen har råd med. Ramen behåller formatet 16:10, samma yta som
 * `LandingImage.vue` ritar, och bilden glider från överkant till nederkant
 * medan ramen passerar fönstret. Så syns hela listan utan att sektionen växer.
 *
 * **När den inte gör det.** Under 768 px och för den som bett om mindre
 * rörelse (`prefers-reduced-motion: reduce`) står bilden still och visar sin
 * överkant. Frågans `change` lyssnas på, så växlingen gäller utan omladdning.
 *
 * **Lyssnarna gäller bara medan ramen syns.** `IntersectionObserver` kopplar
 * på dem och av dem, och `requestAnimationFrame` samlar ihop händelserna så
 * att transformen räknas om högst en gång per bildruta.
 */
const props = defineProps({
    /* Filnamnet utan ändelse under public/images/landing/. */
    name: { type: String, required: true },

    /* Ändelsen, förvalt WebP. */
    extension: { type: String, default: 'webp' },

    /* Alt-texten, redan översatt av anroparen. */
    alt: { type: String, required: true },

    /* Bildens egna mått, inte ramens. */
    width: { type: Number, required: true },
    height: { type: Number, required: true },
});

const MOTION = '(min-width: 768px) and (prefers-reduced-motion: no-preference)';

const frame = ref(null);
const image = ref(null);

let media = null;
let observer = null;
let listening = false;
let pending = null;

function update() {
    pending = null;

    const rect = frame.value.getBoundingClientRect();
    const progress = Math.min(
        1,
        Math.max(0, (window.innerHeight - rect.top) / (window.innerHeight + rect.height)),
    );

    /* `clientHeight` utan ramlinjen, så att nederkanten når precis fram. */
    const travel = Math.max(0, image.value.offsetHeight - frame.value.clientHeight);

    image.value.style.transform = `translateY(${-progress * travel}px)`;
}

function schedule() {
    if (pending === null) {
        pending = window.requestAnimationFrame(update);
    }
}

function listen() {
    if (!listening) {
        window.addEventListener('scroll', schedule, { passive: true });
        window.addEventListener('resize', schedule, { passive: true });
        listening = true;
    }

    schedule();
}

function unlisten() {
    window.removeEventListener('scroll', schedule);
    window.removeEventListener('resize', schedule);
    listening = false;

    if (pending !== null) {
        window.cancelAnimationFrame(pending);
        pending = null;
    }
}

function stop() {
    observer?.disconnect();
    observer = null;
    unlisten();
}

function sync() {
    stop();

    if (!media.matches) {
        image.value.style.transform = '';

        return;
    }

    observer = new IntersectionObserver(([entry]) => {
        if (entry.isIntersecting) {
            listen();

            return;
        }

        unlisten();

        /* Ett snabbt hopp förbi ramen ska inte lämna bilden halvvägs. */
        update();
    });

    observer.observe(frame.value);
}

onMounted(() => {
    media = window.matchMedia(MOTION);
    media.addEventListener('change', sync);
    sync();
});

onBeforeUnmount(() => {
    media?.removeEventListener('change', sync);
    stop();
});
</script>

<template>
    <div
        ref="frame"
        class="relative aspect-[16/10] overflow-hidden rounded-card border border-border bg-surface-muted"
    >
        <img
            ref="image"
            :src="`/images/landing/${props.name}.${props.extension}`"
            :alt="props.alt"
            :width="props.width"
            :height="props.height"
            loading="lazy"
            decoding="async"
            class="absolute inset-x-0 top-0 h-auto w-full will-change-transform"
        />
    </div>
</template>
