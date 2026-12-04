<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import ContainerLayout from '../../../layouts/ContainerLayout.vue';
import InlineCreate from '../../../components/InlineCreate.vue';
import ItemFilterBar from '../../../components/ItemFilterBar.vue';
import ItemForm from '../../../components/ItemForm.vue';
import ItemGraph from '../../../components/ItemGraph.vue';
import ItemMap from '../../../components/ItemMap.vue';
import ItemMapDepthSwitch from '../../../components/ItemMapDepthSwitch.vue';
import ItemMapFullscreen from '../../../components/ItemMapFullscreen.vue';
import ItemMapHits from '../../../components/ItemMapHits.vue';
import ItemTreeTable from '../../../components/ItemTreeTable.vue';
import ItemViewSwitch from '../../../components/ItemViewSwitch.vue';
import UiConfirmDialog from '../../../components/UiConfirmDialog.vue';
import UiIcon from '../../../components/UiIcon.vue';
import { activeFilters, filterSummary } from '../../../components/itemFilter.js';
import { useFormat } from '../../../composables/useFormat.js';
import { useInlineCreate } from '../../../composables/useInlineCreate.js';
import { useTranslations } from '../../../composables/useTranslations.js';

defineOptions({
    layout: (props) => [
        [AppLayout, { create: props.create }],
        [ContainerLayout, { hero: 'compact', container: props.container, can: props.can }],
    ],
});

/*
 * Containerns itemlista — containerns förstasida till och med issue 88, se
 * issue 57a § Beslut 1, 4, 6, 8 och 9, och issue 59a § Beslut 1–8.
 *
 * **Sidan flyttade i issue 89** · [[ADR-0039 Containerns översikt]]:
 * containerns egen URL svarar numera med översikten
 * (pages/Containers/Overview.vue), och listan ligger på
 * `/containers/{ulid}/items`. Ingenting i vyn ändrades av flytten — bara
 * adressen — och filtret i querysträngen fungerar oförändrat på den nya URL:en.
 *
 * Sidan ligger i ContainerLayout och bär den prop layouten kräver: `container`
 * ur App\Http\Resources\ContainerResource.
 *
 * **Sorteringen kommer från servern** (`orderBy('name')` i
 * App\Actions\Item\ListItem) och vyn sorterar aldrig om (57a § Beslut 8).
 *
 * **Filtret är querysträng och servern äger urvalet** (59a § Beslut 1 och 2).
 * Sidan filtrerar ingenting själv — ingen `computed` som sållar rader, ingen
 * klientmatchning på `name`. Formuläret och de aktiva filtren bor i
 * resources/js/components/ItemFilterBar.vue; här ritas bara resultatet.
 *
 * **Tre tillstånd i den tomma containern, och inget av dem vet om omfånget**
 * (59a § Beslut 4, issue 73 § Beslut 6, [[ADR-0067 Itemfliken utan listläge]]
 * § 6):
 *
 *   - inga filter, inga noder  → containern är tom
 *   - filter, inga noder       → de filter ANVÄNDAREN satt, uppräknade
 *   - filter, några noder      → ingenting extra
 *
 * Ett ofiltrerat tomt träd ritar rotraden och `item.index.empty` under den.
 * Meningen räknar upp det användaren själv satt — sökordet, taggarnas namn,
 * kategorins namn — och säger aldrig hur många rader som fanns utan filtren,
 * hur många som dolts, eller att resultatet skulle vara ofullständigt. En
 * omfångsbegränsad mottagare får därför ordagrant samma mening som ägaren:
 * etiketterna byggs av resources/js/components/itemFilter.js, som inte
 * känner till omfång alls.
 *
 * **Rutans bild är trädets sedan issue 327** ([[ADR-0067 Itemfliken utan
 * listläge]] § 3): raden i trädtabellen ritar det första som finns av radens
 * `cover`, `icon` och `icon_color` — samma ordning som listans rad hade
 * ([[ADR-0062 Kartans luft, listans ruta och den löpande sökningen]] § 6) —
 * och formen ägs av `ItemTreeTable`.
 *
 * **Serienumret ritas inte här** (57a § Beslut 8). Det hör till detaljvyn.
 *
 * **`can.create` ritar registreringsraden** (issue 57b § Beslut 2, och sedan
 * issue 1163 · [[ADR-0074 Registrering i vyn]] § 1–3 och 7 raden i stället
 * för knappen). Flaggan är `ContainerPolicy::createItem()` och sätts mot
 * CONTAINERN, för det är grinden skapandet prövar — en omfångsbegränsad
 * mottagare får `false` och ser ingen rad: hon skapar barn-items under det hon
 * nått, och den ytan är issue 58. Flaggan är presentation; ruttens
 * `Gate::authorize()` gäller oavsett vad sidan visade.
 *
 * **Raden är rad noll i trädet** (issue 1163): det infällbara formuläret
 * (`InlineCreate` med `ItemForm inline`) står mellan filterraden och trädet,
 * bara i trädläget. Efter en sparning står det kvar, och `createdItem` ur
 * svaret markerar den nya raden i 2000 ms. Döljer filtret itemet säger
 * `item.index.created_hidden` det, på samma sätt som *To do* (issue 358).
 *
 * **Plusset på en trädnod** (issue 1164 · [[ADR-0074 Registrering i vyn]]
 * § 7) öppnar samma formulär under noden, med föräldern förvald. Vyn äger
 * vilket formulär som är öppet (`openForm`), så raden ovanför trädet och
 * nodernas formulär aldrig är öppna samtidigt; ett byte med osparade
 * ändringar frågar först. Kartläget ritar inga plus.
 *
 * **Statusen räknas för kartans mitt och ritade noder** (issue 212 ·
 * [[ADR-0050 Desktopdesignen]], formen omgjord i issue 296 ·
 * [[ADR-0059 Kartan med en mitt]]). `statuses` är itemets ULID → `ok` eller
 * `overdue`, räknat på servern över itemets underträd (issue 92 ·
 * [[ADR-0040 Underträdets summor]]). Trädets rad ritar den inte, och proppen
 * finns bara i kartläget. Vyn räknar ingenting själv — den slår upp och
 * översätter, och TEXTEN ligger i `lang/` precis som resten av sidans ord.
 * Uppslaget ligger bredvid `ItemResource` av samma skäl som förut: resursen
 * delas med `/api`, som inte har bett om fältet.
 *
 * **Fliken har två lägen sedan issue 327** · [[ADR-0067 Itemfliken utan
 * listläge]], som ändrar [[ADR-0046 Containerns karta]]: *Träd*, som är
 * förval och ritar containerns struktur som tabell med `ItemTreeTable`
 * (issue 294 · [[ADR-0058 Trädet som tabell]]), och *Karta*, som ritar en
 * mitt med föräldrar, barn och relaterade runt sig med `ItemMap` (issue 296
 * och 297). Trädet skrivs utan `view`; kartan bär `?view=map`. `view`-proppen
 * är serverns läsning av adressen — vyn håller inget eget tillstånd, och
 * därför överlever läget en omladdning och en delad länk. `ItemViewSwitch`
 * ritar växeln, och ordningen i `views` är bindande: det första läget är
 * förvalet.
 *
 * **Träd- och kartläget delar filter** ([[ADR-0058 Trädet som tabell]] § 5,
 * [[ADR-0059 Kartan med en mitt]] § 10). `q`, `tags[]` och `category` är
 * samma filter, träffarna är `ListItems` och trädet visar varje träff plus
 * vägen från roten ned till den. I kartan står träffarna i en träfflista
 * bredvid kartan, men filtret **väljer mitten och gömmer aldrig något runt
 * den** — kartans grannar ritas oavsett om de matchar. Filterraden ritas
 * därför i båda lägena. Växelns länkar bär filtret med sig, liksom
 * kartans nod- och sökvägslänkar: ett flikbyte eller ett mittbyte ska behålla
 * samma träfflista. Strukturen, kartan och träfflistan kommer i `structure-`,
 * `map`- och `hits`-propparna, och de finns BARA i sina egna lägen — `null`
 * betyder "inte hämtad", och en tom lista hade varit ett svar servern hade
 * gett.
 *
 * **Kartans mitt bor i adressen och inte i vyn.** `?focus=` bär itemet i
 * mitten; utan det är containern mitten och rötterna barnen
 * ([[ADR-0059 Kartan med en mitt]] § 1). `ItemMap` bygger den nya adressen
 * när en nod väljs, och servern läser samma sträng igen, så en omladdning och
 * en bakåtknapp landar i samma läge — samma konstruktion som `?path=` i
 * itemvyn (issue 95). Ett okänt, raderat eller dolt `focus` ger containern som
 * mitt, utan fel.
 *
 * **Trädets *Expand all* bor i vyn och inte i adressen** (issue 295 ·
 * [[ADR-0058 Trädet som tabell]] § 6). `allOpen` är sidans enda egna
 * trädtillstånd: knappen i filterraden slår om det, tabellen får det som
 * propp, och en ny filtrering nollställer det. Adressen ändras aldrig av
 * knappen, för en tillfällig vy är ingen plats.
 */
const props = defineProps({
    container: { type: Object, required: true },
    /*
     * Grannskapet `{nodes, edges, truncated}` (issue 393 · [[ADR-0082 Kartan
     * är relationernas yta]] § 4, [[ADR-0083 Grannskapet är itemets släkt]]
     * § 2 och 3), eller `null`: servern skickar det bara med `view=map`, ett
     * item som mitt och `depth=linked`.
     */
    neighbourhood: { type: Object, default: null },
    /*
     * Hela containern `{nodes, edges, truncated}` (issue 394 · § 6 och 8), eller
     * `null`: servern skickar det bara med `view=map` och `depth=all`.
     */
    graph: { type: Object, default: null },
    /* Item-ULID → status: `ok` eller `overdue`. Bara i kartläget, annars `{}`. */
    statuses: { type: Object, required: true },
    /* Containerns taggar inom omfånget, ur ListTags — filterradens kryssrutor. */
    tags: { type: Array, required: true },
    /* Containerns kategoriträd inom omfånget, ur ListCategories — filterradens väljare. */
    categoryTree: { type: Array, required: true },
    /* Filtret som servern tillämpade: { q, tags, category, fields, sort, direction, dropped }. */
    filter: { type: Object, required: true },
    /*
     * Containerns fält till filterpanelen (issue 424 · [[ADR-0089 Egna fält
     * på items]] § Riktning 1): `{ulid, label, type}`. Samma rader som
     * registreringsformuläret använder, men för ALLA som når containern —
     * fälten ritas även för en läsare, som inte får skapa något.
     */
    filterFields: { type: Array, default: () => [] },
    /*
     * `{ create, update }` — behörighetsflaggorna. `create` ritar skapaknappen
     * nedan, och `update` ritar *Redigera container* i hjälten (issue 170 ·
     * [[ADR-0050 Desktopdesignen]] § 2–3). Båda ligger BREDVID resursen och är
     * presentation: rutterna prövar samma policyer på nytt.
     */
    can: { type: Object, required: true },
    /*
     * Läget fliken står i, ur serverns läsning av `?view=` (issue 327 ·
     * [[ADR-0067 Itemfliken utan listläge]]): `tree` eller `map`. Servern
     * skriver alltid ett giltigt värde — ett okänt eller saknat läge är
     * `tree` — och vyn faller därför aldrig tillbaka själv på något eget.
     */
    view: { type: String, required: true },
    /*
     * Kartan i helskärm (issue 575 · [[ADR-0111 Kartan i helskärm]] § 3):
     * sant bara när adressen bär `view=map&full=1`. Läget står i adressen av
     * samma skäl som `view` och `focus` — en omladdning och ett nivåbyte
     * behåller det — och vyn håller inget eget tillstånd för det.
     */
    fullscreen: { type: Boolean, default: false },
    /*
     * Containerns struktur i trädläget, ur App\Actions\Item\ResolveItemTree:
     * `{ulid, name, match, children}` per nod, rötterna enligt [[ADR-0041
     * Itemets vy]] och ett item med två föräldrar på båda ställena. `match`
     * är sant på en träff — och på varje nod utan filter — och falskt på en
     * förfader som bara är vägen ned till en träff (issue 293 ·
     * [[ADR-0058 Trädet som tabell]] § 5).
     *
     * `null` betyder INTE HÄMTAD — servern skickar den bara när läget är
     * trädet, av samma skäl som historikens rader bara kommer när den fliken
     * är aktiv (issue 116): en yta ingen ser ska inte kosta en fråga. En tom
     * lista är något annat och ett svar servern HAR gett: hon når ingenting,
     * eller containern är tom, och de två går inte att skilja åt (issue 73
     * § Beslut 6).
     */
    structure: { type: Array, default: null },
    /*
     * Trädets kolumner, item-ULID → `{category, tags, documents, tasks,
     * updated_at, icon, icon_color, cover}`, ur
     * App\Actions\Item\ResolveItemTreeRows (issue 292 och 326 ·
     * [[ADR-0058 Trädet som tabell]] § 1, 3 och 4, [[ADR-0067 Itemfliken
     * utan listläge]] § 4). Proppen finns BARA i
     * trädläget, samma form och samma skäl som `structure` ovan: `null`
     * betyder INTE HÄMTAD, och en tom tabell är ett svar servern HAR gett.
     *
     * Vyn ritar ingenting ur den själv: `ItemTreeTable` slår upp raderna och
     * räknar aldrig i klienten.
     */
    treeRows: { type: Object, default: null },
    /*
     * Kartan i kartläget, ur App\Actions\Item\ResolveItemMap (issue 296 ·
     * [[ADR-0059 Kartan med en mitt]] § 1): `{center, parent, child, related,
     * rows}`. `center` är `{kind, ulid, name, children, placements}` —
     * containern eller itemet — och varje grupp är `{nodes, total}`, där
     * `nodes` är högst taket antal i namnordning och `total` hela antalet i
     * omfånget. `rows` är mittens menyrader, tom när mitten är containern.
     *
     * `null` betyder INTE HÄMTAD, på samma villkor och av samma skäl som
     * `structure` ovan.
     */
    map: { type: Object, default: null },
    /*
     * Träfflistan i kartläget, ur `ListItems` med samma filter (issue 299 ·
     * [[ADR-0059 Kartan med en mitt]] § 10): `{nodes: [{ulid, name}], total}`
     * med högst tjugo noder i listans ordning.
     *
     * `null` betyder att inget filter är satt och att `ListItems` inte
     * anropades — ingen träfflista ritas. `{nodes: [], total: 0}` är ett
     * filter utan träffar och ritar listans tomma text.
     */
    hits: { type: Object, default: null },
    /*
     * Plusknappens mål, ur App\Support\Frontend\CreateTarget (issue 152 ·
     * [[ADR-0048 Mobilen och plusknappen]] § 2), eller null. Här skapar
     * knappen ett item i containern — samma grind som `can.create` nedan
     * (`ContainerPolicy::createItem()`), så knappen och raden *Nytt item*
     * kommer och går tillsammans.
     */
    create: { type: Object, default: null },
    /*
     * Gruppen *+N till* fällde ut (`?expand=`), `{kind, nodes}` med ALLA dess
     * items, eller null (issue 1339 · [[ADR-0082 Kartan är relationernas yta]]
     * § 3). Bara kring ett item.
     */
    expanded: { type: Object, default: null },
    /* ULID:erna på korten och raderna som får *Unlink*; tom utan `update` på mitten. */
    unlinkable: { type: Array, default: () => [] },
    /*
     * Formulärets underlag, `{counterparts}`, när adressen bär `add=relation`,
     * mitten är ett item och hon får ändra det — annars null. `ItemMap` öppnar
     * formuläret i ett ark över kartan.
     */
    linkForm: { type: Object, default: null },
    /* Kategoriträdet till formuläret (issue 1162); tomt när hon inte får registrera. */
    categories: { type: Array, default: () => [] },
    /*
     * Containerns egna fält till registreringsraden (issue 419 ·
     * [[ADR-0089 Egna fält på items]] § Riktning 1); tomt när hon inte får
     * registrera, samma grind och samma form som `categories` ovan.
     */
    fields: { type: Array, default: () => [] },
    /* Kategorin ur `?category=`, förvald i formuläret. */
    preselected: { type: String, default: null },
    /* Itemet som just registrerades: `{ulid, name, parent?}` eller null. */
    createdItem: { type: Object, default: null },
});

const { t } = useTranslations();
const { formatLocale } = useFormat();
const page = usePage();

/*
 * Raden *New item* (issue 1163). `open` och `dirty` ägs av vyn: skalet
 * fäller ut och frågar, formuläret rapporterar sina osparade ändringar.
 * Kontot är containerns ägarkonto när användaren är medlem i det, som i
 * Create.vue.
 */
const createDirty = ref(false);

/*
 * **Ett formulär åt gången** (issue 1164 · [[ADR-0074 Registrering i vyn]]
 * § 7). `openForm` är `null`, `'root'` (raden ovanför trädet) eller ULID:n på
 * noden vars plus man tryckte på. Raden och noderna delar det, så att ett
 * nytt formulär aldrig öppnas bredvid ett annat. Har det öppna osparade
 * ändringar frågar `UiConfirmDialog` med `inline_create.discard.*` först, och
 * ingenting byts förrän hon har svarat. `childDirty` är nodformulärets
 * rapport; raden ovanför trädet har `createDirty`.
 */
const openForm = ref(null);
const childDirty = ref(false);
const pendingForm = ref(undefined);

const formDirty = computed(() => (openForm.value === 'root' ? createDirty.value : childDirty.value));

function switchForm(target) {
    openForm.value = target;
    createDirty.value = false;
    childDirty.value = false;
    pendingForm.value = undefined;
}

function requestForm(target) {
    if (openForm.value === target) {
        return;
    }

    if (openForm.value !== null && formDirty.value) {
        pendingForm.value = target;

        return;
    }

    switchForm(target);
}

/*
 * Plusknappen i skalet öppnar formuläret (issue 1400 · [[ADR-0074
 * Registrering i vyn]] § 7). Klicket kommer upp genom useInlineCreate, för
 * knappen ägs av skalet och formuläret av sidan, och går samma väg som raden
 * *Add item*: `requestForm('root')` ställer frågan om osparade ändringar i ett
 * annat öppet formulär på samma sätt. Formuläret rullas in i bilden och första
 * fältet får fokus — men bara när raden faktiskt öppnades; väntar en
 * bekräftelsedialog står det gamla formuläret kvar.
 */
const createBox = ref(null);

const { onRequest } = useInlineCreate();

onRequest(async () => {
    requestForm('root');

    await nextTick();

    if (openForm.value !== 'root') {
        return;
    }

    createBox.value?.scrollIntoView({ block: 'nearest' });
    createBox.value?.querySelector('summary, input, select, textarea, button')?.focus();
});

const createOpen = computed({
    get: () => openForm.value === 'root',
    set: (open) => {
        if (open) {
            requestForm('root');
        } else if (openForm.value === 'root') {
            /* Skalet har redan frågat (Escape) eller hon tryckte Cancel: stäng utan ny fråga. */
            switchForm(null);
        }
    },
});

/* Dialogen är vyns; fokus stannar där formuläret lever, så den lånar ingen knapp. */
const dialogTrigger = { focus() {} };

const accounts = computed(() => page.props.auth?.accounts ?? []);

const account = computed(() => {
    const owner = accounts.value.find((candidate) => candidate.ulid === props.container.account);

    return owner?.ulid ?? accounts.value[0]?.ulid ?? '';
});

/*
 * Markeringen (issue 1163): `highlight` är den nya radens ULID i 2000 ms.
 * Finns itemet inte i trädet — filtret döljer det — sätts `hiddenNotice` i
 * stället och ingen rad markeras. Beskedet stannar tills filtret byts eller
 * nästa registrering kommer.
 */
const highlight = ref(null);
const hiddenNotice = ref(false);
let highlightTimer = null;

function inTree(nodes, ulid) {
    return (nodes ?? []).some((node) => node.ulid === ulid || inTree(node.children, ulid));
}

watch(() => props.createdItem, (created) => {
    clearTimeout(highlightTimer);
    highlight.value = null;

    if (created === null) {
        return;
    }

    hiddenNotice.value = ! inTree(props.structure, created.ulid);

    if (hiddenNotice.value) {
        return;
    }

    highlight.value = created.ulid;
    highlightTimer = setTimeout(() => {
        highlight.value = null;
    }, 2000);
});

onBeforeUnmount(() => clearTimeout(highlightTimer));

/*
 * Läses ur `filter` och inte ur de uppräknade etiketterna: frågan är om
 * användaren har ett filter på, inte om vyn lyckades sätta namn på det.
 */
const hasFilter = computed(() => props.filter.q !== null
    || props.filter.tags.length > 0
    || props.filter.category !== null
    || Object.keys(props.filter.fields ?? {}).length > 0);

const summary = computed(() => filterSummary(
    activeFilters(props.filter, props.tags, props.categoryTree, props.filterFields, t, formatLocale.value),
    t,
));

/*
 * *Expand all* i trädlägets filterrad (issue 295 · [[ADR-0058 Trädet som
 * tabell]] § 6). Tillståndet bor i vyn och inte i adressen: det är en
 * tillfällig vy och inte en plats, så knappen skriver ingenting i
 * querysträngen och går inte att backa till.
 *
 * En ny filtrering börjar om i utgångsläget. Filterraden navigerar med
 * `preserveState`, så sidans instans lever vidare över en ny träfflista;
 * därför nollställs flaggan när `filter`-proppen byts, och tabellen får
 * `filterQuery` som nyckel så att även dess egna fällda grenar börjar om.
 */
const allOpen = ref(false);

watch(() => props.filter, () => {
    allOpen.value = false;
    hiddenNotice.value = false;
});

/*
 * Sidans adress utan läge, och filtret som servern tillämpade — som
 * querysträng. Växelns länkar byggs ur de två och ur ingenting annat: det
 * aktuella läget lämnas ur adressen (så *Träd* skriver ingen `view` alls,
 * som översiktsfliken inte skriver någon `tab`), och filtret följer med så att
 * ett läge man kommer tillbaka till är samma träfflista.
 *
 * Filtret läses ur `filter`-proppen och inte ur adressen: det är det filter
 * servern FAKTISKT använde, med bortfallna värden redan borta (issue 59a
 * § Beslut 3) — en länk byggd på adressens råtext hade kunnat bära med sig en
 * tagg som inte längre finns.
 */
const base = computed(() => `/containers/${props.container.ulid}/items`);

const filterQuery = computed(() => {
    const params = new URLSearchParams();

    if (props.filter.q !== null) {
        params.set('q', props.filter.q);
    }

    for (const tag of props.filter.tags) {
        params.append('tags[]', tag);
    }

    if (props.filter.category !== null) {
        params.set('category', props.filter.category);
    }

    /*
     * Egna fält (issue 424): `field[<ULID>][eq|min|max]`, samma form som
     * filterraden skickar. URLSearchParams kodar hakparenteserna, och PHP
     * läser dem som nästlade nycklar.
     */
    for (const [ulid, operations] of Object.entries(props.filter.fields ?? {})) {
        for (const [operator, value] of Object.entries(operations)) {
            params.append(`field[${ulid}][${operator}]`, value);
        }
    }

    /*
     * Sorteringen följer med länkarna, så ett läge man kommer tillbaka till
     * är samma träfflista i samma ordning.
     */
    if (props.filter.sort !== null && props.filter.sort !== undefined) {
        params.set('sort', props.filter.sort);
        params.set('direction', props.filter.direction ?? 'asc');
    }

    return params.toString();
});

/*
 * Helskärmen (issue 575 · [[ADR-0111 Kartan i helskärm]] § 3): läget slås på
 * och av direkt i klienten, och adressen följer efter med en GET och
 * `replace`. `preserveState` håller kvar samma sidinstans — och därmed kartans
 * zoom och position — och `replace` gör att läget inte skapar en post i
 * historiken. `page.url` är Inertias läsning av adressen, så filtret och
 * nivån som redan står där följer med oförändrade.
 */
const full = ref(props.fullscreen);
const fullPending = ref(false);
const fullButton = ref(null);

watch(() => props.fullscreen, (value) => {
    full.value = value;
});

/* `full=1` i varje adress kartan själv bygger, och ingenting annars. */
const fullTail = computed(() => (full.value ? '&full=1' : ''));

function fullscreenUrl(on) {
    const [path, query = ''] = page.url.split('?');
    const params = new URLSearchParams(query);

    if (on) {
        params.set('full', '1');
    } else {
        params.delete('full');
    }

    const search = params.toString();

    return search === '' ? path : `${path}?${search}`;
}

function toggleFullscreen() {
    /*
     * Besöket är på väg. En vakt här i stället för `disabled` på knappen:
     * knappen är samma element i båda lägena och behåller fokus under
     * adressvisiten (§ 3).
     */
    if (fullPending.value) {
        return;
    }

    full.value = ! full.value;

    router.get(fullscreenUrl(full.value), {}, {
        replace: true,
        preserveState: true,
        preserveScroll: true,
        onStart: () => { fullPending.value = true; },
        onFinish: () => {
            fullPending.value = false;

            /*
             * Samma element i båda lägena: fokus står kvar på knappen, också
             * när Escape stängde lagret.
             */
            nextTick(() => fullButton.value?.focus());
        },
    });
}

function exitFullscreen() {
    if (! full.value) {
        return;
    }

    toggleFullscreen();
}

/*
 * Växelns lägen, i ritad ordning. Det FÖRSTA är förvalet och skrivs utan
 * `view` — samma val som ItemTabs gör med `tab` (issue 100 och 102).
 */
const views = computed(() => {
    const query = filterQuery.value;

    /*
     * Filtreret hänger efter läget, som `tab` gör i `ItemTabs`: `view` först
     * och `q`, `tags[]` och `category` efter. Adressen skrivs ut per läge i
     * listan nedan i stället för att byggas av en hjälpare — listan ÄR
     * förteckningen över lägena, och ett läge vars adress byggs någon
     * annanstans är ett läge man inte ser.
     */
    const filterTail = query === '' ? '' : `&${query}`;

    return [
        { key: 'tree', label: t('item.view.tree'), href: query === '' ? base.value : `${base.value}?${query}` },
        { key: 'map', label: t('item.view.map'), href: `${base.value}?view=map${filterTail}` },
    ];
});

/*
 * Zoomnivåerna i den fulla kartan (issue 393 · [[ADR-0082 Kartan är
 * relationernas yta]] § 4): *Focus* skrivs utan `depth` och *Neighbourhood*
 * med `depth=linked`. Växeln finns bara när mitten är ett item; `neighbourhood` är
 * serverns läsning av `depth`, så nivån står i adressen och ingenstans annat.
 */
const depthLevels = computed(() => {
    const query = filterQuery.value;
    const tail = query === '' ? '' : `&${query}`;
    const focus = props.map?.center.kind === 'item' ? `&focus=${props.map.center.ulid}` : '';
    const levels = [
        { key: 'focus', label: t('item.depth.focus'), href: `${base.value}?view=map${focus}${tail}${fullTail.value}` },
    ];

    // *Neighbourhood* har ett item som mitt; kring containern finns den inte.
    if (focus !== '') {
        levels.push({ key: 'neighbourhood', label: t('item.depth.neighbourhood'), href: `${base.value}?view=map${focus}&depth=linked${tail}${fullTail.value}` });
    }

    levels.push({ key: 'all', label: t('item.depth.all'), href: `${base.value}?view=map${focus}&depth=all${tail}${fullTail.value}` });

    return levels;
});

const showGraph = computed(() => props.neighbourhood !== null && props.map?.center.kind === 'item');

/* *Whole container*: `graph` är serverns läsning av `depth=all`. */
const showWhole = computed(() => props.graph !== null);

const depthCurrent = computed(() => {
    if (showWhole.value) {
        return 'all';
    }

    return showGraph.value ? 'neighbourhood' : 'focus';
});

/*
 * *+N till* kring containern leder till trädet. Kring ett item fäller
 * `ItemMap` ut gruppen i kartans ram och bygger adressen själv (issue 1339 ·
 * [[ADR-0082 Kartan är relationernas yta]] § 3); relationsfliken finns inte
 * längre.
 */
const overflowHref = computed(() => base.value);
</script>

<template>
    <Head :title="t('item.index.title')" />

    <!--
        Huvudet är gemensamt för de två lägena (issue 291 · [[ADR-0058 Trädet
        som tabell]] § 7): rubriken och växeln står på en rad, och raden ritas
        utanför lägesgrenarna. `mr-auto` trycker växeln till höger. Länken
        *New item* försvann i issue 1163: registreringen bor i raden över
        trädet.

        Växeln (issue 327 · [[ADR-0067 Itemfliken utan listläge]] § 1). Den
        står över båda ytorna och byter mellan dem med en adress: *Träd* är
        förvalet och skrivs utan `view`, *Karta* bär `?view=map`. Läget kommer
        ur `view`-proppen — serverns läsning av adressen — så vyn håller
        ingenting i minnet och en omladdning landar i samma läge.
    -->
    <div class="mt-6 flex flex-wrap items-center gap-3">
        <h1 class="mr-auto text-2xl font-semibold">{{ t('item.index.heading') }}</h1>

        <ItemViewSwitch
            :views="views"
            :current="view"
            :label="t('item.view.label')"
        />
    </div>

    <!--
        Filterraden står under huvudet i båda lägena (issue 293 ·
        [[ADR-0058 Trädet som tabell]] § 7 och issue 299 · [[ADR-0059 Kartan
        med en mitt]] § 10). Raden ritas en gång och utanför lägesgrenarna, så
        att trädet och kartan ser samma filter och samma aktiva chips. Trädet
        och kartan filtreras ur samma querysträng (`?q=…`, `?view=map&q=…`),
        och växeln bär filtret med sig mellan lägena.

        Kartläget ger raden sitt `view`, så att ett filter som SKICKAS där
        stannar i kartan i stället för att landa i trädet: raden submittar en
        GET mot samma rutt, och läget är en del av adressen. Trädet skickar
        `null` — komponentens standard — och skriver därför ingen `view`.

        Trädläget har också *Expand all* i raden (issue 295 · [[ADR-0058
        Trädet som tabell]] § 6). Knappen öppnar varje gren och blir
        *Collapse all* när trädet är öppet; en andra tryckning återgår till
        utgångsläget. Den ritas med `v-if` på läget.
    -->
    <!--
        Helskärmen (issue 575 · [[ADR-0111 Kartan i helskärm]] § 1 och 2):
        kartans yta — filterraden, träfflistan, nivåväxeln och kartan — ligger
        i samma `ItemMapFullscreen`, och i kartläget flyttas hela ytan till ett
        lager över skalet. Slotten monteras aldrig om: `Teleport` flyttar
        samma DOM-träd, och därför finns zoom, position och fokus kvar.
        Trädläget ritar samma sak på samma plats; lagret är då avstängt.
    -->
    <ItemMapFullscreen
        :fullscreen="view === 'map' && full"
        @close="exitFullscreen"
    >
    <div
        class="mt-6 flex flex-wrap items-end gap-3 [&>div]:order-last [&>div]:w-full [&>form]:mt-0 [&>form]:min-w-0 [&>form]:flex-1 [&>p]:order-last [&>p]:w-full"
    >
        <!--
            Filterraden ritar sitt eget formulär med `mt-6`; ramen tar över
            marginalen och låter formuläret växa (`flex-1` med `min-w-0`), så
            att sökfältet fyller raden från `sm:` (issue 311 · [[ADR-0062
            Kartans luft, listans ruta och den löpande sökningen]] § 8).
            Radens övriga rotnoder — den bortfallna filterns rad och de aktiva
            chipsen — tvingas ned på egna rader, så att de ser ut som förut.
        -->
        <ItemFilterBar
            :container-ulid="container.ulid"
            :tags="tags"
            :categories="categoryTree"
            :fields="filterFields"
            :filter="filter"
            :view="view === 'map' ? 'map' : null"
            :fullscreen="view === 'map' && full"
        />

        <!--
            *Expand all* (issue 295 · [[ADR-0058 Trädet som tabell]] § 6).
            Knappen finns bara i trädläget, öppnar varje gren och återgår till
            utgångsläget vid en andra tryckning. Texten namnger det trycket
            GÖR — *Expand all* medan trädet är fällt, *Collapse all* när det är
            öppet — och `aria-pressed` bär samma läge. Tillståndet stannar i
            `allOpen`; adressen rörs aldrig, för knappen är ingen plats.
        -->
        <button
            v-if="view === 'tree'"
            type="button"
            :aria-pressed="allOpen ? 'true' : 'false'"
            class="inline-flex min-h-11 items-center rounded border border-border px-4 font-medium text-ink outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
            @click="allOpen = ! allOpen"
        >
            {{ allOpen ? t('item.tree.collapse_all') : t('item.tree.expand_all') }}
        </button>
    </div>

    <!--
        Trädläget (issue 154, tabell sedan issue 294 · [[ADR-0058 Trädet som
        tabell]], förval sedan issue 327 · [[ADR-0067 Itemfliken utan
        listläge]]): containerns struktur som tabell, med containern som
        rotrad och kolumnerna ur `treeRows`. Rotraden fälls aldrig ihop
        ([[ADR-0060 Itemets ikon]] § 10): den bär containerns ikon och
        rötterna syns alltid. Sedan issue 293 tar trädet samma filter som
        kartan (§ 5): servern skickar träffarna och vägen ned till dem, och
        varje nod bär `match`. Varje led är en länk till sitt item (`?path=`
        följer med, se ItemTreeTable.vue).

        Ett filter UTAN träffar säger samma sak som förut, med de filter
        användaren själv satt — `item.index.filter_empty` — och ingenting om
        vad som dolts. Ett OFILTRERAT tomt träd ritar rotraden och
        `item.index.empty` under den ([[ADR-0067 Itemfliken utan listläge]]
        § 6): meningen är densamma för ägaren och för en mottagare med
        begränsat omfång (issue 73 § Beslut 6).
    -->
    <section v-if="view === 'tree'" class="mt-6">
        <!--
            Registreringsraden (issue 1163 · [[ADR-0074 Registrering i vyn]]
            § 2): rad noll, före trädet. Bara i trädläget och bara när hon får
            skapa.
        -->
        <div v-if="can.create" ref="createBox" class="mb-4">
            <InlineCreate v-model:open="createOpen" :label="t('item.index.create')" :dirty="createDirty">
                <ItemForm
                    inline
                    :return-to="page.url"
                    :container-ulid="container.ulid"
                    :container-name="container.name"
                    :categories="categories"
                    :tags="tags"
                    :accounts="accounts"
                    :account="account"
                    :parent="null"
                    :preselected="preselected"
                    :structure="structure ?? []"
                    :can-create-root="can.create"
                    :can-manage-taxonomy="can.manage_taxonomy ?? false"
                    :fields="fields"
                    @dirty="createDirty = $event"
                    @cancel="createOpen = false"
                />
            </InlineCreate>

            <p v-if="hiddenNotice" role="status" class="mt-1 text-meta text-ink-muted">
                {{ t('item.index.created_hidden') }}
            </p>
        </div>

        <p v-if="structure !== null && structure.length === 0 && hasFilter" class="mt-8 text-slate-700">
            {{ t('item.index.filter_empty', { filters: summary }) }}
        </p>

        <template v-else>
            <ItemTreeTable
                :key="filterQuery"
                :nodes="structure ?? []"
                :tree-rows="treeRows ?? {}"
                :container-ulid="container.ulid"
                :container-name="container.name"
                :container-icon="container.icon"
                :container-icon-color="container.icon_color"
                :filtered="hasFilter"
                :expand-all="allOpen"
                :highlight="highlight"
                :open-form="openForm"
                :categories="categories"
                :tags="tags"
                :fields="fields"
                :preselected="preselected"
                :accounts="accounts"
                :account="account"
                :can-manage-taxonomy="can.manage_taxonomy ?? false"
                :can-create-root="can.create"
                :return-to="page.url"
                @request-form="requestForm"
                @dirty="childDirty = $event"
            />

            <p v-if="structure !== null && structure.length === 0" class="mt-8 text-slate-700">
                {{ t('item.index.empty') }}
            </p>
        </template>
    </section>

    <!--
        Kartläget (issue 296, 297 och 299 · [[ADR-0059 Kartan med en mitt]]
        § 1 och 10). Mitten är containern utan `focus` och itemet med `focus`,
        med föräldrar, barn och relaterade runt sig. `ItemMap` äger formen och
        bygger adresserna; vyn skickar serverns svar och målet för *+N till*.

        Med ett filter står träfflistan till vänster om kartan från `md:` och
        ovanför den under `md:` — samma DOM-ordning, två riktningar. Filtret
        väljer mitten men gömmer aldrig något runt den: `ItemMapHits` ritar bara
        träffarna, och kartan ritar samma grannar som utan filter.

        Ingen rubrik och ingen egen tom-text, av samma skäl som trädet: en
        tom karta ritar ingenting, och ett ord om vad som dolts är förbjudet
        (issue 73 § Beslut 6). Ett filter UTAN träffar är däremot den tomma
        texten, ritad av `ItemMapHits` på samma sätt som trädet.
    -->
    <section v-else class="mt-6" :class="full ? 'flex min-h-0 flex-1 flex-col' : ''">
        <div class="flex flex-col gap-4 md:flex-row md:items-start" :class="full ? 'min-h-0 flex-1' : ''">
            <ItemMapHits
                v-if="hits !== null"
                :hits="hits"
                :center="map.center"
                :container-ulid="container.ulid"
                :filter-query="filterQuery"
                :summary="summary"
                :fullscreen="full"
            />

            <div class="min-w-0 flex-1" :class="full ? 'flex min-h-0 flex-col' : ''">
                <!--
                    Växeln och grannskapet finns från `md:` (§ 7); under `md:`
                    ritas ingen växel och kartan nedan är *Focus*, även när
                    `depth` står i adressen.

                    Helskärmsknappen står till höger i samma rad (issue 575 ·
                    [[ADR-0111 Kartan i helskärm]] § 5). Det är SAMMA element
                    i båda lägena — bara ordet och ikonen byts — så fokus
                    stannar på det när läget slås på och av. Raden och knappen
                    finns bara från `md:`, som växeln.

                    Vänteläget står i `aria-disabled` och `:pending`, aldrig i
                    `disabled`: en inaktiverad knapp lämnar fokus till `body`,
                    och då är det inte längre samma element (samma form som
                    klockan i NotificationBell, granskningen av #1315). Klicket
                    ignoreras i stället av vakten i `toggleFullscreen`.
                -->
                <div class="mb-3 hidden items-center justify-between gap-2 md:flex">
                    <ItemMapDepthSwitch
                        :levels="depthLevels"
                        :current="depthCurrent"
                        :label="t('item.depth.label')"
                    />

                    <button
                        ref="fullButton"
                        type="button"
                        :aria-disabled="fullPending"
                        :pending="fullPending"
                        :aria-label="full ? t('item.map.exit_fullscreen') : t('item.map.fullscreen')"
                        :title="full ? t('item.map.exit_fullscreen') : t('item.map.fullscreen')"
                        class="inline-flex min-h-11 items-center gap-2 rounded-control border border-border px-3 font-medium text-ink outline-none hover:bg-surface-muted focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2 aria-disabled:opacity-60"
                        @click="toggleFullscreen"
                    >
                        <UiIcon :name="full ? 'fullscreen-exit' : 'fullscreen'" :size="16" />
                        {{ full ? t('item.map.exit_fullscreen') : t('item.map.fullscreen') }}
                    </button>
                </div>

                <ItemGraph
                    v-if="showGraph"
                    :nodes="neighbourhood.nodes"
                    :edges="neighbourhood.edges"
                    :truncated="neighbourhood.truncated"
                    :center="map.center.ulid"
                    :container-ulid="container.ulid"
                    :fullscreen="full"
                />

                <ItemGraph
                    v-if="showWhole"
                    mode="container"
                    :nodes="graph.nodes"
                    :edges="graph.edges"
                    :truncated="graph.truncated"
                    :center="map.center.kind === 'item' ? map.center.ulid : null"
                    :query="filter.q"
                    :container-ulid="container.ulid"
                    :fullscreen="full"
                />

                <div
                    :class="showGraph || showWhole ? 'md:hidden' : ''"
                    :style="full ? { minHeight: 0, flex: 1, display: 'flex', flexDirection: 'column' } : null"
                >
                    <ItemMap
                        :map="map"
                        :statuses="statuses"
                        :container-ulid="container.ulid"
                        :overflow-href="overflowHref"
                        :filter-query="filterQuery"
                        :expanded="expanded"
                        :unlinkable="unlinkable"
                        :link-form="linkForm"
                        :fullscreen="full"
                    />
                </div>
            </div>
        </div>
    </section>

    </ItemMapFullscreen>

    <!-- Frågan före ett byte av öppet formulär (issue 1164). -->
    <UiConfirmDialog
        :open="pendingForm !== undefined"
        :heading="t('inline_create.discard.heading')"
        :cancel-label="t('inline_create.discard.cancel')"
        :confirm-label="t('inline_create.discard.confirm')"
        :trigger="dialogTrigger"
        @confirm="switchForm(pendingForm)"
        @cancel="pendingForm = undefined"
    />
</template>
