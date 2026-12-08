<script setup>
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import FieldSeriesPanel from './FieldSeriesPanel.vue';
import FieldSeriesValueDialog from './fields/FieldSeriesValueDialog.vue';
import LinkedText from './LinkedText.vue';
import UiButton from './UiButton.vue';
import UiCheckbox from './UiCheckbox.vue';
import UiConfirmDialog from './UiConfirmDialog.vue';
import { customFieldRows } from './fields/fieldPresentation.js';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Fältrutnätet på itemets översikt ([[ADR-0068 Itemets sida och skapandet]]
 * § 5, punkt 1): varje ifyllt fält, i ett rutnät med två kolumner från `md:`.
 *
 * Kategorin står först, sedan itemets fält i den ordning servern gav dem —
 * containerns först och itemets egna efter. Sedan issue 420
 * ([[ADR-0089 Egna fält på items]] § Riktning 5) är de sex fasta fälten
 * containerns fält och kommer ur samma `customFieldRows()` som de egna; det
 * finns ingen särskild lista för dem längre. Ett tomt fält ritas inte — regeln
 * bor i `customFieldRows()` och kategorins motsvarighet är att namnet saknas —
 * och utan något ifyllt fält ritas ingenting alls, ingen rubrik och ingen tom
 * ruta.
 *
 * Ett ja/nej-fält ritas som en kryssruta ([[ADR-0099 Kryssrutefält]]). Med
 * `editable` är den aktiv och ett klick sänds som `toggle` — vyn äger PATCH:en
 * och sparar direkt. Utan är den inaktiv och läses av som *Yes* eller *No*
 * (`aria-checked`). Medan `pendingField` pekar på fältet är rutan inaktiv, och
 * när svaret kommit ritas rutorna om ur det sparade läget, så en ruta aldrig
 * står kvar ikryssad efter ett fel.
 *
 * Etiketten är fältets egen rubrik, som är användarens text; bara kategorin
 * slås upp i `lang/`.
 *
 * **Ett textvärde med en länk ritas av `LinkedText.vue`** (M134 · issue 648 ·
 * [[ADR-0120 Länkar mellan items i fler fält]] § 4). Kartan `item_links`
 * kommer ur `ItemResource` och bär bara de items läsaren får öppna; en
 * itemlänk som saknas i kartan ritas struken, utan `href`. Delningen bor i
 * `customFieldRows()` och i resources/js/components/LinkedText.vue, aldrig i
 * `v-html`. En text utan länkar ritas som förut.
 *
 * **En serie har sin egen yta** ([[ADR-0115 Seriefält]] § 11, issue 620).
 * Raden visar serverns senaste värde med datum och klockslag och öppnar
 * panelen med diagrammet och listan; en tom serie ritas bara för den som får
 * ändra itemet och bär då *Add value*. Panelen, värdendialogen och
 * raderingsbekräftelsen ägs här, för rutnätet är den enda ytan som har både
 * seriens rad och dess öppnare.
 */
const props = defineProps({
    /* Itemet ur detaljvyns props, ur App\Http\Resources\ItemResource. */
    item: { type: Object, required: true },
    /* Användarens format, för tal- och datumutskriften (ADR-0114 § 4). */
    locale: { type: String, required: true },
    /* Kategorins namn, eller null när itemet saknar kategori. */
    categoryName: { type: String, default: null },
    /*
     * Containerns ULID, för adressen till seriens värden. Satt av itemets vy
     * (Show.vue); panelen och dialogen når servern genom den.
     */
    containerUlid: { type: String, default: null },
    /* Användarens tidszon, för serievärdets tidpunkt. */
    timezone: { type: String, default: null },
    /* Får användaren ändra itemet? Då är ja/nej-rutorna och serien aktiva. */
    editable: { type: Boolean, default: false },
    /* ULID:en för ja/nej-fältet vars sparning pågår, eller null. */
    pendingField: { type: String, default: null },
    /* Felet från den senaste sparningen, eller null. */
    error: { type: String, default: null },
});

const emit = defineEmits(['toggle']);

/* Bumpas när en sparning är klar: rutan ritas om ur det sparade läget. */
const renderTick = ref(0);

watch(() => props.pendingField, (now, before) => {
    if (now === null && before !== null) {
        renderTick.value += 1;
    }
});

const { t } = useTranslations();

const fields = computed(() => {
    const rows = customFieldRows(props.item, props.locale, t, {
        timezone: props.timezone,
        canEdit: props.editable,
    });

    if (props.categoryName !== null && props.categoryName !== '') {
        rows.unshift({ key: 'category', label: t('item.show.category'), value: props.categoryName });
    }

    return rows;
});

/*
 * Serien ([[ADR-0115 Seriefält]] § 11, issue 620): ett klick på raden öppnar
 * panelen, och *Add value* på en tom rad öppnar dialogen direkt. Panelen,
 * dialogen och bekräftelsen ägs här; rutnätet är den enda ytan som har både
 * seriens rad och dess öppnare.
 */
const panelOpen = ref(false);
const panelField = ref(null);
const panelTrigger = ref(null);
const seriesRefresh = ref(0);

const dialogOpen = ref(false);
const dialogField = ref(null);
const editingPoint = ref(null);
const dialogTrigger = ref(null);

const deleteOpen = ref(false);
const deletePoint = ref(null);

const deletion = useForm({});

function openPanel(row, event) {
    // Ett gammalt raderingsfel hör inte till en panel som öppnas på nytt.
    deletion.clearErrors();
    panelField.value = { id: row.fieldId, label: row.label };
    panelTrigger.value = event?.currentTarget ?? null;
    panelOpen.value = true;
}

function closePanel() {
    panelOpen.value = false;
}

function openAdd(row, event) {
    dialogField.value = { id: row.fieldId, label: row.label };
    editingPoint.value = null;
    dialogTrigger.value = event?.currentTarget ?? null;
    dialogOpen.value = true;
}

/*
 * Från panelen: panelen vet vilket fält den visar, men dialogen får sitt eget
 * `dialogField`. Öppnaren ligger inne i panelen och stängs med den, så fokus
 * återställs inte till en knapp som inte längre finns.
 */
function openAddFromPanel() {
    dialogField.value = panelField.value;
    editingPoint.value = null;
    dialogTrigger.value = null;
    dialogOpen.value = true;
}

function openEdit(point) {
    dialogField.value = panelField.value;
    editingPoint.value = point;
    dialogTrigger.value = null;
    dialogOpen.value = true;
}

function closeDialog() {
    dialogOpen.value = false;
    editingPoint.value = null;
}

function onSaved() {
    // Panelen ligger kvar och hämtar om listan; rutnätets rad ritas om ur
    // sidans nya props när servern har svarat.
    seriesRefresh.value += 1;
}

function askDelete(point) {
    deletePoint.value = point;
    deleteOpen.value = true;
}

function cancelDelete() {
    deleteOpen.value = false;
    deletePoint.value = null;
}

function confirmDelete() {
    const url = `/containers/${props.containerUlid}/items/${props.item.ulid}/fields/${panelField.value.id}/points/${deletePoint.value.id}`;

    deletion.clearErrors();

    deletion.delete(url, {
        preserveScroll: true,
        onSuccess: () => {
            deleteOpen.value = false;
            deletePoint.value = null;
            seriesRefresh.value += 1;
        },
        // Ett domänfel blir ett formulärfel, och dialogen stängs så felet
        // syns i panelen: den ligger annars över ytan som bär raden.
        onError: () => {
            deleteOpen.value = false;
            deletePoint.value = null;
        },
    });
}
</script>

<template>
    <dl v-if="fields.length > 0" class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div v-for="field in fields" :key="field.key">
            <dt class="text-sm text-ink-muted">{{ field.label }}</dt>
            <dd v-if="field.type === 'boolean'" class="text-ink">
                <UiCheckbox
                    v-if="editable"
                    :id="`${field.key}-value`"
                    :key="`${field.key}-${renderTick}`"
                    :model-value="field.checked"
                    :disabled="pendingField !== null"
                    @update:model-value="(checked) => emit('toggle', field.fieldId, checked)"
                >
                    <span class="sr-only">{{ field.label }}: </span>{{ field.value }}
                </UiCheckbox>

                <span
                    v-else
                    role="checkbox"
                    :aria-checked="field.checked ? 'true' : 'false'"
                    aria-disabled="true"
                    :aria-label="`${field.label}: ${field.value}`"
                    class="flex min-h-11 items-center gap-2"
                >
                    <input :id="`${field.key}-value`" type="checkbox" :checked="field.checked" disabled tabindex="-1" aria-hidden="true" class="size-4 shrink-0 accent-accent opacity-50">
                    {{ field.value }}
                </span>
            </dd>
            <dd v-else-if="field.segments" class="whitespace-pre-line break-words text-ink">
                <!--
                    Ett textvärde med en länk ritas av `LinkedText.vue`:
                    adresser i ny flik, en itemlänk läsaren får öppna i samma
                    flik, och en itemlänk hon inte får öppna struken — allt
                    utan `v-html` (M134 · issue 648 · [[ADR-0120 Länkar
                    mellan items i fler fält]] § 4).
                -->
                <LinkedText
                    :text="field.value"
                    :links="field.links"
                    class="[&_a]:text-accent [&_a]:underline [&_a]:[overflow-wrap:anywhere] [&_a]:break-all"
                />
            </dd>
            <!--
                En serie: det senaste värdet med datum och klockslag öppnar
                panelen. En tom serie ritas bara för den som får ändra itemet
                — regeln bor i `customFieldRows()` — och bär då *Add value*.
            -->
            <dd v-else-if="field.type === 'series'" class="text-ink">
                <button
                    v-if="field.latest"
                    type="button"
                    class="flex min-h-11 w-full items-center text-left text-ink underline-offset-2 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                    :aria-label="t('item.series.open_label', { label: field.label })"
                    @click="openPanel(field, $event)"
                >
                    {{ field.value }}
                </button>

                <UiButton v-else variant="secondary" size="compact" @click="openAdd(field, $event)">
                    {{ t('item.series.add') }}
                </UiButton>
            </dd>
            <dd v-else class="text-ink">{{ field.value }}</dd>
        </div>
    </dl>
    <p v-if="error" role="alert" class="text-body text-danger">{{ error }}</p>

    <template v-if="containerUlid !== null">
        <FieldSeriesPanel
            :open="panelOpen"
            :container-ulid="containerUlid"
            :item-ulid="item.ulid"
            :field="panelField"
            :can-edit="editable"
            :timezone="timezone"
            :trigger="panelTrigger"
            :refresh-key="seriesRefresh"
            :error="deletion.errors.value"
            @close="closePanel"
            @add="openAddFromPanel"
            @edit="openEdit"
            @delete="askDelete"
        />

        <FieldSeriesValueDialog
            :open="dialogOpen"
            :container-ulid="containerUlid"
            :item-ulid="item.ulid"
            :field="dialogField"
            :point="editingPoint"
            :timezone="timezone"
            :trigger="dialogTrigger"
            @close="closeDialog"
            @saved="onSaved"
        />

        <UiConfirmDialog
            :open="deleteOpen"
            :heading="t('item.series.delete_heading')"
            :body="t('item.series.delete_body')"
            :confirm-label="t('item.series.delete')"
            tone="danger"
            :pending="deletion.processing"
            @confirm="confirmDelete"
            @cancel="cancelDelete"
        />
    </template>
</template>
