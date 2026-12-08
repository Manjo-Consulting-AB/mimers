<script setup>
import { computed } from 'vue';
import { splitLinkedText } from './itemLinks.js';

/*
 * Ett textvärde med länkar, ritat utan `v-html` — M134 · issue 2188 ·
 * [[ADR-0120 Länkar mellan items i fler fält]] § 4.
 *
 * **Servern säger vilka länkar läsaren får öppna.** `links` är kartan
 * `item_links`: ULID → relativ adress, för de items läsaren har `view` på.
 * Komponenten delar `text` i segment med `splitLinkedText()` och ritar dem som
 * Vue-element, så ingen HTML från användaren kan köras.
 *
 * **Fyra slags segment.** Vanlig text ritas som text, en adress som `<a
 * target="_blank" rel="noopener noreferrer nofollow">`, en itemlänk som finns
 * i kartan som `<a>` UTAN `target` (samma flik), och en itemlänk som saknas i
 * kartan som `<del>`. Den sista har ingen `href` och säger ingenting om målet
 * ([[ADR-0117 Länkar mellan items i anteckningen]] § 3).
 *
 * Komponenten äger ingen uppslagning: kartan kommer färdig från servern, och
 * en sida med många rader förladdar den i ett fast antal frågor
 * (App\Actions\Item\ResolveItemLinks).
 */
const props = defineProps({
    /* Fältets text, orörd, ur resursen. */
    text: { type: String, default: '' },
    /* ULID → relativ adress för de items läsaren får öppna. */
    links: { type: Object, default: () => ({}) },
});

const segments = computed(() => splitLinkedText(props.text, props.links));
</script>

<template>
    <span
        ><template v-for="(segment, index) in segments" :key="index"
            ><a
                v-if="segment.kind === 'address'"
                :href="segment.href"
                target="_blank"
                rel="noopener noreferrer nofollow"
            >{{ segment.text }}</a
            ><a v-else-if="segment.kind === 'item'" :href="segment.href">{{ segment.text }}</a
            ><del v-else-if="segment.kind === 'missing'">{{ segment.text }}</del
            ><template v-else>{{ segment.text }}</template></template
        ></span>
</template>
