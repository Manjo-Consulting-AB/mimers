<script setup>
/*
 * Ett utsnitt ur en skärmbild, se [[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-16 (2) punkt 4.
 *
 * **Räkningen.** `x`, `y`, `w` och `h` är källans pixlar, och alla källor är
 * 1600×1000. Ramen får utsnittets förhållande (`w / h`) och klipper resten.
 * Bilden ritas `1600 / w` gånger så bred som ramen, så att utsnittets bredd
 * fyller den, och flyttas `x / w` av ramens bredd åt vänster och `y / h` av
 * ramens höjd uppåt. Allt är procent, så utsnittet skalas ned med ramen.
 *
 * **Största bredden är halva källan.** Bilderna är tagna i dubbel upplösning,
 * så `w / 2` CSS-pixlar är appens verkliga storlek. Större än så hade varit
 * en förstoring med oskarp text.
 */
defineProps({
    /* Filnamnet under public/images/landing/, utan ändelse. */
    name: { type: String, required: true },
    x: { type: Number, required: true },
    y: { type: Number, required: true },
    w: { type: Number, required: true },
    h: { type: Number, required: true },
    /* Redan översatt. */
    alt: { type: String, required: true },
});
</script>

<template>
    <div class="relative mx-auto w-full overflow-hidden" :style="`aspect-ratio: ${w} / ${h}; max-width: ${w / 2}px`">
        <img
            :src="`/images/landing/${name}.webp`"
            :alt="alt"
            width="1600"
            height="1000"
            loading="lazy"
            decoding="async"
            class="absolute max-w-none"
            :style="`width: ${(1600 / w) * 100}%; left: ${-(x / w) * 100}%; top: ${-(y / h) * 100}%`"
        />
    </div>
</template>
