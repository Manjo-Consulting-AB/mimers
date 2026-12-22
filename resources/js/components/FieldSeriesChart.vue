<script setup>
import { computed } from 'vue';

/*
 * Seriens värden som ett linjediagram, se [[ADR-0115 Seriefält]] § 11 och
 * issue 620.
 *
 * **SVG för hand, inget diagrampaket.** Komponenten är en egen fil och ritar
 * en `<polyline>` genom alla punkter och en `<circle>` per värde (bara den sista när `markers` är falsk, i en lång serie) i en `viewBox`, precis som
 * TransactionTimeChart ritar sina staplar. Inget nytt npm-beroende och ingen
 * tredje form för ett diagram i appen.
 *
 * **X-axeln är tid i rätt proportion.** Avståndet mellan två punkter räknas
 * ur tidpunkterna, så två mätningar samma dag står nära varandra och en
 * mätning ett halvår senare står långt bort. En axel som gav varje värde lika
 * mycket plats hade ritat en jämn takt som serien inte har. Ett enda värde
 * (eller flera med samma tidpunkt, vilket servern inte tillåter) står i mitten
 * och ritas som en punkt utan linje.
 *
 * **Y-axeln är värdet.** Skalan sätts av seriens eget min och max, så en liten
 * förändring syns; ett plant värde ritas mitt i rutan.
 *
 * **Punkten bär tidpunkt och värde i en tooltip.** `<title>` i cirkeln är
 * webbläsarens egen tooltip, och texterna kommer färdigformaterade från
 * panelen — diagrammet väljer ingen form och räknar ingen tid själv. Listan
 * under diagrammet bär samma rader som text, så punkterna är `aria-hidden`:
 * en bildbeskrivning av ett diagram är inget någon kan formulera ur data, och
 * listan är den läsbara formen.
 *
 * **`shrink-0` på `<svg>`.** Panelen är en flexkolumn med begränsad höjd; utan
 * `shrink-0` trycks diagrammet ihop till noll höjd när listan är längre än
 * panelen.
 */
const props = defineProps({
    /*
     * Värdena i stigande tidsordning:
     * `[{id, time: number, value: number, atText, valueText}]`.
     */
    points: { type: Array, required: true },
    /* Falsk i en lång serie: då ritas bara det senaste värdets cirkel. */
    markers: { type: Boolean, default: true },
});

const BASELINE = 36;
const TOP = 4;
const LEFT = 2;
const RIGHT = 98;

const plotted = computed(() => {
    const times = props.points.map((point) => point.time);
    const values = props.points.map((point) => point.value);

    const first = Math.min(...times);
    const last = Math.max(...times);
    const low = Math.min(...values);
    const high = Math.max(...values);

    return props.points.map((point) => ({
        ...point,
        x: last === first
            ? (LEFT + RIGHT) / 2
            : LEFT + ((point.time - first) / (last - first)) * (RIGHT - LEFT),
        y: high === low
            ? (TOP + BASELINE) / 2
            : BASELINE - ((point.value - low) / (high - low)) * (BASELINE - TOP),
    }));
});

const circles = computed(() => (props.markers ? plotted.value : plotted.value.slice(-1)));

const line = computed(() => plotted.value.map((point) => `${point.x},${point.y}`).join(' '));
</script>

<template>
    <svg viewBox="0 0 100 40" class="h-40 w-full shrink-0" aria-hidden="true">
        <line
            x1="2"
            :y1="BASELINE"
            x2="98"
            :y2="BASELINE"
            stroke="currentColor"
            stroke-width="0.3"
            class="text-border"
        />

        <!-- Ett enda värde är en punkt utan linje: en linje mellan en punkt och
             sig själv säger ingenting om en utveckling. -->
        <polyline
            v-if="plotted.length > 1"
            :points="line"
            fill="none"
            stroke="currentColor"
            stroke-width="0.6"
            class="text-accent"
        />

        <circle
            v-for="point in circles"
            :key="point.id"
            :cx="point.x"
            :cy="point.y"
            r="1.1"
            fill="currentColor"
            class="text-accent"
        >
            <title>{{ point.atText }}: {{ point.valueText }}</title>
        </circle>
    </svg>
</template>
