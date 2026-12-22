<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import FieldSeriesChart from './FieldSeriesChart.vue';
import UiButton from './UiButton.vue';
import UiIcon from './UiIcon.vue';
import { formatFieldValue, formatSeriesDateTime, newestFirst } from './fields/fieldPresentation.js';
import { fetchSeriesPoints } from './fields/seriesClient.js';
import { showsMarkers, thinSeries } from './fields/seriesChart.js';
import { formatLocaleDate } from '../composables/useRelativeDate.js';
import { useFormat } from '../composables/useFormat.js';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Panelens yta för en serie: diagrammet och listan, se [[ADR-0115 Seriefält]]
 * § 11 och issue 620.
 *
 * **Ett klick på seriens rad öppnar panelen.** Värdena hämtas som JSON när
 * panelen öppnas — samma väg som itemets förhandsvisning (ItemPreviewController)
 * — och inte med sidans props: en lång serie ska inte kosta varje gång itemet
 * ritas. Servern svarar i tidsordning; listan ritas NYAST FÖRST
 * (`newestFirst()`), medan diagrammets x-axel ritar dem i tidsordning.
 *
 * **Läsaren ser värdena; den som får ändra itemet får knapparna.** *Add
 * value*, *Edit* och *Delete* ritas bara med `canEdit`. Samma grind prövas av
 * servern (`ItemPolicy::update`), så en dold knapp är aldrig den enda
 * spärren.
 *
 * **Fokusfällan är webbläsarens.** `<dialog>` öppnas med `showModal()`, Esc
 * fyrar `cancel`, och fokus lämnas tillbaka till raden som öppnade — ingen
 * egen tabbhanterare och inget `aria-modal` (issue 68b § Beslut 2).
 *
 * **Mobilen först.** Panelen är en kolumn som rullar i höjdled, krymper till
 * skärmbredden och bryter långa ord; ingenting skrollar i sidled. På skärmar
 * som är minst 40rem höga rullar bara listan medan rubrik, diagram och *Add
 * value* står still; på lägre skärmar rullar hela panelen.
 */
const props = defineProps({
    /* Sant medan panelen är öppen. Anroparen äger tillståndet. */
    open: { type: Boolean, default: false },
    /* Containerns och itemets ULID, för adressen till värdena. */
    containerUlid: { type: String, required: true },
    itemUlid: { type: String, required: true },
    /* Fältet: `{id, label}` ur fältraden, eller null innan panelen öppnats. */
    field: { type: Object, default: null },
    /* Får användaren ändra itemet? Då ritas *Add value*, *Edit* och *Delete*. */
    canEdit: { type: Boolean, default: false },
    /* Användarens tidszon, för tidpunkterna. */
    timezone: { type: String, default: null },
    /* Elementet som öppnade panelen: fokus går tillbaka dit. */
    trigger: { type: Object, default: null },
    /* Bumpas av anroparen när ett värde sparats: listan hämtas om. */
    refreshKey: { type: Number, default: 0 },
    /*
     * Felet från en misslyckad radering, eller null. Rutnätet äger
     * raderingen och stänger bekräftelsen när servern svarar med ett fel;
     * felet ritas här, på ytan blicken redan står på.
     */
    error: { type: String, default: null },
});

const emit = defineEmits(['close', 'add', 'edit', 'delete']);

const { t } = useTranslations();
const { formatLocale } = useFormat();

const dialogElement = ref(null);

const loading = ref(false);
const failed = ref(false);
const points = ref([]);

const heading = computed(() => props.field?.label ?? t('item.series.heading'));

const url = computed(() => `/containers/${props.containerUlid}/items/${props.itemUlid}/fields/${props.field?.id}/points`);

function valueText(point) {
    return formatFieldValue(
        { type: 'series', value: point.value },
        formatLocale.value,
        t,
        props.timezone,
    );
}

function atText(point) {
    return formatSeriesDateTime(point.at, formatLocale.value, props.timezone);
}

/*
 * Diagrammet vill ha tal och tid som tal, och texterna färdiga. Gallringen
 * sker FÖRE formateringen, så att bara de punkter som ritas formateras.
 */
const chartPoints = computed(() => thinSeries(points.value
    .slice()
    .reverse()
    .map((point) => ({
        id: point.id,
        time: Date.parse(point.at),
        value: Number(point.value),
        source: point,
    }))
    .filter((point) => Number.isFinite(point.time) && Number.isFinite(point.value)))
    .map(({ source, ...point }) => ({
        ...point,
        atText: atText(source),
        valueText: valueText(source),
    })));

/*
 * Skalans texter: högsta och lägsta värdet, första och sista datumet (med
 * klockslag när de är samma dag i användarens tidszon). Lika värden eller ett
 * enda värde ger en text; diagrammet ritar den i mitten.
 */
const scale = computed(() => {
    const list = chartPoints.value;

    if (list.length === 0) {
        return { highText: '', lowText: '', firstText: '', lastText: '' };
    }

    const high = list.reduce((best, point) => (point.value > best.value ? point : best));
    const low = list.reduce((best, point) => (point.value < best.value ? point : best));
    const first = list[0];
    const last = list[list.length - 1];

    const day = (point) => formatLocaleDate(new Date(point.time), formatLocale.value, props.timezone);
    const single = first.time === last.time;
    const sameDay = day(first) === day(last);

    return {
        highText: high.valueText,
        lowText: high.value === low.value ? '' : low.valueText,
        firstText: single || !sameDay ? day(first) : first.atText,
        lastText: single ? '' : (sameDay ? last.atText : day(last)),
    };
});

/* Listan visar de 50 nyaste värdena och 100 till per tryck på Show more. */
const FIRST_ROWS = 50;
const MORE_ROWS = 100;
const visibleRows = ref(FIRST_ROWS);
const visiblePoints = computed(() => points.value.slice(0, visibleRows.value));

/*
 * Listan hämtas när panelen öppnas och när anroparen säger att ett värde
 * sparats. Ett trasigt svar blir en rad i panelen — aldrig en tom lista som
 * ser ut som en tom serie.
 */
async function load() {
    if (props.field === null) {
        return;
    }

    loading.value = true;
    failed.value = false;

    try {
        // Alla sidor: en serie får bära 10 000 värden och servern svarar
        // 1 000 per gång i stigande ordning. Att bara läsa första sidan hade
        // gömt de nyaste mätningarna.
        points.value = newestFirst(await fetchSeriesPoints(url.value));
    } catch {
        failed.value = true;
        points.value = [];
    } finally {
        loading.value = false;
    }
}

watch(
    () => props.open,
    async (open) => {
        if (open) {
            visibleRows.value = FIRST_ROWS;
            await nextTick();
            dialogElement.value?.showModal();
            await load();

            return;
        }

        if (dialogElement.value?.open) {
            dialogElement.value.close();
        }
    },
);

watch(() => props.refreshKey, () => {
    if (props.open) {
        load();
    }
});

function close() {
    emit('close');
}

function onEscape(event) {
    event.preventDefault();

    close();
}

function onClosed() {
    props.trigger?.focus?.();
}
</script>

<template>
    <dialog
        ref="dialogElement"
        :aria-label="heading"
        class="m-0 h-full max-h-none w-full max-w-none bg-transparent p-0 backdrop:bg-ink/50"
        @cancel="onEscape"
        @close="onClosed"
    >
        <div class="flex h-full w-full items-center justify-center p-4">
            <!--
                Ytan utanför panelen. Dialogen täcker hela skärmen, så trycket
                utanför landar här och inte i en bakgrund utan mål.
            -->
            <button
                type="button"
                tabindex="-1"
                class="absolute inset-0 cursor-default"
                :aria-label="t('item.series.close')"
                @click="close"
            ></button>

            <div class="relative flex max-h-full w-full max-w-2xl flex-col gap-3 overflow-y-auto rounded-card border border-border bg-surface p-4">
                <div class="flex items-start justify-between gap-2">
                    <h2 class="min-w-0 break-words text-title font-semibold text-ink">{{ heading }}</h2>

                    <button
                        type="button"
                        autofocus
                        class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-control border border-border text-ink-muted"
                        :aria-label="t('item.series.close')"
                        @click="close"
                    >
                        <UiIcon name="close" :size="20" class="h-5 w-5" />
                    </button>
                </div>

                <p v-if="error" role="alert" class="text-body text-danger">{{ error }}</p>

                <p v-if="loading" class="text-body text-ink-muted">{{ t('item.series.loading') }}</p>

                <template v-else-if="failed">
                    <p role="alert" class="text-body text-danger">{{ t('item.series.load_failed') }}</p>
                </template>

                <template v-else-if="points.length === 0">
                    <p class="text-body text-ink-muted">{{ t('item.series.empty') }}</p>
                </template>

                <template v-else>
                    <!-- Diagrammet är dekorativt; listan nedanför bär samma
                         värden som text. -->
                    <FieldSeriesChart :points="chartPoints" :markers="showsMarkers(points.length)" :scale="scale" />

                    <h3 class="text-sm font-medium text-ink">{{ t('item.series.list_heading') }}</h3>

                    <ul
                        tabindex="0"
                        :aria-label="t('item.series.list_heading')"
                        class="flex flex-col [@media(min-height:40rem)]:min-h-0 [@media(min-height:40rem)]:overflow-y-auto"
                    >
                        <li
                            v-for="point in visiblePoints"
                            :key="point.id"
                            class="flex flex-wrap items-start justify-between gap-2 border-b border-border py-2 last:border-b-0"
                        >
                            <div class="min-w-0 break-words">
                                <p class="text-body text-ink">{{ valueText(point) }}</p>
                                <p class="text-meta text-ink-muted">{{ atText(point) }}</p>
                                <p v-if="point.note" class="text-meta text-ink-muted">{{ point.note }}</p>
                            </div>

                            <div v-if="canEdit" class="flex shrink-0 gap-1">
                                <UiButton size="compact" variant="quiet" @click="emit('edit', point)">
                                    {{ t('item.series.edit') }}
                                </UiButton>
                                <UiButton size="compact" variant="quiet" @click="emit('delete', point)">
                                    {{ t('item.series.delete') }}
                                </UiButton>
                            </div>
                        </li>
                        <li v-if="points.length > visibleRows" class="py-2">
                            <UiButton size="compact" variant="quiet" @click="visibleRows += MORE_ROWS">
                                {{ t('item.series.show_more') }}
                            </UiButton>
                        </li>
                    </ul>
                </template>

                <div v-if="canEdit" class="flex justify-end">
                    <UiButton variant="secondary" @click="emit('add')">
                        {{ t('item.series.add') }}
                    </UiButton>
                </div>
            </div>
        </div>
    </dialog>
</template>
