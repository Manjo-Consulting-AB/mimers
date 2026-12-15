<script setup>
import { computed, nextTick, onBeforeUnmount, ref } from 'vue';
import { GridItem, GridLayout } from 'grid-layout-plus';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import ContainerLayout from '../../layouts/ContainerLayout.vue';
import ContainerDetailsPanel from '../../components/ContainerDetailsPanel.vue';
import ContainerTasksPanel from '../../components/ContainerTasksPanel.vue';
import TransactionDonut from '../../components/TransactionDonut.vue';
import HistoryRow from '../../components/HistoryRow.vue';
import OverviewPanelFrame from '../../components/OverviewPanelFrame.vue';
import UiButton from '../../components/UiButton.vue';
import ItemRow from '../../components/ItemRow.vue';
import LinkedText from '../../components/LinkedText.vue';
import RecentImagesPanel from '../../components/RecentImagesPanel.vue';
import UiCard from '../../components/UiCard.vue';
import UiEmptyState from '../../components/UiEmptyState.vue';
import UiIcon from '../../components/UiIcon.vue';
import UiStat from '../../components/UiStat.vue';
import { useFitRows } from '../../composables/useFitRows.js';
import { useFormat } from '../../composables/useFormat.js';
import { useTranslations } from '../../composables/useTranslations.js';
import { moveTile, readingOrder, resizeTile, settle } from '../../support/overviewLayout.js';

defineOptions({
    layout: (props) => [
        [AppLayout, { create: props.create }],
        [ContainerLayout, { hero: 'large', container: props.container, can: props.can }],
    ],
});

/*
 * Containerns översikt — containerns egen sida, se issue 89 ·
 * [[ADR-0039 Containerns översikt]].
 *
 * Sidan ligger i ContainerLayout och bär den prop layouten kräver: `container`
 * ur App\Http\Resources\ContainerResource. Fram till issue 89 var itemlistan
 * den här sidan; nu ligger den på `/containers/{ulid}/items` och ritas av
 * pages/Containers/Items/Index.vue.
 *
 * **Huvudet är namn, art och beskrivning.** Arten skrivs ut ORDAGRANT — fältet
 * är fritt ([[ADR-0036 Containerns art]]), så ingen översättningsnyckel byggs
 * ur värdet: `t()` returnerar nyckeln själv när uppslaget misslyckas, och en
 * nyckel byggd ur strängen hade skrivit `container.overview.kind.Segelbåt` på
 * skärmen första gången någon skrev en egen art. Etiketten är `Kind` och inte
 * mockupens *Kategori*, som är upptaget av kategoriträdet på items — ett ord,
 * en betydelse ([[ADR-0032 Produktens ord]]).
 *
 * Beskrivningen ritas som den är skriven. Ingen formatering, ingen tolkning,
 * ingen uppdelning i delar: fältet är en fritext och inte en samling
 * strukturerade fakta (issue 88 · [[ADR-0039 Containerns översikt]] § Beslut).
 * Är den tom utelämnas raden — en tom etikett vore ett påstående om att något
 * saknas.
 *
 * **Brickorna räknar det användaren SJÄLV når** ([[ADR-0028 Åtkomst på
 * itemnivå]] § Konsekvenser, issue 73 § Beslut 6). Talen kommer färdigräknade
 * ur App\Http\Controllers\ContainerController::show(), och vyn räknar
 * ingenting: itembrickan är `ListItems` — samma Action som itemsidan och
 * itempanelen ritar ur — och är därför lika lång som listan per konstruktion,
 * medan uppgiftsbrickan är samma `ListTodo::forContainer()` som
 * uppgiftspanelen. Ingen totalsumma, ingen *av N*, ingen rad om att något
 * dolts: ett sådant tal är precis vad omfånget stänger ute.
 *
 * **Uppgifter och underhåll är EN bricka.** `schedule` har inget fält som
 * skiljer dem åt och får inte ett — skillnaden är domänen ([[ADR-0033
 * Produktens omfång]]), och mockupens två brickor är en teckning och inte ett
 * krav.
 *
 * Talen ritas av `UiStat` (issue 99), som är en form och ingen räknare — den
 * får `counts` rakt igenom och ställer ingen fråga själv.
 *
 * **Informationsytan togs bort i M130 · issue #2124**
 * ([[ADR-0118 Kom igång-centret]] § 9): översikten bär ingen `tips`-propp
 * längre. Kom igång-kortet hör till dashboarden och ritas inte här; texterna
 * flyttade in i Learn-modulerna.
 *
 * Ingen sträng i JavaScript (issue 52 · [[ADR-0013 Språk och i18n]]): varje
 * text kommer ur `t()` med en nyckel under `container.overview.*`.
 *
 * **Hjälten kom med issue 170 · [[ADR-0050 Desktopdesignen]] § 2–3**, och
 * översikten är den sida som skickar `hero="large"`: bilden, arten, namnet och
 * hela beskrivningen står ovanpå containerns bild över `md:`. Sedan issue 680
 * läser hjälten sina egna brickor ur den delade proppen `containerCounts`; hit
 * hör bara vilken form sidan vill ha.
 *
 * **Sidans eget huvud ritas bara under `md:`.** Över brytpunkten bär hjälten
 * namnet, arten och beskrivningen, och samma regel som gäller namnraden i skalet
 * gäller här: två rader med samma text är en synlig dubblett och en skärmläsare
 * som läser fel. Varje rad i `<dl>` är ett fält hjälten upprepar; skulle ett
 * fält tillkomma som hjälten inte bär stannar det synligt på båda bredderna.
 * Under `md:` är huvudet oförändrat — där ritas ingen hjälte.
 *
 * **Talen ritas på två ställen.** Över `md:` bär hjälten dem ur den delade
 * proppen `containerCounts` (issue 680), och under `md:` — där hjälten inte
 * ritas alls — står de kvar i sidans flöde ur `counts` som förut. Att bara
 * behålla hjältens upplaga hade tyst tagit bort de två brickorna från en
 * telefon. Båda är samma siffror ur samma källa på servern (issue 679), och
 * ingen av raderna räknar något själv.
 *
 * **Panelerna kom med issue 172 · [[ADR-0050 Desktopdesignen]] § 7.** Sidan är
 * monteringspunkten och äger ingenting själv: varje panel har sin egen propp
 * och ritar vad servern gav den — vyn räknar ingenting, filtrerar ingenting
 * och formulerar ingen fråga.
 *
 * - *Kommande uppgifter* och *Items* är egna komponenter respektive egna
 *   rader, och båda länkar vidare: uppgifterna till `/tasks` till dess att
 *   containerns uppgiftsflik finns (issue 174), itemen till itemlistan.
 *   *Items* ritar `ItemRow` — samma rad som itemlistan (issue 285 ·
 *   [[M32 Formspråket]]) — i två kolumner över `lg:` och en under. Servern
 *   skickar `covers` för exakt de sex rader panelen visar.
 * - *Kostnader* ritas av `TransactionDonut` — samma komponent som dashboardens — och
 *   panelen ritas inte alls när containern saknar kostnadsrader: en rubrik över
 *   en tom ring är en yta som påstår att det finns något att visa.
 * - *Senaste aktiviteter* ritar `HistoryRow`, och den ber INTE om
 *   containerraden: raderna står inuti sin container här, till skillnad från
 *   dashboardens panel, och ett upprepat containernamn hade sagt samma sak två
 *   gånger (issue 116 § Beslut, issue 126).
 * - *Containerdetaljer* är sin egen komponent och en definitionslista.
 * - *Senaste bilder* kom med issue 173 och är sin egen komponent. Panelen
 *   ritas inte alls när containern saknar bilder — samma regel som
 *   kostnadspanelen, och av samma skäl: en rubrik över ingenting påstår att
 *   det finns något att visa.
 *
 * **Panelernas plats och storlek är personens** ([[ADR-0126 Översiktens
 * fria rutnät]] § 2–5, 7). Servern skickar proppen `layout` — `{key, x, y, w,
 * h, min_w, min_h}` per panel — och sidan ritar de sex panelerna i en enda
 * loop. Från `lg:` är loopen ett rutnät om 12 kolumner (`grid-layout-plus`);
 * under `lg:` är den en kolumn i läsordning (`readingOrder`: `y`, sedan `x`)
 * med den höjd innehållet behöver. Samma markup tjänar båda bredderna.
 *
 * **Redigeringsläget** öppnas med `Customize overview`, bara från `lg:`. Då
 * ritas ett utkast, `draft`, i paketets form; personen drar en panel i dess
 * handtag och ändrar storlek i hörnet, och de andra glider undan och
 * kompakteras uppåt. `Done` skickar utkastet med `PUT /settings/overview-layout`
 * och `Reset to default` skickar `DELETE`. Lämnas sidan utan `Done` sparas
 * ingenting. Tangentbordet flyttar och ändrar storlek med `moveTile` och `resizeTile`,
 * och panelens nya plats läses upp i `announcement`.
 *
 * Varje panel ritas alltid och visar sitt tomma läge.
 */
const props = defineProps({
    container: { type: Object, required: true },
    /*
     * `{ update }` — samma flagga som inställningssidan ritar sitt formulär ur.
     * Här styr den pennan på bilden i skalets topprad (issue 159 ·
     * [[ADR-0047 Containerns bild]] § Beslut): den som bara får läsa ser
     * varken penna eller ark. Flaggan är presentation; rutten prövar
     * `ContainerPolicy::update` på nytt.
     */
    can: { type: Object, required: true },
    /* `{ items, todos }` — antalet items respektive öppna uppgifter inom omfånget. */
    counts: { type: Object, required: true },
    /* Högst fem rader ur containerns todo-urval, i serverns ordning (issue 172). */
    tasks: { type: Array, required: true },
    /* Containerns fasta summering: `{ totals, breakdown }` (issue 172). */
    costs: { type: Object, required: true },
    /* Högst sex items användaren når, ur samma ListItems-svar som `counts.items` (issue 172). */
    items: { type: Array, required: true },
    /*
     * Item-ULID → `{ulid, hasThumb}` eller null, ur
     * App\Actions\Item\ResolveItemCover: radens eget omslag (issue 285 ·
     * [[M32 Formspråket]]). Uppslaget gäller EXAKT de items panelen ritar —
     * de sex första ur samma `ListItems`-svar — så en gäst aldrig får ett
     * omslag för ett item hon inte når.
     */
    covers: { type: Object, required: true },
    /* Högst fem rader ur containerns händelselogg, nyast först (issue 172). */
    events: { type: Array, required: true },
    /*
     * Högst fem bilder på containerns items, nyast först (issue 173):
     * `{ulid, filename, hasThumb, item: {ulid, name}}`. Tom när containern
     * saknar bilder — och då ritas panelen inte alls.
     */
    recentImages: { type: Array, required: true },
    /* `{ kind, currency, account, created_at }` — containerns egna fakta (issue 172). */
    details: { type: Object, required: true },
    /*
     * Personens layout: `{key, x, y, w, h, min_w, min_h, hidden}` per panel,
     * ur ReadOverviewLayout (issue 734 · ADR-0126 § 2–4).
     */
    layout: { type: Array, required: true },
    /* Rader per panel under `lg:`: `{tasks, items, activity, images}` (ADR-0126 § 6). */
    stackLimits: { type: Object, required: true },
    /*
     * Plusknappens mål, ur App\Support\Frontend\CreateTarget (issue 152 ·
     * [[ADR-0048 Mobilen och plusknappen]] § 2), eller null. Här skapar
     * knappen ett item i containern, med `?parent` när man står på en nod.
     */
    create: { type: Object, default: null },
});

const { t } = useTranslations();
const { formatAmount } = useFormat();

/* Panelens rubrik, för raden i redigeringsläget. */
const panelNames = computed(() => ({
    tasks: t('container.overview.tasks'),
    costs: t('container.overview.costs'),
    details: t('container.overview.details'),
    items: t('container.overview.items'),
    activity: t('container.overview.activity'),
    images: t('container.overview.images'),
}));

/* `lg:` i Tailwind: rutnätet ritas bara härifrån (ADR-0126 § 5). */
const wideQuery = window.matchMedia('(min-width: 64rem)');
const isWide = ref(wideQuery.matches);
const onWideChange = (event) => { isWide.value = event.matches; };

wideQuery.addEventListener('change', onWideChange);
onBeforeUnmount(() => wideQuery.removeEventListener('change', onWideChange));

const editing = ref(false);
const draft = ref([]);
const hiddenDraft = ref([]);
const saving = ref(false);

/* Layouten i paketets form. */
const toGridTile = (tile) => ({
    i: tile.key,
    x: tile.x,
    y: tile.y,
    w: tile.w,
    h: tile.h,
    minW: tile.min_w,
    minH: tile.min_h,
    maxW: 12,
    maxH: 20,
});

const visibleLayout = computed(() => props.layout.filter((tile) => !tile.hidden));

const gridTiles = computed(() => (editing.value ? draft.value : visibleLayout.value.map(toGridTile)));

const allHidden = computed(() => !editing.value && props.layout.every((tile) => tile.hidden));

/* Serverns TILES-ordning (OverviewPanels::TILES). */
const TILE_ORDER = ['tasks', 'activity', 'costs', 'details', 'items', 'images'];

/* De dolda panelerna i TILES-ordning. */
const hiddenTiles = computed(() => TILE_ORDER
    .map((key) => hiddenDraft.value.find((tile) => tile.i === key))
    .filter(Boolean));

/* Under `lg:` i läsordning; från `lg:` i serverns ordning, rutnätet placerar. */
const shownTiles = computed(() => (isWide.value ? gridTiles.value : readingOrder(visibleLayout.value).map(toGridTile)));

/* Rutnätets proppar och händelse: tomma utan `isWide`, så att `div`:en under `lg:` inte får dem. */
const gridProps = computed(() => (isWide.value
    ? {
        layout: gridTiles.value,
        colNum: 12,
        rowHeight: 24,
        margin: [24, 24],
        isDraggable: editing.value,
        isResizable: editing.value,
        verticalCompact: true,
        useCssTransforms: true,
        responsive: false,
    }
    : {}));
const gridListeners = computed(() => (isWide.value && editing.value
    ? { 'update:layout': (next) => { draft.value = next; } }
    : {}));

// GridItem ignorerar som förval drag från `a, button` (dragIgnoreFrom), och
// handtaget är en knapp. Därför undantas det här; ignoreFrom går före allowFrom.
const itemProps = (tile) => (isWide.value
    ? {
        i: tile.i, x: tile.x, y: tile.y, w: tile.w, h: tile.h,
        minW: tile.minW, minH: tile.minH, maxW: tile.maxW, maxH: tile.maxH,
        dragAllowFrom: '.overview-tile-handle',
        dragIgnoreFrom: 'a, button:not(.overview-tile-handle)',
    }
    : {});

const announcement = ref('');

/* Ett tangentsteg: nytt utkast, uppläsning bara när platsen ändrats, fokus kvar. */
function step(key, direction, change) {
    const before = draft.value.find((tile) => tile.i === key);
    draft.value = change(draft.value, key, direction);
    const after = draft.value.find((tile) => tile.i === key);

    if (before && after && ['x', 'y', 'w', 'h'].some((field) => before[field] !== after[field])) {
        announcement.value = t('container.overview.customize.position', {
            panel: panelNames.value[key],
            column: after.x + 1,
            row: after.y + 1,
            width: after.w,
            height: after.h,
        });
    }

    nextTick(() => {
        const handle = document.querySelector(`[data-handle="${key}"]`);

        if (handle && document.activeElement !== handle) {
            handle.focus();
        }
    });
}

function focusAfter(selector, fallback) {
    nextTick(() => {
        const target = document.querySelector(selector)
            ?? document.querySelector(fallback)
            ?? document.querySelector('[data-done]');

        target?.focus();
    });
}

function hideTile(key) {
    const tile = draft.value.find((candidate) => candidate.i === key);

    if (!tile) {
        return;
    }

    hiddenDraft.value = [...hiddenDraft.value, { ...tile }];

    const rest = draft.value.filter((candidate) => candidate.i !== key);

    draft.value = rest.length > 0 ? settle(rest, rest[0].i) : [];
    announcement.value = t('container.overview.customize.hidden_one', { panel: panelNames.value[key] });
    focusAfter(`[data-add="${key}"]`, '[data-hidden-heading]');
}

function addTile(key) {
    const tile = hiddenDraft.value.find((candidate) => candidate.i === key);

    if (!tile) {
        return;
    }

    const bottom = draft.value.reduce((max, other) => Math.max(max, other.y + other.h), 0);

    hiddenDraft.value = hiddenDraft.value.filter((candidate) => candidate.i !== key);
    draft.value = [...draft.value, { ...tile, x: 0, y: bottom }];
    announcement.value = t('container.overview.customize.added', { panel: panelNames.value[key] });
    focusAfter(`[data-handle="${key}"]`, '[data-hidden-heading]');
}

function startEditing() {
    draft.value = visibleLayout.value.map(toGridTile);
    hiddenDraft.value = props.layout.filter((tile) => tile.hidden).map(toGridTile);
    editing.value = true;
}

function finishEditing() {
    const tiles = [
        ...draft.value.map(({ i, x, y, w, h }) => ({ key: i, x, y, w, h, hidden: false })),
        ...hiddenDraft.value.map(({ i, x, y, w, h }) => ({ key: i, x, y, w, h, hidden: true })),
    ];

    router.put(
        '/settings/overview-layout',
        { tiles },
        {
            onStart: () => { saving.value = true; },
            onFinish: () => { saving.value = false; },
            onSuccess: () => { editing.value = false; },
        },
    );
}

function resetEditing() {
    router.delete('/settings/overview-layout', {
        onStart: () => { saving.value = true; },
        onFinish: () => { saving.value = false; },
        onSuccess: () => { editing.value = false; },
    });
}

const itemsBox = ref(null);
const activityBox = ref(null);
const { shown: itemsShown } = useFitRows(itemsBox, isWide, computed(() => props.stackLimits.items));
const { shown: activityShown } = useFitRows(activityBox, isWide, computed(() => props.stackLimits.activity));
const activityUrl = computed(() => `/containers/${props.container.ulid}/history`);

const itemListUrl = computed(() => `/containers/${props.container.ulid}/items`);
const costsHaveIncome = computed(() => props.costs.totals.some((total) => (total.income ?? 0) !== 0));
const costsUrl = computed(() => `/containers/${props.container.ulid}/costs`);
const costSliceHref = (ulid) => `/containers/${props.container.ulid}/items/${ulid}`;
</script>

<template>
    <Head :title="container.name" />

    <!-- Knappraden ovanför panelerna. Knappen ritas bara från `lg:`
         (ADR-0126 § 5); i läget `Done` (primär) och `Reset to default`. -->
    <div class="mb-2 flex flex-wrap gap-2">
        <UiButton v-if="!editing" variant="secondary" class="max-lg:hidden" @click="startEditing">
            {{ t('container.overview.customize.open') }}
        </UiButton>
        <template v-else>
            <UiButton variant="primary" :pending="saving" data-done @click="finishEditing">
                {{ t('container.overview.customize.done') }}
            </UiButton>
            <UiButton variant="secondary" :pending="saving" @click="resetEditing">
                {{ t('container.overview.customize.reset') }}
            </UiButton>
        </template>
    </div>

    <p v-if="editing" id="overview-customize-hint" class="mb-2 text-meta text-text-muted">
        {{ t('container.overview.customize.hint') }}
    </p>

    <p v-if="editing" class="sr-only" aria-live="polite">{{ announcement }}</p>

    <div>
        <!--
            Sidans eget huvud ritas bara under `md:`. Över brytpunkten är
            hjälten sidans huvud (ADR-0050 § 2), och den bär samma namn, art
            och beskrivning — två rader med samma text är både en synlig
            dubblett och en skärmläsare som läser fel. Namnet är hjältens
            `<h1>` där, så sidan har en rubrik på varje bredd.
        -->
        <h1 class="text-2xl font-semibold md:hidden">{{ container.name }}</h1>

        <!-- Varje rad i listan är ett fält hjälten upprepar — arten och
             beskrivningen — så hela listan hör till huvudet under `md:`. -->
        <dl class="mt-2 flex flex-col gap-1 text-slate-700 md:hidden">
            <div v-if="container.kind" class="flex flex-wrap gap-x-2">
                <dt class="font-medium">{{ t('container.overview.kind') }}</dt>
                <dd>{{ container.kind }}</dd>
            </div>

            <!--
                Beskrivningen ritas i sin helhet, alltså med länkarna sedan
                M139 (M134 · issue 649 · [[ADR-0120 Länkar mellan items i
                fler fält]] § 4): `ContainerResource` bär kartan
                `item_links`, och `LinkedText.vue` delar texten i segment
                utan `v-html`. `whitespace-pre-line` står kvar.
            -->
            <div v-if="container.description" class="flex flex-wrap gap-x-2">
                <dt class="font-medium">{{ t('container.overview.description') }}</dt>
                <dd class="whitespace-pre-line"><LinkedText
                    :text="container.description"
                    :links="container.item_links ?? {}"
                    class="[&_a]:text-accent [&_a]:underline"
                /></dd>
            </div>
        </dl>

        <!-- Talen i sidans flöde under `md:`, där hjälten inte ritas. Samma
             två tal ur samma `counts` — ingen tredje bricka och ingen egen
             räkning. -->
        <div class="mt-8 flex flex-wrap gap-4 md:hidden">
            <UiStat :value="counts.items" :label="t('container.overview.items')" />
            <UiStat :value="counts.todos" :label="t('container.overview.todos')" />
        </div>

        <!-- Panelerna, i en enda loop (ADR-0126 § 5). Från `lg:` är loopen ett
             rutnät, under `lg:` en kolumn i läsordning; samma markup tjänar
             båda. Varje panel ritas alltid och äger sitt tomma läge. -->
        <UiEmptyState v-if="allHidden">
            {{ t('container.overview.all_hidden') }}
        </UiEmptyState>

        <component
            v-else
            :is="isWide ? GridLayout : 'div'"
            v-bind="gridProps"
            v-on="gridListeners"
            class="motion-reduce:[&_.vgl-item]:transition-none [--vgl-placeholder-bg:var(--color-accent)]"
        >
        <component
            :is="isWide ? GridItem : 'div'"
            v-for="tile in shownTiles"
            :key="tile.i"
            v-bind="itemProps(tile)"
            :class="isWide ? '' : 'mt-8'"
        >
        <OverviewPanelFrame
            :panel-key="tile.i"
            :name="panelNames[tile.i]"
            :editing="editing"
            @move="(direction) => step(tile.i, direction, moveTile)"
            @resize="(direction) => step(tile.i, direction, resizeTile)"
            @hide="hideTile(tile.i)"
        >
            <ContainerTasksPanel
                v-if="tile.i === 'tasks'"
                :tasks="props.tasks"
                :fill="isWide"
                :stack-limit="props.stackLimits.tasks"
            />

            <!-- Kostnaderna. Utan kostnadsrader visas det tomma läget i
                 stället för ringen (ADR-0073 § 4). Bildtexten i ringens mitt
                 säger *Total* och inte *This month*: den fasta summeringen är
                 hela containern och har ingen period (ADR-0038). -->
            <UiCard v-else-if="tile.i === 'costs'" :fill="isWide">
                <template #heading>
                    <UiIcon name="cost" />
                    {{ t('container.overview.costs') }}
                </template>

                <UiEmptyState v-if="props.costs.totals.length === 0">
                    {{ t('container.overview.costs_empty') }}
                </UiEmptyState>

                <TransactionDonut
                    v-else
                    :totals="props.costs.totals"
                    :breakdown="props.costs.breakdown"
                    :label="t('container.overview.costs_total')"
                    :slice-href="costSliceHref"
                    :href="costsUrl"
                />

                <!-- Nettot under totalen, bara när containern har en intäkt
                     (issue 1782 · ADR-0102 § Riktning 6). Donuten är oförändrad. -->
                <ul v-if="costsHaveIncome" class="mt-3 flex flex-wrap gap-x-4 gap-y-1">
                    <li v-for="total in props.costs.totals" :key="total.currency" class="text-body text-ink">
                        {{ t('container.overview.costs_net') }}: {{ formatAmount(total.net ?? 0, total.currency) }}
                    </li>
                </ul>
            </UiCard>

            <ContainerDetailsPanel v-else-if="tile.i === 'details'" :details="props.details" :fill="isWide" />

            <!-- Items (ADR-0126 § 4): bilderna är en egen panel. -->
            <UiCard v-else-if="tile.i === 'items'" :fill="isWide">
                    <template #heading>
                        <UiIcon name="item" />
                        {{ t('container.overview.items') }}
                    </template>

                    <template #action>
                        <Link
                            :href="itemListUrl"
                            class="inline-flex min-h-11 items-center text-accent hover:underline"
                        >
                            {{ t('container.overview.view_all') }}
                        </Link>
                    </template>

                    <UiEmptyState v-if="props.items.length === 0">
                        {{ t('item.index.empty') }}
                    </UiEmptyState>

                    <!--
                        Listan är en <ul> och raderna är <li> — formen `ItemRow`
                        ritar — så en skärmläsare hör hur många rader det finns
                        innan den läser den första. Två kolumner över `lg:`
                        enligt docs/Design/container.jpeg, en under.
                    -->
                    <div v-else ref="itemsBox" class="@container min-h-0 flex-1 overflow-hidden">
                        <ul class="@2xl:grid @2xl:grid-cols-2 @2xl:gap-x-8">
                            <ItemRow
                                v-for="(item, index) in props.items"
                                v-show="itemsShown === null || index < itemsShown"
                                :key="item.ulid"
                                :item="item"
                                :cover="props.covers[item.ulid]"
                                :container-ulid="props.container.ulid"
                            />
                        </ul>
                    </div>

                    <Link
                        v-if="itemsShown !== null && props.items.length > itemsShown"
                        :href="itemListUrl"
                        class="inline-flex min-h-11 shrink-0 items-center text-accent hover:underline"
                    >
                        {{ t('container.overview.more', { count: props.items.length - itemsShown }) }}
                    </Link>
            </UiCard>

            <!-- Senaste bilder (ADR-0126 § 4): en egen panel med ett tomt läge. -->
            <RecentImagesPanel
                v-else-if="tile.i === 'images'"
                :images="props.recentImages"
                :container-ulid="props.container.ulid"
                :fill="isWide"
                :stack-limit="props.stackLimits.images"
            />

            <!-- Senaste aktiviteter. Raden är `HistoryRow` och ber INTE om
                 containerraden (issue 126). Det tomma läget är
                 historikflikens eget ord. -->
            <UiCard v-else-if="tile.i === 'activity'" :fill="isWide">
                <template #heading>
                    <UiIcon name="history" />
                    {{ t('container.overview.activity') }}
                </template>

                <UiEmptyState v-if="props.events.length === 0">
                    {{ t('audit.history.empty') }}
                </UiEmptyState>

                <div v-else ref="activityBox" class="@container min-h-0 flex-1 overflow-hidden">
                    <ul class="flex flex-col divide-y divide-slate-200">
                        <HistoryRow
                            v-for="(event, index) in props.events"
                            v-show="activityShown === null || index < activityShown"
                            :key="event.ulid"
                            :row="event"
                        />
                    </ul>
                </div>

                <Link
                    v-if="activityShown !== null && props.events.length > activityShown"
                    :href="activityUrl"
                    class="inline-flex min-h-11 shrink-0 items-center text-accent hover:underline"
                >
                    {{ t('container.overview.more', { count: props.events.length - activityShown }) }}
                </Link>
            </UiCard>
        </OverviewPanelFrame>
        </component>
        </component>

        <section v-if="editing && hiddenTiles.length > 0" class="mt-8">
            <h2 tabindex="-1" data-hidden-heading class="text-title font-semibold text-ink">
                {{ t('container.overview.customize.hidden_heading') }}
            </h2>
            <ul class="mt-2 flex flex-wrap gap-2">
                <li v-for="tile in hiddenTiles" :key="tile.i">
                    <button
                        type="button"
                        class="inline-flex min-h-11 items-center gap-2 rounded-card border border-border px-3 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent"
                        :data-add="tile.i"
                        @click="addTile(tile.i)"
                    >
                        <UiIcon name="add" />
                        {{ t('container.overview.customize.add', { panel: panelNames[tile.i] }) }}
                    </button>
                </li>
            </ul>
        </section>
    </div>
</template>
