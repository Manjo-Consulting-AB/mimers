<script setup>
import { computed } from 'vue';

/*
 * Tom-tillståndet, se issue 99 och [[ADR-0042 Designsystemet]] § Beslut.
 *
 * **Två lägen, och skillnaden är om något alls finns eller om inget
 * matchar.** `empty` är första gången: här finns ingenting än, och ytan
 * bjuder in till att skapa det första — den bär en ram och en åtgärd.
 * `filtered` är svaret på en fråga som inte gav träff: här FINNS rader, och
 * det är filtret som ska ändras. Den är tystare, för ett tomt filter är inte
 * ett tomt konto, och att rita dem lika hade sagt till en användare med
 * fyrtio items att hon inte har några.
 *
 * **Orden kommer ur slotarna.** Komponenten vet inte vad som saknas; den vet
 * bara att något gör det. Anroparen skickar `t()`-strängarna — ingen text
 * står i den här filen (SprakTest), och ingen sträng byggs ur ett värde.
 *
 * **Titeln är en rubrik bara när tomläget ersätter sidans huvudinnehåll**
 * (issue 563). Står tomläget under en sektions egen rubrik är titeln text,
 * som förut — då hade en `<h2>` ljugit om var i trädet ytan sitter. Nivån
 * följer sidans rubrikträd och sägs av anroparen med `headingLevel` (2–6):
 * titeln ritas då som motsvarande `<h2>`–`<h6>` med samma klasser som `<p>`:n.
 * Utan proppen, eller med ett värde utanför 2–6, ritas `<p>` — de andra
 * anroparna ändras inte.
 */
const props = defineProps({
    mode: { type: String, default: 'empty' },
    /* Rubriknivån (2–6) när titeln är en rubrik; null betyder text. */
    headingLevel: { type: Number, default: null },
});

const MODES = {
    empty: 'gap-2 rounded-card border border-dashed border-border bg-surface px-6 py-10',
    filtered: 'gap-1 rounded-card bg-surface-muted px-4 py-6',
};

const classes = computed(() => MODES[props.mode]);

const TITLE_TAGS = { 2: 'h2', 3: 'h3', 4: 'h4', 5: 'h5', 6: 'h6' };

const titleTag = computed(() => TITLE_TAGS[props.headingLevel] ?? 'p');
</script>

<template>
    <div class="flex flex-col items-center text-center" :class="classes">
        <component :is="titleTag" class="text-title text-ink">
            <slot name="title" />
        </component>

        <p class="text-body text-ink-muted">
            <slot />
        </p>

        <div v-if="$slots.action" class="mt-2">
            <slot name="action" />
        </div>
    </div>
</template>
