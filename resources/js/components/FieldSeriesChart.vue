<script setup>
import { computed, ref, watch } from 'vue';
import { nearestByTime } from './fields/seriesChart.js';

/*
 * Seriens värden som ett linjediagram, se [[ADR-0115 Seriefält]] § 11 och
 * issue 620.
 *
 * **SVG för hand, inget diagrampaket.** Komponenten är en egen fil och ritar
 * en `<polyline>` genom alla punkter i en `viewBox`, precis som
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
 * **Full bredd.** `<svg>` har `preserveAspectRatio="none"` och fyller ytan;
 * linjerna har `vector-effect="non-scaling-stroke"` så att tjockleken räknas
 * i px. Punkterna är därför `<span>` ovanpå, placerade i procent (en
 * en cirkel i SVG:n hade blivit en oval). Är `markers` falsk ritas bara den sista.
 *
 * **Skalan är HTML-text** (`scale`, färdig från panelen), inte `<text>` i SVG:n
 * som hade dragits ut i bredd. Y-axeln går från seriens lägsta till högsta.
 *
 * **Avläsningen** är en rad ovanför diagrammet med senaste värdet tills man
 * pekar. `pointerdown`/`pointermove` väljer närmaste ritade punkt i tid. Med
 * mus nollställs valet när pekaren lämnar ytan; med finger ligger det kvar.
 * Hela diagrammet är `aria-hidden`: listan under bär samma värden som text,
 * och diagrammet är inget tangentbordsmål.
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
    /*
     * Skalans texter, färdiga: `{highText, lowText, firstText, lastText}`.
     * Tom `lowText`/`lastText` betyder att `highText`/`firstText` står en
     * gång, i mitten.
     */
    scale: {
        type: Object,
        default: () => ({
            highText: '', lowText: '', firstText: '', lastText: '',
        }),
    },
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

const surface = ref(null);
const selectedId = ref(null);

watch(() => props.points, () => {
    selectedId.value = null;
});

const selected = computed(() => plotted.value.find((point) => point.id === selectedId.value) ?? null);
const shown = computed(() => selected.value ?? plotted.value[plotted.value.length - 1] ?? null);

function pick(event) {
    const box = surface.value?.getBoundingClientRect();

    if (!box || box.width === 0 || plotted.value.length === 0) {
        return;
    }

    const x = ((event.clientX - box.left) / box.width) * 100;
    const clamped = Math.min(RIGHT, Math.max(LEFT, x));
    const times = plotted.value.map((point) => point.time);
    const first = Math.min(...times);
    const last = Math.max(...times);
    const time = first + ((clamped - LEFT) / (RIGHT - LEFT)) * (last - first);

    selectedId.value = nearestByTime(plotted.value, time)?.id ?? null;
}

function leave(event) {
    if (event.pointerType === 'mouse') {
        selectedId.value = null;
    }
}

const line = computed(() => plotted.value.map((point) => `${point.x},${point.y}`).join(' '));
</script>

<template>
    <div class="flex shrink-0 flex-col gap-1" aria-hidden="true">
        <p class="min-h-5 text-meta text-ink-muted">
            <template v-if="shown">{{ shown.atText }}: {{ shown.valueText }}</template>
        </p>

        <div class="flex gap-2">
            <div
                class="flex h-40 shrink-0 flex-col text-meta text-ink-muted"
                :class="scale.lowText === '' ? 'justify-center' : 'justify-between'"
            >
                <span>{{ scale.highText }}</span>
                <span v-if="scale.lowText !== ''">{{ scale.lowText }}</span>
            </div>

            <div class="flex min-w-0 flex-1 flex-col gap-1">
                <div
                    ref="surface"
                    class="relative h-40 shrink-0"
                    style="touch-action: pan-y"
                    @pointerdown="pick"
                    @pointermove="pick"
                    @pointerleave="leave"
                >
                    <svg viewBox="0 0 100 40" preserveAspectRatio="none" class="h-full w-full">
                        <line
                            x1="2"
                            :y1="BASELINE"
                            x2="98"
                            :y2="BASELINE"
                            stroke="currentColor"
                            stroke-width="1"
                            vector-effect="non-scaling-stroke"
                            class="text-border"
                        />

                        <!-- Ett enda värde är en punkt utan linje: en linje mellan en punkt och
                             sig själv säger ingenting om en utveckling. -->
                        <polyline
                            v-if="plotted.length > 1"
                            :points="line"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            vector-effect="non-scaling-stroke"
                            class="text-accent"
                        />
                    </svg>

                    <span
                        v-for="point in circles"
                        :key="point.id"
                        class="pointer-events-none absolute h-1.5 w-1.5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-accent"
                        :style="{ left: `${point.x}%`, top: `${(point.y / 40) * 100}%` }"
                    ></span>

                    <template v-if="selected">
                        <span
                            class="pointer-events-none absolute inset-y-0 w-px -translate-x-1/2 bg-ink-muted"
                            :style="{ left: `${selected.x}%` }"
                        ></span>
                        <span
                            class="pointer-events-none absolute h-2.5 w-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-accent"
                            :style="{ left: `${selected.x}%`, top: `${(selected.y / 40) * 100}%` }"
                        ></span>
                    </template>
                </div>

                <div
                    class="flex text-meta text-ink-muted"
                    :class="scale.lastText === '' ? 'justify-center' : 'justify-between'"
                >
                    <span>{{ scale.firstText }}</span>
                    <span v-if="scale.lastText !== ''">{{ scale.lastText }}</span>
                </div>
            </div>
        </div>
    </div>
</template>
