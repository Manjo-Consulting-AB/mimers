<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import UiConfirmDialog from './UiConfirmDialog.vue';
import { formatByteSize } from './attachmentPresentation.js';
import { canDeleteExport, canDownloadExport, exportStatus, isExpiredExport, isOpenExport } from './exportPresentation.js';
import { useRelativeDate } from '../composables/useRelativeDate.js';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * En rad i exportlistan, se issue 67c § Beslut 3, 4, 5 och 6, och issue 564.
 *
 * Raden bär exakt vad App\Http\Resources\ExportResource svarar med — samma
 * sex nycklar som `/api` — och formulerar dem: statusen i ord, när exporten
 * beställdes, hur stor den blev, när filen försvinner och länken som hämtar
 * den. Ingen egen form av en exportrad, och ingen sträng i den här filen
 * (Beslut 8).
 *
 * **Issue 564 ger raden ett ord och en tid** ([[M109 Återkopplingen i
 * exportflödet]]). `pending` och `running` heter båda *Generating*, och raden
 * säger under statusen att exporten genereras, med en snurra som är
 * `aria-hidden` och står still under `motion-reduce`. Beställningstiden och
 * utgångstiden skrivs av datumregeln — `eventDate()` för ett minne och
 * `absoluteDateTime()` för en framtid — aldrig här; `DatumregelTest` fäller
 * en egen formatering i en komponent. Statusordet står i en `aria-live`-yta,
 * så att en statusändring läses upp en gång: Vue skriver bara om textnoden när
 * strängen faktiskt ändras, och pollningen upprepar därför ingenting.
 *
 * **"Försvann" är utgången eller gallrad, inte misslyckad.** En rad som
 * genereras har ingen nedladdning och ingen radering; en misslyckad rad
 * behåller sin röda ram och har ingen nedladdning, och säger ingenting om
 * någon äldre exports utgångstid — *Available until* hör bara en färdig och
 * ännu giltig rad till.
 *
 * **Statusen kommer ur `exportStatus()` och inte ur kolumnen** (Beslut 5): en
 * `ready` rad vars `expires_at` passerat är utgången redan innan gallringen
 * satt kolumnen till `expired`, och läsaren ska se samma sak i båda fallen.
 * Valet av nyckel bor i resources/js/components/exportPresentation.js, så att
 * det går att pröva utan en mall.
 *
 * **Storleken visas när den finns** (Beslut 6). `byte_size` är null tills
 * jobbet packat påsen, och raden utelämnas då helt — aldrig som noll byte.
 * Formateringen är `formatByteSize`, som speglar serverns
 * `Number::fileSize()` rad för rad (issue 60a § Beslut 6): samma fil visar
 * samma storlek här och i en kvotmening.
 *
 * **En misslyckad rad göms inte** (Beslut 3). Den ritas som misslyckad och
 * utan nedladdningslänk; vägen vidare är knappen ovanför listan, som är
 * öppen så fort ingen rad packas.
 *
 * **Nedladdningen är en vanlig `<a>`** till `/exports/{ulid}/download`, den
 * rutt som finns sedan 41b. Den klickas i en webbläsare och lämnar inga
 * JSON-fel — ingen Inertia-visit, ingen ny rutt och ingen kopia av
 * App\Http\Controllers\ExportDownloadController.
 */
const props = defineProps({
    /* En rad ur App\Http\Resources\ExportResource. */
    row: { type: Object, required: true },
    /*
     * Radens egen raderingsrutt (issue 1564, 1932): containerns export svarar
     * `/containers/{ulid}/exports/{ulid}` och kontoexporten
     * `/settings/account-exports/{ulid}`. Raden bygger den inte själv, så
     * samma komponent kan rita båda listorna ([[ADR-0098 Kontoexporten]]).
     */
    deleteUrl: { type: String, required: true },
});

const { t } = useTranslations();
const { eventDate, absoluteDateTime } = useRelativeDate();

/*
 * Raderingen (issue 1564). Allt utom en rad som packas har knappen, och frågan
 * går genom UiConfirmDialog. En aktiv export tar filen med sig och kan inte
 * återställas, och det säger frågan. Någon papperskorg finns inte (ADR-0008
 * § Uppföljning 2026-09-26). En utgången eller misslyckad rad försvinner bara
 * ur listan.
 */
const confirming = ref(false);
const deleteTrigger = ref(null);
const deleting = ref(false);

const deletable = computed(() => canDeleteExport(props.row));

function openDelete(element) {
    deleteTrigger.value = element;
    confirming.value = true;
}

function destroy() {
    router.delete(props.deleteUrl, {
        preserveScroll: true,
        onStart: () => { deleting.value = true; },
        onFinish: () => {
            deleting.value = false;
            confirming.value = false;
        },
    });
}

/*
 * Slaget som etikett; `binder` heter `pdf_binder` i katalogen (SprakTest), och
 * en kontoexport (issue 1932) har sin egen nyckel.
 */
const kindKey = computed(() => {
    if (props.row.kind === 'binder') {
        return 'export.kind.pdf_binder';
    }

    if (props.row.kind === 'account') {
        return 'export.kind.account';
    }

    return 'export.kind.zip';
});

/* En pärm om ett item bär itemets namn (issue 447): *PDF binder · {item}*. */
const kindLabel = computed(() => (props.row.kind === 'binder' && props.row.item
    ? t('export.kind.pdf_binder_item', { item: props.row.item.name })
    : t(kindKey.value)));

const status = computed(() => exportStatus(props.row));

/* En rad som genereras bär hinten och snurran — `pending` och `running`. */
const generating = computed(() => isOpenExport(props.row));

/* Beställningstiden: ett minne, alltså `eventDate()` med klockslag. */
const orderedAt = computed(() => eventDate(props.row.created_at).text);

/* Utgångstiden: en framtid, alltså ett absolut datum med klockslag. */
const availableUntil = computed(() => absoluteDateTime(props.row.expires_at));

/* Null när jobbet inte packat påsen än — då ritas ingen storleksrad alls. */
const size = computed(() => formatByteSize(props.row.byte_size));

const downloadable = computed(() => canDownloadExport(props.row));

/* Utgångstiden gäller bara en färdig och ännu giltig rad. */
const showAvailableUntil = computed(() => props.row.status === 'ready' && ! isExpiredExport(props.row));
</script>

<template>
    <li class="flex flex-col gap-1 rounded border px-4 py-2 text-sm" :class="status === 'failed' ? 'border-red-300 bg-red-50' : 'border-slate-300 bg-white'">
        <span class="text-xs font-semibold uppercase text-slate-600">{{ kindLabel }}</span>

        <span class="font-medium text-slate-800" aria-live="polite" aria-atomic="true">{{ t(`export.status.${status}`) }}</span>

        <span v-if="generating" class="flex items-center gap-2 text-xs text-slate-600">
            <span
                aria-hidden="true"
                class="inline-block h-4 w-4 animate-spin rounded-full border-2 border-slate-300 border-t-slate-600 motion-reduce:animate-none"
            ></span>
            {{ t('export.generating_hint') }}
        </span>

        <span class="text-xs text-slate-600">
            {{ t('export.created_at', { date: orderedAt }) }}
        </span>

        <span v-if="size !== null" class="text-slate-700">{{ t('export.size', { size }) }}</span>

        <span v-if="showAvailableUntil" class="text-xs text-slate-600">{{ t('export.available_until', { date: availableUntil }) }}</span>

        <a
            v-if="downloadable"
            :href="`/exports/${row.ulid}/download`"
            class="inline-flex min-h-11 items-center self-start font-medium text-blue-700 hover:underline"
        >
            {{ t('export.download') }}
        </a>

        <button
            v-if="deletable"
            type="button"
            :disabled="deleting"
            class="inline-flex min-h-11 items-center self-start rounded-control border border-danger px-3 text-body font-medium text-danger hover:bg-danger-soft disabled:opacity-50"
            @click="openDelete($event.currentTarget)"
        >
            {{ t('export.delete') }}
        </button>

        <UiConfirmDialog
            v-if="deletable"
            :open="confirming"
            :heading="t('export.delete_heading')"
            :body="downloadable ? t('export.delete_body_active') : t('export.delete_body_inactive')"
            :confirm-label="t('export.delete')"
            tone="danger"
            :pending="deleting"
            :trigger="deleteTrigger"
            @confirm="destroy"
            @cancel="confirming = false"
        />
    </li>
</template>
