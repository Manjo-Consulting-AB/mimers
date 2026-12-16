<script setup>
/*
 * Sidans bild, se [[ADR-0119 Startsidan och prissidan]] § 7 och
 * docs/Design/Landningssida.md § 6.
 *
 * **Bilden levereras av Tony.** De sektioner som ännu väntar på honom ritar en
 * neutral platshållare i `public/images/landing/` med samma namn och samma
 * bildförhållande, så att layouten inte flyttar sig när den riktiga bilden
 * byter plats. Användningsområdena har riktiga bilder i WebP sedan M148 och
 * väljer ändelsen med `extension`; övriga sektioner ritar sina SVG-platshållare
 * som förut. Ingen bild hämtas utifrån, och ingen AI-genererad produktvy
 * presenteras som en riktig skärmbild (briefen § 9).
 *
 * **Måttet är en del av kontraktet.** `width` och `height` skrivs ut på
 * `<img>` så att webbläsaren reserverar ytan innan filen är hämtad — samma
 * skäl som `aspect-ratio` i platshållaren. Vyn väljer måttet per sektion och
 * platshållaren har samma viewBox.
 *
 * **Alt-texten är beskrivande, inte dekorativ.** Bilden bär sektionens mening
 * och texten kommer ur `landing.images.*` i lang/en/ui.php, så den byts ut när
 * Tonys bild gör det.
 *
 * **`fill` låter bilden fylla sin behållare** och beskäras med `object-cover`,
 * utan egen ram och egna hörn; anroparen äger ytan och klipper den.
 */
const props = defineProps({
    /* Filnamnet utan ändelse under public/images/landing/. */
    name: { type: String, required: true },

    /* Ändelsen, förvalt SVG; användningsområdena skickar `webp`. */
    extension: { type: String, default: 'svg' },

    /* Alt-texten, redan översatt av anroparen. */
    alt: { type: String, required: true },

    width: { type: Number, required: true },
    height: { type: Number, required: true },

    /* Hjältebilden laddas direkt; resten väntar till den syns. */
    eager: { type: Boolean, default: false },

    /* Fyller behållaren utan egen ram och egna hörn. */
    fill: { type: Boolean, default: false },
});
</script>

<template>
    <img
        :src="`/images/landing/${props.name}.${props.extension}`"
        :alt="props.alt"
        :width="props.width"
        :height="props.height"
        :loading="props.eager ? 'eager' : 'lazy'"
        decoding="async"
        :class="props.fill ? 'h-full w-full object-cover' : 'h-auto w-full rounded-card border border-border bg-surface-muted'"
    />
</template>
