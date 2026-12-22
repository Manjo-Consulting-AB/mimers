<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import ContainerLayout from '../../layouts/ContainerLayout.vue';
import AttachmentRowActions from '../../components/AttachmentRowActions.vue';
import AttachmentViewer from '../../components/AttachmentViewer.vue';
import AttachmentUploadQueue from '../../components/AttachmentUploadQueue.vue';
import DocumentFilterBar from '../../components/DocumentFilterBar.vue';
import DocumentFilterColumn from '../../components/DocumentFilterColumn.vue';
import ItemTargetPicker from '../../components/ItemTargetPicker.vue';
import ItemViewSwitch from '../../components/ItemViewSwitch.vue';
import LinkedText from '../../components/LinkedText.vue';
import StorageBar from '../../components/StorageBar.vue';
import UiBadge from '../../components/UiBadge.vue';
import UiConfirmDialog from '../../components/UiConfirmDialog.vue';
import UiCard from '../../components/UiCard.vue';
import UiIcon from '../../components/UiIcon.vue';
import UiInput from '../../components/UiInput.vue';
import UiSelect from '../../components/UiSelect.vue';
import { attachmentPreview, financesTabUrl, formatByteSize } from '../../components/attachmentPresentation.js';
import { documentFilterQuery } from '../../components/documentFilter.js';
import { formatDateOnly } from '../../components/itemPresentation.js';
import { useFormat } from '../../composables/useFormat.js';
import { useInlineCreate } from '../../composables/useInlineCreate.js';
import { useRelativeDate } from '../../composables/useRelativeDate.js';
import { useTranslations } from '../../composables/useTranslations.js';

defineOptions({
    layout: (props) => [
        [AppLayout, { create: props.create }],
        [ContainerLayout, { hero: 'compact', container: props.container, can: props.can }],
    ],
});

/*
 * Containerns dokumentflik — se issue 178 · [[ADR-0050 Desktopdesignen]]
 * § 12–15 och `docs/Design/dokument.png`.
 *
 * Sidan ligger i ContainerLayout och bär den prop layouten kräver: `container`
 * ur App\Http\Resources\ContainerResource — samma kontrakt som översikten,
 * itemlistan, uppgiftsfliken, kostnaderna och historiken. Hjälten är `compact`
 * som på varje flik utom översikten (issue 170), och `can` bär hjältens
 * *Redigera container*.
 *
 * **Sidan räknar ingenting** ([[ADR-0024 Tunna controllers och actions]]).
 * Listan kommer färdig ur App\Actions\Attachment\ListContainerAttachments —
 * filtrerad, sorterad och paginerad — och lagringsstapelns två tal ur
 * `usage_counter` och planen. Vyn ritar, formaterar och länkar.
 *
 * **Filtret ritas ur `filter`-proppen, och växelns länkar ur samma propp.**
 * Servern har redan läst querysträngen en gång, och vyn läser den inte igen:
 * en länk byggd på adressens råtext hade kunnat bära med sig ett värde servern
 * kastade (`?kind=video`), och då pekar fältet på ett filter listan inte
 * tillämpade. Det är samma konstruktion som filterraden i itemlistan
 * (issue 59a § Beslut 1 och 3).
 *
 * **Lista eller rutnät är ett KLIENTLÄGE** (Beslut 2). `?view=grid` står i
 * adressen — så läget går att länka till, och en omladdning landar i samma
 * vy — men servern läser den inte: samma rader svaras ut oavsett, och den
 * enda skillnaden är hur de ritas. Det är därför `view` läses ur
 * `page.url` här och inte kommer som en propp, till skillnad från `filter`:
 * ett läge som ändrar SVARET hör på servern, ett som bara ändrar ritningen hör
 * i klienten. Växelns komponent (ItemViewSwitch, issue 154) får det lästa
 * läget som `current` och läser aldrig adressen själv.
 *
 * **Ett läge behåller filtret, och ett filter behåller läget.** Växelns länkar
 * bär `filter`-proppen, och sidnumreringen bär båda — en `?page=2` som tyst
 * bytte fråga mitt i en listning är samma fel som `?page=2` utan period på
 * kostnadsfliken (issue 176).
 *
 * **`variants` och `inlineEnabled` ritar förhandsvisningen.** Rutnätet ritar
 * en miniatyr bara när `thumb`-varianten FINNS — en `<img>` mot en bilaga utan
 * derivat är 404 (issue 19a § Beslut 5) — och varken miniatyr eller filram
 * när filerna levereras som `attachment` (issue 61a § Beslut 2). Regeln bor i
 * `attachmentPreview()` i attachmentPresentation.js, samma funktion som
 * itemets bilagesektion använder: två grenar för samma sak glider isär, och
 * den ena hade ritat en trasig bild.
 *
 * **Uppladdningen sker här** (issue 1167 och 2000 · [[ADR-0074 Registrering
 * i vyn]] § 1–3 och tillägget 2026-12-01). Släppytan och itemväljaren är rad
 * noll mellan verktygsraden och listan, och bara när `items` inte är tom: en
 * yta utan item att ladda upp till är en död yta (issue 174 § Beslut 5).
 * Sedan issue 2000 står kön direkt på fliken i stället för inuti ett
 * infällbart formulär: ytan syns alltid, och filer kan väljas eller släppas
 * innan ett item är valt. De väntar då i kön och väljaren öppnas. Överst står
 * itemväljaren — en `<details>` som platsknappen på *To do* (issue 360) — och
 * under den AttachmentUploadQueue (issue 1166) med det valda itemets ULID,
 * `null` tills ett item är valt, `auto-start` och `wait-for-item`. Har
 * containern exakt ett item är det förvalt, och valet står kvar så länge
 * sidan är öppen. Uppladdningen går till itemets `attachments` och svaret är
 * `back()`, så färska props landar här. Kön står kvar efter uppladdningen.
 *
 * **Markeringen:** ULID:erna i `attachments.data` jämförs före och efter varje
 * `uploaded`. Nya rader får `bg-accent-soft` i 2000 ms. Kom ingen ny rad med —
 * filtret eller sidnumreringen döljer den — säger `uploaded_hidden` det.
 * Plusknappen (`create`) leder fortfarande till itemets bilageflik; dess mål
 * avgörs efter M55 (ADR-0074 § 7).
 *
 * **Rubrikraden bär ikon, rubrik och underrad; lagringsstapeln och knappen
 * står till höger om den** (M24, testarnas fynd 2026-10-03 ·
 * `docs/Design/dokument.png`). Underraden namnger containern, och ikonen är
 * dekor. Sorteringen bor i verktygsraden över listan — den är en fråga om
 * LISTAN och inte ett filter på den — och ett val ställer samma fråga som
 * sidnumreringen, utan `page`. *Senast öppnade* är ett kort med miniatyrer,
 * och en miniatyr ritas bara när `hasThumb` är sann (servern har prövat att
 * `thumb`-varianten finns); annars filikonen, aldrig en trasig bild.
 *
 * **Filterkolumnen och sökfältet (M24 · issue 217, Beslut 1–6).** Över `lg:` står
 * filterkolumnen till vänster (DocumentFilterColumn) och listan till höger;
 * under `lg:` är kolumnen gömd och filterbaren från issue 178 står kvar orörd
 * — mobilen behåller enkelvalet. Sökfältet ligger i verktygsraden över listan,
 * och Enter ställer samma fråga som ett kryss i kolumnen: en GET mot samma
 * rutt, utan `page`. Tomtexten räknar också `q` (issue 217 § Beslut 6), så en
 * träff säger `empty_filtered`.
 *
 * **Ingen sträng i JavaScript** (issue 52 · [[ADR-0013 Språk och i18n]]):
 * rubriken, flikens namn i webbläsaren, filterfältets ord, tabellrubrikerna,
 * tomtexterna, sidnumreringen och lagringsstapelns meningar kommer ur `t()`.
 * Typens tre ord är `item.attachment.kind.*` — samma ord som raden bär.
 *
 * **Radens *Move…*, *Copy…* och *Back to Inbox*** (issue 243 och 244 ·
 * [[ADR-0053 Flytt och kopiering]] § 2, [[ADR-0054 Inboxen]] § 6). Här möts
 * rader från flera items, så grinden är radens EGEN: `row.can.delete` ritar
 * flytten — den som får radera bilagans item får flytta den — och kopian står
 * på varje rad, för en kopia rör inte originalet och raden syns bara för den
 * som får läsa itemet. Flaggan kommer ur kontrollern
 * (`ContainerDocumentController`), och rutten prövar samma grind på nytt.
 * Flytten och kopian öppnar ItemTargetPicker (issue 242) och postar valet som
 * `target` i radens kropp; *Back to Inbox* går till användarens egen inbox och
 * har ingen kropp. Ett fel ritas på raden.
 */
const props = defineProps({
    /* Containern ur App\Http\Resources\ContainerResource. */
    container: { type: Object, required: true },
    /*
     * Sant när containern är en inbox (M27 · issue 244, ADR-0054 § 1).
     * *Back to Inbox* ritas då inte på raderna — bilagan är redan där, och
     * rutten hade svarat 422 `attachment.already_in_inbox`.
     */
    containerIsInbox: { type: Boolean, default: false },
    /*
     * `{ update }` — hjältens *Redigera container*. Flaggan är serverns svar
     * på samma policyfråga som rutten `PATCH /containers/{container}` ställer.
     */
    can: { type: Object, default: null },
    /*
     * En sida bilagor ur App\Actions\Attachment\ListContainerAttachments,
     * med sitt item bredvid resursens fält. Formen är Laravels paginator, så
     * `data`, `current_page` och `last_page` kommer rakt igenom.
     */
    attachments: { type: Object, required: true },
    /* Bilagans ULID → de derivatvarianter som finns. */
    variants: { type: Object, required: true },
    /* Sant när användarfiler levereras från en egen origin (issue 61a). */
    inlineEnabled: { type: Boolean, required: true },
    /*
     * Filtret så som servern tillämpade det:
     * `{q, kind, item, uploader, from, to, sort}` — listorna är `[]` när
     * gruppen inte filtrerar (issue 216 § Beslut 4).
     */
    filter: { type: Object, required: true },
    /*
     * Filterfältets alternativ: `{items, uploaders, kinds, total}`, allt ur
     * serverns omfång och med antalen (issue 216 § Beslut 6).
     */
    filterOptions: { type: Object, required: true },
    /* Användarens egna senast öppnade filer i containern, nyast först. */
    recentOpens: { type: Array, required: true },
    /* Lagringsstapelns konto och tal, eller null när inget konto finns. */
    storage: { type: Object, default: null },
    /* Items användaren får skapa en bilaga på, `{ulid, name}`. */
    items: { type: Array, required: true },
    /*
     * Plusknappens mål på den här fliken (M28 · testarnas fynd 2026-10-07):
     * en meny med samma items som `items` — ett val leder till itemets
     * bilageflik. Servern bygger den ur samma lista, så samma grindar gäller,
     * och en tom lista ger `null`: ingen meny, ingen knapp.
     */
    create: { type: Object, default: null },
    /* Största tillåtna filstorlek i byte — samma tak som bilagefliken. */
    maxUploadBytes: { type: Number, required: true },
});

const { t } = useTranslations();
const { eventDate } = useRelativeDate();
const page = usePage();
const { formatLocale, formatSignedAmount } = useFormat();

const base = computed(() => `/containers/${props.container.ulid}/documents`);

/*
 * Registreringen i vyn (issue 1167). `uploading` säger om kön har en fil i
 * luften; markeringen och `uploaded_hidden` läser den.
 */
const uploading = ref(false);

/* Itemet filerna laddas upp till, eller null. Ett enda item är förvalt. */
const selectedItem = ref(props.items.length === 1 ? props.items[0] : null);
const itemMenu = ref(null);

/* Rad noll och kön, så att plusknappen och `N` kan rulla fram och fokusera. */
const createBox = ref(null);
const queue = ref(null);

/*
 * Plusknappen och `N` (issue 1400, 1999 och 2000 · [[ADR-0074 Registrering i
 * vyn]] § 7). Klicket kommer upp genom useInlineCreate, för knappen ägs av
 * skalet och ytan av sidan. Rad noll rullas in i bilden — på mobilen sitter
 * knappen längst ned — och får fokus: itemväljarens `summary` när inget item
 * är valt, annars filfältet i kön, som är det första som behövs när itemet
 * redan är givet.
 */
const { onRequest } = useInlineCreate();

onRequest(async () => {
    await nextTick();

    createBox.value?.scrollIntoView({ block: 'nearest' });

    if (selectedItem.value === null) {
        itemMenu.value?.querySelector('summary, input, select, textarea, button')?.focus();
    } else {
        queue.value?.focus();
    }
});

function chooseItem(option) {
    selectedItem.value = option;
    itemMenu.value.open = false;
}

/*
 * Filerna lämnades innan ett item var valt (issue 2000 · [[ADR-0074
 * Registrering i vyn]] § Tillägg 2026-12-01): väljaren öppnas och fokus går
 * till första itemet, så att valet kan göras direkt — och då startar kön.
 */
async function openItemMenu() {
    await nextTick();

    if (itemMenu.value === null) {
        return;
    }

    itemMenu.value.open = true;
    itemMenu.value.querySelector('li button')?.focus();
}

function closeItemMenu(event) {
    if (event.key !== 'Escape' || ! itemMenu.value.open) {
        return;
    }

    itemMenu.value.open = false;
    itemMenu.value.querySelector('summary')?.focus();
    event.preventDefault();
    event.stopPropagation();
}

/*
 * Markeringen. `known` är ULID:erna vi senast såg i listan; den följer
 * sidan när den byter fråga (filter, sida), men inte under en uppladdning —
 * då är det just `uploaded` som jämför före och efter.
 */
const highlight = ref([]);
const hiddenNotice = ref(false);
let highlightTimer = null;
let known = new Set(props.attachments.data.map((row) => row.ulid));

watch(() => props.attachments.data, (rows) => {
    if (! uploading.value) {
        known = new Set(rows.map((row) => row.ulid));
    }
});

async function onUploaded() {
    const before = known;

    await nextTick();

    const current = props.attachments.data.map((row) => row.ulid);
    const added = current.filter((ulid) => ! before.has(ulid));

    known = new Set(current);
    clearTimeout(highlightTimer);

    if (added.length === 0) {
        highlight.value = [];
        hiddenNotice.value = true;

        return;
    }

    hiddenNotice.value = false;
    highlight.value = added;
    highlightTimer = setTimeout(() => {
        highlight.value = [];
    }, 2000);
}

onBeforeUnmount(() => clearTimeout(highlightTimer));

/*
 * Läget ur adressen. Bara `grid` är ett eget läge: listan är förvalet och
 * skrivs utan `view`, samma val som *Lista* i itemlistans växel och
 * översiktsfliken gör med `tab` (issue 100 och 102).
 */
const view = computed(() => {
    const url = page.url;
    const query = url.includes('?') ? url.slice(url.indexOf('?') + 1) : '';

    return new URLSearchParams(query).get('view') === 'grid' ? 'grid' : 'list';
});

/*
 * Sökfältet i verktygsraden (issue 217 § Beslut 4). Fältet speglas ur `filter.q` med
 * `watch` och inte bara vid montering: servern är den som avgör vad som
 * gäller, och efter en bakåtknapp eller en omladdning ska fältet visa den
 * fråga listan svarade på. Enter skickar `q` på samma sätt som ett kryss i
 * filterkolumnen (issue 217 § Beslut 3): en GET utan `page`, med läget kvar.
 */
const q = ref('');
const searchPending = ref(false);

watch(
    () => props.filter,
    (filter) => { q.value = filter.q ?? ''; },
    { immediate: true, deep: true },
);

function submitSearch() {
    const params = new URLSearchParams(
        documentFilterQuery({ ...props.filter, q: q.value }, view.value),
    );

    router.get(`${base.value}?${params.toString()}`, {}, {
        preserveState: true,
        preserveScroll: true,
        onStart: () => { searchPending.value = true; },
        onFinish: () => { searchPending.value = false; },
    });
}

/*
 * Växelns två lägen, i ritad ordning: det FÖRSTA är förvalet. Varje läges
 * adress byggs ur samma funktion som resten av sidan, så länkarna bär exakt
 * det filter servern tillämpade.
 */
const views = computed(() => {
    const listQuery = documentFilterQuery(props.filter, null);
    const gridQuery = documentFilterQuery(props.filter, 'grid');

    return [
        {
            key: 'list',
            label: t('container.documents.view_list'),
            href: listQuery === '' ? base.value : `${base.value}?${listQuery}`,
        },
        {
            key: 'grid',
            label: t('container.documents.view_grid'),
            href: `${base.value}?${gridQuery}`,
        },
    ];
});

/*
 * Sidnumreringen. Adressen byggs här och inte ur paginatorns `next_page_url`:
 * den bär varken filtret eller läget, och en sida två hade då tyst bytt fråga
 * — samma skäl och samma grepp som pageUrl() i Costs.vue (issue 176).
 */
const pageUrl = (number) => {
    const params = new URLSearchParams(documentFilterQuery(props.filter, view.value));

    params.set('page', String(number));

    return `${base.value}?${params.toString()}`;
};

/*
 * Sorteringarna, i samma ordning som serverns `SORTS`. Listan är fast och
 * ingen propp: `sort` kan bara anta de fyra värdena, och en väljare byggd ur
 * svaret hade tappat ett läge ingen lista använt ännu — samma skäl som
 * `kinds` i filterfältet.
 */
const sorts = ['newest', 'oldest', 'name', 'size'];

/* Vänteläget för sorteringsvalet (issue 68a § Beslut 4 och 5). */
const sortPending = ref(false);

/*
 * Ett val i sorteringen (Beslut 6). Samma fråga som pageUrl() ställer, men
 * utan `page`: ett nytt sorteringsval är en ny ordning och börjar på sida ett
 * — en kvarvarande `?page=3` hade visat en tom sida för en lista som bara har
 * en. Läget bärs med, så en sortering i rutnätet inte tyst byter till listan,
 * och förvalet `newest` lämnas UTANFÖR strängen: en URL utan brus går att
 * läsa och dela.
 */
function changeSort(value) {
    // Det nya värdet läggs i `filter` innan strängen byggs: `newest` är
    // förvalet och faller då bort av sig själv, som i varje annan adress här.
    const params = new URLSearchParams(
        documentFilterQuery({ ...props.filter, sort: value }, view.value),
    );

    router.get(`${base.value}?${params.toString()}`, {}, {
        preserveScroll: true,
        onStart: () => { sortPending.value = true; },
        onFinish: () => { sortPending.value = false; },
    });
}

/* Itemets bilageflik (issue 60): där en bilaga laddas upp och tas bort. */
const itemUrl = (row) => `/containers/${props.container.ulid}/items/${row.item.ulid}?tab=attachments`;

/* Filen själv, genom appens leveransrutt (issue 19a): rutten prövar `view`. */
const fileUrl = (ulid) => `/files/${ulid}`;

/*
 * Bilagans transaktioner leder till radens item på fliken *Finances* (issue
 * 573 · [[ADR-0109 Bilagor på transaktioner]] § Riktning 12). Här möts rader
 * ur containerns items, så adressen byggs ur radens eget `item`.
 */
const transactionsUrl = (row) => financesTabUrl(props.container.ulid, row.item.ulid);

/* Radens förhandsvisning, ur samma regel som itemets bilagesektion. */
const preview = (row) => attachmentPreview(row, props.variants, props.inlineEnabled);

const size = (row) => formatByteSize(row.byte_size);

/*
 * Visaren (M57 · issue 372). En enda AttachmentViewer för hela sidan; raden
 * som visas ligger i `viewer` och visaren sätter den själv genom `open()`.
 * Namnet är en öppnare bara när filen går att visa — samma regel som på
 * itemets bilageflik — och ren text annars. Att öppna visaren loggas av
 * `/files/{ulid}` när bilden hämtas, så vyn skriver ingenting.
 *
 * **En kopplad bilaga bär raden *Transactions*** (issue 573 · [[ADR-0109
 * Bilagor på transaktioner]] § Riktning 12): beskrivning, datum och belopp för
 * bilagans levande transaktioner, ur samma `AttachmentResource` som
 * `transactions` nu fyller. raden leder till bilagans item på fliken
 * *Finances*, och samma rader ritas i visaren. Blocket ritas bara när
 * bilagan är kopplad.
 */
const viewer = ref(null);
const viewerElement = ref(null);

const viewable = (preview) => preview.image !== null || preview.frame !== null;

const viewerPreview = ref(null);

function openViewer(row, rowPreview, event) {
    viewerPreview.value = rowPreview;
    viewerElement.value?.open(row, event.currentTarget);
}

/*
 * *Recently opened* bär `mime_type` och `variants` som listraderna: en bild
 * öppnar visaren med `medium`, en PDF med PDF-ramen.
 */
const recentPreview = (open) => attachmentPreview(open, { [open.ulid]: open.variants }, props.inlineEnabled);

/* Datumet genom datumregeln och aldrig genom en egen `Intl`-formatering. */
const opened = (row) => eventDate(row.created_at).text;
const openedAt = (open) => eventDate(open.opened_at).text;

/*
 * Tomtexten (issue 217 § Beslut 6). `hasFilter` räknar också `q`: en sökning utan träff är
 * ett svar om FRÅGAN och ska säga `empty_filtered`, inte `empty`.
 * Sorteringen räknas INTE — en ordning är ingen fråga, och `sort=oldest` på en
 * tom container ska inte påstå att ett filter gömmer innehållet.
 */
const hasFilter = computed(() =>
    (props.filter.q ?? '') !== ''
    || props.filter.kind.length > 0
    || props.filter.item.length > 0
    || props.filter.uploader.length > 0
    || (props.filter.from ?? '') !== ''
    || (props.filter.to ?? '') !== '',
);

/*
 * Flytten, kopian och *Back to Inbox* (issue 243 och 244). Raden bär sin ULID
 * och sitt verb, och `picked` håller dem kvar till POST:en är skickad —
 * `chooseTarget()` läser dem ur argumentet och aldrig ur en ref som
 * stängningen kan ha nollställt medan anropet är i luften. Verbet är det
 * bokstavliga suffixet i adressen — `move`, `copy` och `inbox` — och står i en
 * tabell, så att en fjärde handling inte kan råka bli `/move`.
 */
const ROW_ACTIONS = { move: '/move', copy: '/copy', inbox: '/inbox' };

const rowActionUrl = (row, action) => `/containers/${props.container.ulid}/items/${row.item.ulid}/attachments/${row.ulid}${ROW_ACTIONS[action]}`;

const pickerOpen = ref(false);
const pickerTrigger = ref(null);
const pickerHeading = ref('');
const picked = ref(null);

/* Radens vänteläge och radens fel — en rad i taget, som raderingen. */
const actionPending = ref(null);
const actionError = ref(null);

function openPicker(row, action, event) {
    picked.value = { row, action };
    pickerTrigger.value = event.currentTarget;
    pickerHeading.value = action === 'copy'
        ? t('item.attachment.copy_heading')
        : t('item.attachment.move_heading');
    pickerOpen.value = true;
}

/* Väljaren stängdes — ett val eller Esc, samma väg. */
function closePicker() {
    pickerOpen.value = false;
    picked.value = null;
}

/*
 * Valet ur väljaren. Målet postas som `target`; svaret är `back()` med
 * färska props, så listan speglar serverns svar och raden flyttar bort ur
 * vyn när den lämnat itemet. Ett kvotfel kommer som fältfel på `attachment`,
 * ett 403 fångas av `onHttpException` — `false` stänger av Inertias egen
 * felruta, så felet hamnar på raden och inte mitt över sidan.
 */
function chooseTarget(target) {
    const { row, action } = picked.value;

    router.post(rowActionUrl(row, action), { target: target.ulid }, {
        preserveScroll: true,
        onStart: () => {
            actionPending.value = row.ulid;
            actionError.value = null;
        },
        onFinish: () => { actionPending.value = null; },
        onError: (errors) => {
            actionError.value = { ulid: row.ulid, message: errors.attachment };
        },
        onHttpException: (response) => {
            actionError.value = {
                ulid: row.ulid,
                message: response.status === 403 ? t('error.403') : t('error.generic'),
            };

            return false;
        },
    });
}

/*
 * *Back to Inbox* (M27 · issue 244, [[ADR-0054 Inboxen]] § 6). Ägaren blir
 * personkontot och dess kvot prövas (ADR-0053 § 3 och 4), så ett kvotfel
 * kommer som ett fältfel på `attachment` och ritas på raden — samma form som
 * flyttens. Kroppen är tom: målet är användarens EGEN inbox och står inte i
 * någon adress.
 */
function toInbox(row) {
    router.post(rowActionUrl(row, 'inbox'), {}, {
        preserveScroll: true,
        onStart: () => {
            actionPending.value = row.ulid;
            actionError.value = null;
        },
        onFinish: () => { actionPending.value = null; },
        onError: (errors) => {
            actionError.value = { ulid: row.ulid, message: errors.attachment };
        },
        onHttpException: (response) => {
            actionError.value = {
                ulid: row.ulid,
                message: response.status === 403 ? t('error.403') : t('error.generic'),
            };

            return false;
        },
    });
}

/*
 * *Delete* (issue 373). Raden frågar först med `UiConfirmDialog` och raderar
 * sedan på samma rutt som bilageflikens `destroy()`; svaret är `back()`, så
 * sidan landar på fliken med färska props. Felet ritas på raden, som flyttens.
 */
const destroying = ref(null);
const destroyTrigger = ref(null);

function askDestroy(row, event) {
    destroying.value = row;
    destroyTrigger.value = event.currentTarget;
}

function cancelDestroy() {
    if (actionPending.value === null) {
        destroying.value = null;
    }
}

function destroy() {
    const row = destroying.value;

    router.delete(`/containers/${props.container.ulid}/items/${row.item.ulid}/attachments/${row.ulid}`, {
        preserveScroll: true,
        onStart: () => {
            actionPending.value = row.ulid;
            actionError.value = null;
        },
        onFinish: () => {
            actionPending.value = null;
            destroying.value = null;
        },
        onError: (errors) => {
            actionError.value = { ulid: row.ulid, message: errors.attachment };
        },
        onHttpException: (response) => {
            actionError.value = {
                ulid: row.ulid,
                message: response.status === 403 ? t('error.403') : t('error.generic'),
            };

            return false;
        },
    });
}
</script>

<template>
    <Head :title="t('container.documents.title')" />

    <!--
        Rubrikraden (Beslut 1): ikonen och rubriken till vänster, lagrings-
        stapeln (§ 15) och *Lägg till dokument* (Beslut 2) till höger.
        Underraden namnger containern, och ikonen är dekor — `aria-hidden`
        — för rubriken säger redan vad ytan är.
    -->
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <UiIcon name="document" :size="24" class="size-10 shrink-0 text-accent" />

            <div>
                <h1 class="text-heading font-semibold">{{ t('container.documents.heading') }}</h1>
                <p class="text-body text-ink-muted">
                    {{ t('container.documents.subheading', { container: container.name }) }}
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <StorageBar v-if="storage" class="w-full md:w-80" :storage="storage" />
        </div>
    </div>

    <!--
        Layouten (issue 217 § Beslut 5). Filterkolumnen till vänster och listan till
        höger, över `lg:`; under `lg:` är kolumnen gömd och filterbaren från
        issue 178 står kvar orörd — mobilen behåller enkelvalet. `items-start`
        så kolumnen inte tänjs ut över en lång lista, och `lg:mt-8` så
        kolumnens överkant möter kortet *Senast öppnade* i stället för
        rubrikraden — högerkolumnens första element bär sin egen `mt-8`.
    -->
    <div class="lg:grid lg:grid-cols-[16rem_1fr] lg:items-start lg:gap-6">
        <DocumentFilterColumn
            class="hidden lg:block lg:mt-8"
            :container-ulid="container.ulid"
            :filter="filter"
            :filter-options="filterOptions"
            :view="view"
        />

        <div>
        <!--
            *Senast öppnade* (Beslut 4): användarens EGNA öppningar, nyast
            först och högst fem, som ett kort med miniatyrer. Kortet ritas bara
            när det finns något att visa — en rubrik över ingenting är ett
            påstående om att något finns.

            Miniatyren ritas bara när servern säger att `thumb`-varianten finns
            (`hasThumb`): en `<img>` mot en bilaga utan derivat är 404 (issue
            19a § Beslut 5), och filerna levereras som `attachment` när
            `inlineEnabled` är falsk (issue 61a § Beslut 2). Annars filikonen,
            aldrig en trasig bild.

            Kortet är EN länk till itemets bilageflik — hela fliken leder dit,
            och den som kommer tillbaka till en fil vill se den bland sina
            andra. Itemnamnet står inte i kortet: fliken är redan itemets, och
            namnet upprepade bara var man är. Ingen *Visa alla* — någon sådan
            vy finns inte.
        -->
        <UiCard v-if="recentOpens.length > 0" class="mt-8">
            <template #heading>{{ t('container.documents.recent') }}</template>

            <ul class="grid grid-cols-2 gap-3 md:grid-cols-3 lg:grid-cols-5">
                <li v-for="open in recentOpens" :key="open.ulid">
                    <!--
                        Bild med miniatyr: miniatyren och namnet är en knapp som
                        öppnar visaren (M57 · issue 372). Annars är kortet den
                        länk till itemets bilageflik det alltid varit.
                    -->
                    <button
                        v-if="viewable(recentPreview(open))"
                        type="button"
                        class="flex min-h-11 w-full flex-col gap-2 text-left"
                        @click="openViewer(open, recentPreview(open), $event)"
                    >
                        <img
                            v-if="open.hasThumb && inlineEnabled"
                            :src="`/files/${open.ulid}?variant=thumb`"
                            :alt="open.filename"
                            class="h-24 w-full rounded object-cover"
                        >

                        <span
                            v-else
                            role="img"
                            :aria-label="t('item.attachment.file_icon')"
                            class="flex h-24 w-full items-center justify-center rounded bg-surface-sunken text-ink-subtle"
                        >
                            <UiIcon name="document" :size="24" class="size-8" />
                        </span>

                        <span class="truncate font-medium text-ink hover:underline">{{ open.filename }}</span>
                        <time :datetime="open.opened_at" class="text-meta text-ink-subtle">
                            {{ t('container.documents.opened', { date: openedAt(open) }) }}
                        </time>
                    </button>

                    <Link
                        v-else
                        :href="`/containers/${container.ulid}/items/${open.item.ulid}?tab=attachments`"
                        class="flex min-h-11 flex-col gap-2"
                    >
                        <img
                            v-if="open.hasThumb && inlineEnabled"
                            :src="`/files/${open.ulid}?variant=thumb`"
                            :alt="open.filename"
                            class="h-24 w-full rounded object-cover"
                        >

                        <span
                            v-else
                            role="img"
                            :aria-label="t('item.attachment.file_icon')"
                            class="flex h-24 w-full items-center justify-center rounded bg-surface-sunken text-ink-subtle"
                        >
                            <UiIcon name="document" :size="24" class="size-8" />
                        </span>

                        <span class="truncate font-medium text-ink">{{ open.filename }}</span>
                        <time :datetime="open.opened_at" class="text-meta text-ink-subtle">
                            {{ t('container.documents.opened', { date: openedAt(open) }) }}
                        </time>
                    </Link>
                </li>
            </ul>
        </UiCard>

        <!--
            Filterfältet (§ 12). Det står mellan kortet och verktygsraden, och
            filtret kommer ur `filter`-proppen — serverns läsning — så vyn
            håller ingenting i minnet och en omladdning landar i samma
            träfflista.

            Under `lg:` (issue 217 § Beslut 5). Över `lg:` tar filterkolumnen över, och
            den här raden är gömd — mobilen behåller sitt enkelval, och två
            filterytor för samma fråga hade glidit isär.
        -->
        <div class="lg:hidden">
            <DocumentFilterBar
                :container-ulid="container.ulid"
                :items="filterOptions.items"
                :uploaders="filterOptions.uploaders"
                :filter="filter"
            />
        </div>

        <!--
            Verktygsraden (issue 217 § Beslut 4 och 6): sökfältet till vänster,
            sorteringen och lägesväxeln till höger. Sökningen är ett `q` som
            varje annat filter, och Enter ställer samma fråga som ett kryss i
            kolumnen — en GET utan `page`. Sorteringen är en fråga om LISTAN
            och inte ett filter på den, och står därför här i stället för i
            filterfältet. Läget kommer ur adressen genom `view` — servern
            läser den inte (Beslut 2 i issue 178).
        -->
        <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
            <form role="search" class="w-full md:w-80" @submit.prevent="submitSearch">
                <label for="document-search" class="sr-only">
                    {{ t('container.documents.search_label') }}
                </label>

                <UiInput
                    id="document-search"
                    v-model="q"
                    type="search"
                    :disabled="searchPending"
                    :placeholder="t('container.documents.search_placeholder')"
                    class="w-full"
                />
            </form>

            <div class="flex flex-wrap items-center gap-3">
                <label for="document-sort" class="sr-only">{{ t('container.documents.sort_label') }}</label>

                <UiSelect
                    id="document-sort"
                    :model-value="filter.sort"
                    :disabled="sortPending"
                    @update:model-value="changeSort"
                >
                    <option v-for="value in sorts" :key="value" :value="value">
                        {{ t(`container.documents.sort_${value}`) }}
                    </option>
                </UiSelect>

                <ItemViewSwitch
                    :views="views"
                    :current="view"
                    :label="t('container.documents.view_label')"
                />
            </div>
        </div>

        <!--
            Rad noll (issue 1167 och 2000 · ADR-0074 § 1–3 och tillägget
            2026-12-01): itemväljaren och släppytan mellan verktygsraden och
            listan. Kön står direkt på fliken i stället för inuti ett
            infällbart formulär: ytan syns alltid, och en fil som väljs eller
            släpps innan ett item är valt väntar i kön medan väljaren öppnas.
        -->
        <div v-if="items.length > 0" ref="createBox" class="mt-6">
            <details ref="itemMenu" class="relative" @keydown="closeItemMenu">
                <summary
                    class="inline-flex min-h-11 cursor-pointer list-none items-center gap-2 rounded-control border border-border bg-surface px-3 text-meta font-medium text-ink hover:bg-surface-sunken"
                >
                    <span class="max-w-40 truncate">
                        {{ selectedItem === null ? t('container.documents.add_choose_item') : selectedItem.name }}
                    </span>

                    <UiIcon name="chevron-down" :size="20" class="size-5 shrink-0" />
                </summary>

                <div class="absolute left-0 z-10 mt-2 w-64 rounded-card border border-border bg-surface p-3 shadow-sm">
                    <p class="text-meta text-ink-subtle">{{ t('container.documents.add_choose_item') }}</p>

                    <ul class="mt-1 flex max-h-80 flex-col overflow-y-auto">
                        <li v-for="option in items" :key="option.ulid">
                            <button
                                type="button"
                                :aria-current="selectedItem?.ulid === option.ulid ? 'true' : undefined"
                                class="flex min-h-11 w-full items-center justify-between gap-2 rounded-control px-2 text-left text-body text-ink hover:bg-surface-sunken"
                                :class="{ 'font-semibold': selectedItem?.ulid === option.ulid }"
                                @click="chooseItem(option)"
                            >
                                <span class="truncate">{{ option.name }}</span>
                                <UiIcon v-if="selectedItem?.ulid === option.ulid" name="check" :size="16" class="size-4 shrink-0 text-accent" />
                            </button>
                        </li>
                    </ul>
                </div>
            </details>

            <AttachmentUploadQueue
                ref="queue"
                class="mt-3"
                :container-ulid="container.ulid"
                :item-ulid="selectedItem?.ulid ?? null"
                :max-upload-bytes="maxUploadBytes"
                :container-account="container.account"
                :container-is-inbox="containerIsInbox"
                auto-start
                wait-for-item
                @needs-item="openItemMenu"
                @busy="uploading = $event"
                @uploaded="onUploaded"
            />

            <p v-if="hiddenNotice" role="status" class="mt-1 text-meta text-ink-muted">
                {{ t('container.documents.uploaded_hidden') }}
            </p>
        </div>

        <!-- Två tomma lägen, och de säger olika saker: ett filter som inte
             matchar något är ett svar om FRÅGAN, en tom container ett svar om
             innehållet. -->
        <p v-if="attachments.data.length === 0" class="mt-6 text-sm text-slate-600">
            {{ hasFilter ? t('container.documents.empty_filtered') : t('container.documents.empty') }}
        </p>

        <!--
            Listan (Beslut 7), inramad i ett kort. Kolumnrubrikerna är
            `<th scope="col" role="columnheader">`, som i kostnadstabellen: en skärmläsare läser då
            cellen som "Item, Motor" i stället för att läsa tolv namn i rad.

            Ingen checkboxkolumn och ingen ⋯-meny: det finns inga massåtgärder,
            och raden har bara en åtgärd — nedladdningen, vars kolumnrubrik är
            `sr-only` därför att länkens eget ord redan säger vad den gör.
            Typen ritas som en neutral bricka; UiBadge har inga typfärger, och
            en egen färg per typ hade varit en femte färg vid sidan av tokens
            ([[ADR-0042 Designsystemet]]).

            Ramen klipper inte (inget `overflow-hidden`): radmenyn är en
            absolut panel som annars klipptes på de sista raderna, och
            AttachmentRowActions kan öppna den uppåt. Den markerade radens
            bakgrund får ändå inte sticka ut i hörnen, så den sista radens
            yttre celler rundas med ramens radie. Rundningen verkar bara i
            `border-separate`-tabeller (inte `border-collapse`), därför ligger
            radlinjerna på cellerna och markeringen på cellerna, inte på raden.
        -->
        <div v-else-if="view === 'list'" class="mt-4 rounded-card border border-border bg-surface">
            <table role="table" class="w-full border-separate border-spacing-0 text-left max-md:block">
                <thead role="rowgroup" class="max-md:sr-only">
                    <tr role="row" class="[&>th]:border-b [&>th]:border-border">
                        <th scope="col" role="columnheader" class="py-2 pl-4 pr-4 text-meta font-medium text-ink-subtle">
                            {{ t('container.documents.filename') }}
                        </th>
                        <th scope="col" role="columnheader" class="py-2 pr-4 text-meta font-medium text-ink-subtle">
                            {{ t('container.documents.type') }}
                        </th>
                        <th scope="col" role="columnheader" class="py-2 pr-4 text-meta font-medium text-ink-subtle">
                            {{ t('container.documents.item') }}
                        </th>
                        <th scope="col" role="columnheader" class="py-2 pr-4 text-meta font-medium text-ink-subtle">
                            {{ t('container.documents.date') }}
                        </th>
                        <th scope="col" role="columnheader" class="py-2 pr-4 text-meta font-medium text-ink-subtle">
                            {{ t('container.documents.size') }}
                        </th>
                        <th scope="col" role="columnheader" class="py-2 pr-4 text-meta font-medium text-ink-subtle">
                            <span class="sr-only">{{ t('container.documents.actions') }}</span>
                        </th>
                    </tr>
                </thead>

                <!--
                    Under `md` är varje fil en rad: namnet överst, övriga
                    uppgifter och åtgärderna under (M184). Samma celler med
                    annan `display`, så innehållet finns en gång i DOM.
                -->
                <tbody role="rowgroup" class="max-md:block">
                    <tr
                        role="row"
                        v-for="row in attachments.data"
                        :key="row.ulid"
                        class="max-md:flex max-md:flex-wrap max-md:items-center max-md:gap-x-4 max-md:border-b max-md:border-border max-md:px-4 max-md:py-2 max-md:last:border-b-0 md:[&>td]:border-b md:[&>td]:border-border md:last:[&>td]:border-b-0 last:[&>td:first-child]:rounded-bl-card last:[&>td:last-child]:rounded-br-card"
                        :class="{ '[&>td]:bg-accent-soft': highlight.includes(row.ulid), 'max-md:bg-accent-soft': highlight.includes(row.ulid) }"
                    >
                        <td role="cell" class="py-1 pl-4 pr-4 max-md:w-full max-md:min-w-0 max-md:p-0 max-md:[overflow-wrap:anywhere]">
                            <!--
                                Namnet och miniatyren öppnar visaren när filen
                                går att visa och är ren text annars (M57 ·
                                issue 372).
                            -->
                            <button
                                v-if="viewable(preview(row))"
                                type="button"
                                class="flex min-h-11 items-center gap-2 text-left font-medium text-ink hover:underline"
                                @click="openViewer(row, preview(row), $event)"
                            >
                                <!-- Miniatyren bara när varianten finns; annars
                                     en liten filikon, aldrig en trasig bild. -->
                                <img
                                    v-if="preview(row).display === 'thumb'"
                                    :src="preview(row).thumbnail"
                                    :alt="row.filename"
                                    class="h-8 w-8 shrink-0 rounded object-cover"
                                >

                                <span
                                    v-else
                                    role="img"
                                    :aria-label="t('item.attachment.file_icon')"
                                    class="flex size-8 shrink-0 items-center justify-center rounded bg-surface-sunken text-ink-subtle"
                                >
                                    <UiIcon name="document" :size="16" class="size-4" />
                                </span>

                                <span>{{ row.filename }}</span>
                            </button>

                            <span v-else class="flex items-center gap-2">
                                <!-- Miniatyren bara när varianten finns; annars
                                     en liten filikon, aldrig en trasig bild. -->
                                <img
                                    v-if="preview(row).display === 'thumb'"
                                    :src="preview(row).thumbnail"
                                    :alt="row.filename"
                                    class="h-8 w-8 shrink-0 rounded object-cover"
                                >

                                <span
                                    v-else
                                    role="img"
                                    :aria-label="t('item.attachment.file_icon')"
                                    class="flex size-8 shrink-0 items-center justify-center rounded bg-surface-sunken text-ink-subtle"
                                >
                                    <UiIcon name="document" :size="16" class="size-4" />
                                </span>

                                <span class="font-medium text-ink">{{ row.filename }}</span>
                            </span>

                            <!--
                                Bilagans transaktioner (issue 573 ·
                                [[ADR-0109 Bilagor på transaktioner]]
                                § Riktning 12): beskrivning, datum och belopp,
                                och raden leder till itemets flik *Finances*.
                                Blocket ritas bara när bilagan är kopplad.
                            -->
                            <div v-if="(row.transactions ?? []).length > 0" class="mt-1">
                                <p class="text-meta font-medium text-ink-subtle">
                                    {{ t('item.attachment.transactions_heading') }}
                                </p>

                                <div class="flex flex-col">
                                    <!--
                                        Beskrivningen bär itemlänkar och ritas
                                        därför med LinkedText (M134 · issue 651
                                        · [[ADR-0120 Länkar mellan items i
                                        fler fält]] § 4). Raden är ingen länk
                                        runt hela texten: en itemlänk inuti en
                                        yttre länk hade blivit två länkar i
                                        varandra. Datum och belopp leder
                                        fortfarande till itemets flik
                                        *Finances*.
                                    -->
                                    <div
                                        v-for="transaction in row.transactions"
                                        :key="transaction.ulid"
                                        class="flex min-h-11 flex-wrap items-center gap-x-2 text-meta"
                                    >
                                        <LinkedText
                                            v-if="transaction.description"
                                            :text="transaction.description"
                                            :links="transaction.item_links ?? {}"
                                            class="font-medium text-ink [&_a]:text-accent [&_a]:underline"
                                        />
                                        <Link
                                            :href="transactionsUrl(row)"
                                            class="inline-flex min-h-11 items-center gap-x-2 text-accent hover:underline"
                                        >
                                            <span class="text-ink-muted">{{ formatDateOnly(transaction.incurred_on, formatLocale) }}</span>
                                            <span class="text-ink">{{ formatSignedAmount(transaction.amount, transaction.currency, transaction.kind) }}</span>
                                        </Link>
                                    </div>
                                </div>
                            </div>
                        </td>

                        <td role="cell" class="py-1 pr-4 max-md:p-0 max-md:[overflow-wrap:anywhere]">
                            <UiBadge>{{ t(`item.attachment.kind.${row.kind}`) }}</UiBadge>
                        </td>

                        <td role="cell" class="py-1 pr-4 max-md:p-0 max-md:[overflow-wrap:anywhere]">
                            <Link
                                :href="itemUrl(row)"
                                class="inline-flex min-h-11 items-center text-accent hover:underline"
                            >
                                {{ row.item.name }}
                            </Link>
                        </td>

                        <td role="cell" class="py-1 pr-4 text-ink-muted max-md:p-0">
                            <time :datetime="row.created_at">{{ opened(row) }}</time>
                        </td>

                        <td role="cell" class="py-1 pr-4 text-ink-muted max-md:p-0">{{ size(row) }}</td>

                        <td role="cell" class="py-1 pr-4 max-md:ml-auto max-md:w-full max-md:p-0">
                            <!-- *Download* och *More* (issue 373). Menyn bär
                                 *Move…* och *Back to Inbox* bakom `can.delete`,
                                 *Copy…* på varje rad och *Delete* bakom
                                 `can.delete`; servern prövar samma grindar. -->
                            <AttachmentRowActions
                                :attachment="row"
                                :container-is-inbox="containerIsInbox"
                                :pending="actionPending === row.ulid"
                                @move="openPicker(row, 'move', $event)"
                                @copy="openPicker(row, 'copy', $event)"
                                @inbox="toInbox(row)"
                                @destroy="askDestroy(row, $event)"
                            />

                            <!-- Radens fel: kvotfelet eller 403:an, ritat
                                 under raden det gäller. -->
                            <p
                                v-if="actionError && actionError.ulid === row.ulid"
                                role="alert"
                                class="text-sm text-danger"
                            >
                                {{ actionError.message }}
                            </p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!--
            Rutnätet (Beslut 2). Samma rader, ritade som kort: miniatyren när
            den finns, filnamnet, itemet och storleken. Kortet är EN länk till
            itemets bilageflik — filen nås genom nedladdningslänken i listan,
            och ett kort med tre länkar är tre träffytor i en ruta.
        -->
        <ul
            v-else
            class="mt-4 flex flex-col gap-4 md:grid md:grid-cols-3 lg:grid-cols-4"
        >
            <li
                v-for="row in attachments.data"
                :key="row.ulid"
                class="flex flex-col gap-2 rounded-card border border-border bg-surface p-3"
                :class="{ 'bg-accent-soft': highlight.includes(row.ulid) }"
            >
                <img
                    v-if="preview(row).display === 'thumb'"
                    :src="preview(row).thumbnail"
                    :alt="row.filename"
                    class="h-32 w-full rounded object-cover"
                >
                <span
                    v-else
                    role="img"
                    :aria-label="t(`item.attachment.kind.${row.kind}`)"
                    class="flex h-32 w-full items-center justify-center rounded bg-surface-sunken text-ink-subtle"
                >
                    {{ t(`item.attachment.kind.${row.kind}`) }}
                </span>

                <Link
                    :href="itemUrl(row)"
                    class="inline-flex min-h-11 items-center font-medium text-accent hover:underline"
                >
                    {{ row.filename }}
                </Link>

                <span class="text-meta text-ink-muted">{{ row.item.name }}</span>

                <!-- Samma transaktionsrader som listan (issue 573). -->
                <div v-if="(row.transactions ?? []).length > 0">
                    <p class="text-meta font-medium text-ink-subtle">
                        {{ t('item.attachment.transactions_heading') }}
                    </p>

                    <!-- Samma ritning som listan ovan (M134 · issue 651 ·
                         ADR-0120 § 4). -->
                    <div
                        v-for="transaction in row.transactions"
                        :key="transaction.ulid"
                        class="flex min-h-11 flex-wrap items-center gap-x-2 text-meta"
                    >
                        <LinkedText
                            v-if="transaction.description"
                            :text="transaction.description"
                            :links="transaction.item_links ?? {}"
                            class="font-medium text-ink [&_a]:text-accent [&_a]:underline"
                        />
                        <Link
                            :href="transactionsUrl(row)"
                            class="inline-flex min-h-11 items-center gap-x-2 text-accent hover:underline"
                        >
                            <span class="text-ink-muted">{{ formatDateOnly(transaction.incurred_on, formatLocale) }}</span>
                            <span class="text-ink">{{ formatSignedAmount(transaction.amount, transaction.currency, transaction.kind) }}</span>
                        </Link>
                    </div>
                </div>

                <time :datetime="row.created_at" class="text-meta text-ink-subtle">{{ opened(row) }}</time>
                <span class="text-meta text-ink-subtle">{{ size(row) }}</span>
            </li>
        </ul>

        <!-- Sidnumreringen. Länkarna bär filtret och läget — se pageUrl(). -->
        <nav v-if="attachments.last_page > 1" class="mt-6 flex items-center gap-4">
            <Link
                v-if="attachments.current_page > 1"
                :href="pageUrl(attachments.current_page - 1)"
                class="inline-flex min-h-11 items-center text-blue-700 hover:underline"
            >
                {{ t('container.documents.previous') }}
            </Link>

            <span class="text-sm text-slate-600">
                {{ t('container.documents.page', { page: attachments.current_page, last: attachments.last_page }) }}
            </span>

            <Link
                v-if="attachments.current_page < attachments.last_page"
                :href="pageUrl(attachments.current_page + 1)"
                class="inline-flex min-h-11 items-center text-blue-700 hover:underline"
            >
                {{ t('container.documents.next') }}
            </Link>
        </nav>

        </div>
    </div>

    <AttachmentViewer
        ref="viewerElement"
        v-model:attachment="viewer"
        :preview="viewer ? viewerPreview : null"
        :container-ulid="container.ulid"
    />

    <!--
        Målväljaren (issue 242 och 243). EN för hela listan: raden som
        öppnade den bär sin ULID och sitt verb, och `excludeItem` är
        radens item, så ett item aldrig erbjuds som mål för sin egen
        bilaga.
    -->
    <ItemTargetPicker
        :open="pickerOpen"
        :trigger="pickerTrigger"
        :exclude-item="picked?.row.item.ulid ?? null"
        :heading="pickerHeading"
        @choose="chooseTarget"
        @close="closePicker"
    />

    <UiConfirmDialog
        :open="destroying !== null"
        :heading="t('item.attachment.destroy_confirm')"
        :confirm-label="t('item.attachment.delete')"
        :trigger="destroyTrigger"
        :pending="actionPending !== null && destroying !== null"
        tone="danger"
        @confirm="destroy"
        @cancel="cancelDestroy"
    />
</template>
