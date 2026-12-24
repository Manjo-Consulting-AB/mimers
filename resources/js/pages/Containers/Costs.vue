<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import ContainerLayout from '../../layouts/ContainerLayout.vue';
import TransactionCategoryBreakdown from '../../components/TransactionCategoryBreakdown.vue';
import TransactionBars from '../../components/TransactionBars.vue';
import TransactionFilterBar from '../../components/TransactionFilterBar.vue';
import TransactionForm from '../../components/TransactionForm.vue';
import TransactionTable from '../../components/TransactionTable.vue';
import TransactionTimeChart from '../../components/TransactionTimeChart.vue';
import InlineCreate from '../../components/InlineCreate.vue';
import UiCard from '../../components/UiCard.vue';
import UiConfirmDialog from '../../components/UiConfirmDialog.vue';
import UiIcon from '../../components/UiIcon.vue';
import FinanceCurrencyTable from '../../components/FinanceCurrencyTable.vue';
import FinanceStats from '../../components/FinanceStats.vue';
import FinancePrintLine from '../../components/FinancePrintLine.vue';
import FinanceToolbar from '../../components/FinanceToolbar.vue';
import { chooseCurrency } from '../../components/financeCurrency.js';
import { useFormat } from '../../composables/useFormat.js';
import { useInlineCreate } from '../../composables/useInlineCreate.js';
import { useTranslations } from '../../composables/useTranslations.js';

defineOptions({
    layout: (props) => [
        [AppLayout, { create: props.create }],
        [ContainerLayout, { hero: 'compact', container: props.container, can: props.can }],
    ],
});

/*
 * Containerns kostnadsflik — den fria delen, se issue 175 · [[ADR-0050
 * Desktopdesignen]] § 9 och `docs/Design/kostnader.png`.
 *
 * Sidan ligger i ContainerLayout och bär den prop layouten kräver: `container`
 * ur App\Http\Resources\ContainerResource — samma kontrakt som översikten,
 * itemlistan, uppgiftsfliken och historiken. Hjälten är `compact` som på varje
 * flik utom översikten (issue 170), och `can` bär hjältens *Redigera
 * container*.
 *
 * **Sidan räknar ingenting** ([[ADR-0024 Tunna controllers och actions]]).
 * Talen kommer färdigsummerade ur App\Support\Transaction\CostReport — `costs` är
 * `summary()` och `yearCosts` är `yearForContainer()` — och raderna ur
 * App\Actions\Transaction\ListContainerCosts. Vyn ritar, formaterar och länkar; den
 * summerar aldrig två valutor och sorterar aldrig en rad.
 *
 * **Brickorna är en per valuta och aldrig en summa över två.** Valutor
 * summeras inte ihop ([[ADR-0040 Underträdets summor]] § Konsekvenser), så
 * `costs.totals` och `yearCosts` är listor med en post per valuta och vyn
 * ritar en tuta per post. En användare med två valutor möts av fyra tutor och
 * aldrig av ett tal som ingen växelkurs ligger bakom. Beloppet bär självt sin
 * valuta — `formatAmount` skriver den med `Intl`s valutastil — så två tutor
 * med samma etikett går ändå att skilja åt.
 *
 * **De två fasta perioderna är kvar och påverkas inte av filtret.** *Totalt*
 * är hela containern och *I år* är innevarande kalenderår; båda är fasta och
 * därför fria, och ingen av dem går att byta ([[ADR-0038 Gränsen för Pro i
 * kostnaderna]] § Beslut). En fast summering är densamma varje gång den visas,
 * och en bricka som rörde sig med filtret hade varit en fråga. Det är därför
 * `costs` och `yearCosts` ritas ur `summary()` och `yearForContainer()` och
 * aldrig ur `report`.
 *
 * **Pro-delen ritas bara för en Pro-användare** (Beslut 2). `report` är `null`
 * för en gratisanvändare, och då ritas varken filterfältet, grafen,
 * nedbrytningen eller jämförelsen — uppgraderingsytan står där i stället.
 * Grinden är serverns: kontrollern läser `canReport` INNAN den rör
 * querysträngen, så en gratisanvändare som skriver en period i adressfältet
 * får exakt samma sida som utan. Vyn prövar samma flagga och ingenting annat.
 *
 * **Tabellen följer perioden för Pro.** `rows` är samma fråga som grafen och
 * nedbrytningen räknas ur, så en rad som syns i tabellen räknas i talen och
 * tvärtom. Sidnumreringen bygger därför sina länkar med filtret kvar: en
 * `?page=2` utan period hade tyst bytt fråga mitt i en listning.
 *
 * **Årtalet kommer ur `year`-proppen och aldrig ur klientens klocka.**
 * Servern räknade fram det ur användarens tidszon, och klientens klocka är
 * inte hennes tidszon: en vinterresa eller en felställd dator hade flyttat
 * etiketten utan att flytta talet.
 *
 * **Staplarna per item ritas ur `costs` och inte ur `yearCosts`.** Bitarna är de items
 * som bär kostnadsraderna i HELA containern ([[ADR-0040 Underträdets summor]],
 * [[ADR-0041 Itemets vy]] § Rättelsen av ADR-0040), och ringens bildtext säger
 * *Total* av samma skäl som på översikten: mängden har ingen period. Panelen
 * ritas bara när containern har minst en rad — en rubrik över en tom ring är
 * ett påstående om att det finns något att visa.
 *
 * **Uppgraderingsytan står där Pro-delen kommer att stå** (Beslut 4), och
 * bara när `canReport` är falsk. `canReport` är serverns svar på
 * `planLimit('cost_reports')` på CONTAINERNS konto — samma läsning som
 * CostReportController gör — och den ritar ingenting när den är sann: 176
 * fyller platsen. Länken till planvyn ritas ur `canUpgrade`, som är samma
 * policyfråga som plansidan själv ställer; en gäst med en itemgrant är inte
 * medlem i kontot och möter i stället en mening om att ägaren kan uppgradera.
 * En länk ingen får följa är en död länk (issue 174 § Beslut 5).
 *
 * **Lägg till kostnad skriver ingenting härifrån** (Beslut 1). Knappen är en
 * `<details>` — samma grepp som *Avancerat* i delningsformuläret och
 * strukturpanelen, och inget eget öppet-tillstånd i JavaScript — och listan
 * innehåller de items användaren får SKAPA på, ur `items`-proppen. Ett val
 * leder till itemets kostnadsflik `?tab=costs` (issue 168), där raden skrivs.
 * Är listan tom ritas ingen knapp: en meny man inte får använda är en meny
 * utan rader, och en knapp som öppnar ingenting är en död yta.
 *
 * **Tomma containern.** Har containern inga rader ritas inga staplar och
 * ingen tabell — bara meningen att det inte finns några kostnader. Sidans
 * `<h1>` står kvar: rubriken är var man är och inte vad som finns där.
 *
 * **Ingen sträng i JavaScript** (issue 52 · [[ADR-0013 Språk och i18n]]):
 * rubriken, flikens namn i webbläsaren, knappen, brickornas etiketter,
 * tabellrubrikerna, tomtexten, sidnumreringen och uppgraderingsytans tre
 * meningar kommer ur `t()` under `container.costs.*` och `container.nav.costs`.
 */
const props = defineProps({
    /* Containern ur App\Http\Resources\ContainerResource. */
    container: { type: Object, required: true },
    /*
     * `{ update }` — hjältens *Redigera container*. Flaggan är serverns svar
     * på samma policyfråga som rutten `PATCH /containers/{container}` ställer.
     */
    can: { type: Object, default: null },
    /*
     * Den fasta summeringen för HELA containern: `{ totals, breakdown }` ur
     * CostReport::summary(). `totals` är en post per valuta, `breakdown` en
     * post per item som bär kostnadsrader.
     */
    costs: { type: Object, required: true },
    /* *I år*: samma form som `costs.totals`, avgränsad till kalenderåret. */
    yearCosts: { type: Array, required: true },
    /* Årtalet *I år* räknar, räknat på servern ur användarens tidszon. */
    year: { type: Number, required: true },
    /*
     * En sida rader, nyast först, ur App\Actions\Transaction\ListContainerCosts —
     * formen är Laravels paginator, så `data`, `current_page` och `last_page`
     * kommer rakt igenom.
     */
    rows: { type: Object, required: true },
    /*
     * Items användaren får skapa en kostnadsrad på: `[{ulid, name}]`,
     * sorterade på namn. Tom när ingen item får användas — och då ritas ingen
     * knapp.
     */
    items: { type: Array, required: true },
    /*
     * Plusknappens mål på den här fliken (M28 · testarnas fynd 2026-10-07):
     * en meny med samma items som `items` — ett val leder till itemets
     * kostnadsflik. Servern bygger den ur samma lista, så samma grindar gäller,
     * och en tom lista ger `null`: ingen meny, ingen knapp.
     */
    create: { type: Object, default: null },
    /*
     * Pro-grinden, läst på containerns konto: `planLimit('cost_reports')`.
     * Falsk ritar uppgraderingsytan, sann ritar ingenting (issue 176 fyller
     * platsen).
     */
    canReport: { type: Boolean, required: true },
    /*
     * Får användaren öppna containerns kontos plansida? Samma fråga som
     * App\Http\Controllers\Settings\PlanController::index() ställer.
     */
    canUpgrade: { type: Boolean, required: true },
    /*
     * Pro-delen (issue 176): `{ filter, period, category, comparison }` ur
     * CostReport, eller `null` för en gratisanvändare. `filter` är perioden så
     * som servern tillämpade den — innevarande kalendermånad när ingen gräns
     * namngavs, och `null` för en gräns användaren lämnade öppen — och är den
     * enda källa vyn har till vilket filter som gäller.
     */
    report: { type: Object, default: null },
    /*
     * Filterfältets alternativ: `{ items, categories, suppliers }`, alla
     * redan omfångsfiltrerade av servern. `null` för en gratisanvändare, som
     * inte har något fält att fylla.
     */
    filterOptions: { type: Object, default: null },
    /* Formulärets förval: `{currency}` ur containerns arv ([[ADR-0037 Valutans arv]]). */
    costDefaults: { type: Object, required: true },
    /* Containerns levande taggar till formuläret (issue 2368); `[]` för den som inte får skapa. */
    transactionTags: { type: Array, required: true },
    /* ULID:en på raden som just skrevs (serverns flash `created_cost`), eller null. */
    createdCost: { type: String, default: null },
});

const page = usePage();

const { t } = useTranslations();
const { formatAmount } = useFormat();

const base = computed(() => `/containers/${props.container.ulid}/costs`);

/*
 * Registreringsraden (issue 1170 · [[ADR-0074 Registrering i vyn]] § 1–3 och
 * tillägget om *Costs*). `open` och `dirty` ägs av vyn: skalet fäller ut och
 * frågar vid Escape, formuläret rapporterar sina osparade ändringar.
 *
 * **Itemet** väljs i en `<details>` som platsknappen på *To do*. Har
 * containern exakt ett item är det förvalt. Valet är vyns och står kvar efter
 * en sparning, och ett val byter ingen sida.
 *
 * **Markeringen:** `createdCost` är den nya radens ULID. Finns den i `rows`
 * markeras den i 2000 ms, annars säger `hiddenNotice` att perioden, filtret
 * eller sidan döljer den. Vyn räknar ingenting själv.
 */
const createOpen = ref(false);
const createDirty = ref(false);
const formKey = ref(0);
const confirmingCancel = ref(false);

const chosen = ref(null);
const itemMenu = ref(null);
const selected = computed(() => chosen.value ?? (props.items.length === 1 ? props.items[0] : null));

function chooseItem(item) {
    chosen.value = item;
    itemMenu.value.open = false;
    itemMenu.value.querySelector('summary')?.focus();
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

/* Stängs raden kastas det osparade: formuläret byggs om med sina förval. */
function setOpen(open) {
    if (! open) {
        formKey.value += 1;
        createDirty.value = false;
    }

    createOpen.value = open;
}

/*
 * Plusknappen i skalet öppnar formuläret (issue 1400 · [[ADR-0074
 * Registrering i vyn]] § 7). Klicket kommer upp genom useInlineCreate, för
 * knappen ägs av skalet och formuläret av sidan. Formuläret rullas in i
 * bilden — på mobilen sitter knappen längst ned — och första fältet får
 * fokus; är raden redan öppen stängs den inte, den får fokus igen.
 */
const createBox = ref(null);

const { onRequest } = useInlineCreate();

/* Plusknappen i skalet och *Add cost* i verktygsraden gör exakt detsamma. */
async function openCreate() {
    setOpen(true);

    await nextTick();

    createBox.value?.scrollIntoView({ block: 'nearest' });
    createBox.value?.querySelector('summary, input, select, textarea, button')?.focus();
}

onRequest(openCreate);

function cancel() {
    if (createDirty.value) {
        confirmingCancel.value = true;

        return;
    }

    setOpen(false);
}

function discard() {
    confirmingCancel.value = false;
    setOpen(false);
}

/* Fokus går till beloppet: datum, valuta och item står kvar. */
async function onCreated() {
    await nextTick();
    document.getElementById('cost-amount')?.focus();
}

const highlight = ref(null);
const hiddenNotice = ref(false);
let highlightTimer = null;

watch(() => props.createdCost, (ulid) => {
    clearTimeout(highlightTimer);
    highlight.value = null;
    hiddenNotice.value = false;

    if (ulid === null) {
        return;
    }

    if (! props.rows.data.some((row) => row.ulid === ulid)) {
        hiddenNotice.value = true;

        return;
    }

    highlight.value = ulid;
    highlightTimer = setTimeout(() => {
        highlight.value = null;
    }, 2000);
});

onBeforeUnmount(() => clearTimeout(highlightTimer));

/* Dialogen är vyns; fokus stannar där formuläret lever, så den lånar ingen knapp. */
const dialogTrigger = { focus() {} };

/*
 * Plansidan väljer konto i sidan och följer med som `?account=` (issue 66a),
 * precis som ägarbytessidan bygger sin länk.
 */
const planUrl = computed(() => `/settings/plan?account=${props.container.account}`);

/*
 * Sidnumreringen. Adressen byggs här och inte ur paginatorns `next_page_url`:
 * den senare är absolut och bär `APP_URL` in i en Inertia-navigering, medan
 * varje annan href i skalet är relativ (App\Support\Frontend\CreateTarget
 * § docblock). Formen är densamma som TodoController bygger sina
 * markörlänkar i — vyn ritar bara den href den fick.
 *
 * **Filtret följer med** (issue 176): för en Pro-användare gäller perioden
 * tabellen, och en sida två utan period hade varit en annan fråga än sidan
 * ett. Nycklarna är desamma som filterfältet skickar, och `report` är `null`
 * för en gratisanvändare — då finns inget filter att ärva.
 */
const FILTER_KEYS = ['from', 'to', 'item', 'category', 'counterparty', 'kind'];

/*
 * Klicket på en tagg i en rad (ADR-0124 § 9). Utan rapporten i planen finns
 * inget filter: klicket visar uppgraderingsytan och adressen står kvar.
 */
const filterBar = ref(null);
const upgradeBox = ref(null);

function selectTag(ulid) {
    if (! props.canReport) {
        upgradeBox.value?.scrollIntoView({ block: 'center' });
        upgradeBox.value?.focus({ preventScroll: true });

        return;
    }

    filterBar.value?.addTag(ulid);
}

const pageUrl = (page) => {
    const params = new URLSearchParams({ page: String(page) });
    const filter = props.report?.filter;

    // Perioden (ADR-0131 § En period för hela sidan): ett namngivet spann
    // skickas som `range` utan datum, `12m` är förvalet och hålls utanför
    // adressen, och egna datum skickas som `from` och `to`.
    const range = filter?.range;
    const named = range !== undefined && range !== 'custom' && range !== '12m';

    if (named) {
        params.set('range', range);
    }

    for (const key of FILTER_KEYS) {
        if ((key === 'from' || key === 'to') && range !== undefined && range !== 'custom') {
            continue;
        }

        // `all` är förvalet och hålls utanför adressen.
        if (filter?.[key] && ! (key === 'kind' && filter[key] === 'all')) {
            params.set(key, filter[key]);
        }
    }

    for (const tag of filter?.tags ?? []) {
        params.append('tags[]', tag);
    }

    return `${base.value}?${params.toString()}`;
};

const hasRows = computed(() => props.rows.data.length > 0);

/*
 * Valutan (ADR-0131 § En valuta i taget). Underlaget är rapportens totaler
 * med rapport, annars de fasta; valet är webbläsarens, och `preserve-state`
 * på sidlänkarna och filteranropet låter det stå kvar.
 */
const reporting = computed(() => props.canReport && props.report !== null);
const basis = computed(() => (reporting.value ? props.report.totals : props.costs.totals));
const currencies = computed(() => basis.value.map((total) => total.currency));
const picked = ref(null);
const currency = computed(() => chooseCurrency(basis.value, props.costDefaults?.currency ?? null, picked.value));

const only = (rows) => (rows ?? []).filter((row) => row.currency === currency.value);
const chosenTotal = computed(() => only(basis.value)[0] ?? null);
const hasExpense = computed(() => (chosenTotal.value?.amount ?? 0) > 0);
const categoryTotals = computed(() => only(props.report?.category?.totals));
const showCategories = computed(() => reporting.value
    && props.report.category.groups.length > 0
    && categoryTotals.value.some((total) => total.amount > 0));
const chartHasIncome = computed(() => only(props.report?.period?.totals).some((total) => (total.income ?? 0) > 0));

/* Radens länk: itemets flik *Finances* i den här containern. */
const itemHref = (ulid) => `/containers/${props.container.ulid}/items/${ulid}?tab=costs`;

/*
 * Tabellens tomtext. En Pro-användares tabell följer alltid en period, så en
 * tom tabell säger något om perioden och inte om containern — *containern har
 * inga kostnader* hade varit falskt i samma stund en månad utan rader valdes.
 */
const emptyText = computed(() => (
    props.container.dormant
        ? t('container.dormant.tab_empty')
        : props.canReport ? t('container.costs.empty_filtered') : t('container.costs.empty')
));

</script>

<template>
    <Head :title="t('container.costs.title')" />

    <div>
        <h1 class="text-2xl font-semibold">{{ t('container.costs.heading') }}</h1>
    </div>

    <!--
        Verktygsraden (ADR-0131): perioden och filtren ägs av
        TransactionFilterBar och finns bara med rapport; valutaväljaren och
        *Add cost* är samma kontroller i båda fallen.
    -->
    <TransactionFilterBar
        v-if="reporting"
        ref="filterBar"
        :container-ulid="container.ulid"
        :filter="report.filter"
        :options="filterOptions"
    >
        <FinanceToolbar :currencies="currencies" :model-value="currency" @update:model-value="picked = $event" :can-add="items.length > 0" @add="openCreate" />
    </TransactionFilterBar>

    <div v-else class="mt-6 flex flex-wrap items-end gap-3 print:hidden sm:justify-end">
        <FinanceToolbar :currencies="currencies" :model-value="currency" @update:model-value="picked = $event" :can-add="items.length > 0" @add="openCreate" />
    </div>

    <!--
        Brickorna: en valuta, ur rapportens totaler med rapport och annars ur
        de fasta talen under *All time*. Aldrig en summa över två valutor.
    -->
    <FinancePrintLine :filter="reporting ? report.filter : null" :currency="currency" />

    <FinanceStats
        :totals="basis"
        :currency="currency"
        :comparison="reporting ? report.comparison : null"
        :year-totals="reporting ? null : yearCosts"
        :year="year"
        :heading="reporting ? null : t('container.costs.all_time')"
    />

    <FinanceCurrencyTable v-if="currencies.length > 1" :totals="basis" />

    <!--
        Uppgraderingsytan. Den ritas bara när `canReport` är falsk, och
        den står där Pro-delen står.
    -->
    <div
        v-if="! canReport"
        ref="upgradeBox"
        tabindex="-1"
        class="mt-6 rounded-card border border-border bg-surface-sunken p-4 text-body text-ink outline-none focus:ring-2 focus:ring-focus"
    >
        <p>{{ t('container.costs.upgrade') }}</p>

        <Link
            v-if="canUpgrade"
            :href="planUrl"
            class="mt-2 inline-flex min-h-11 items-center text-accent underline"
        >
            {{ t('container.costs.upgrade_link') }}
        </Link>

        <p v-else class="mt-2 text-ink-muted">{{ t('container.costs.upgrade_owner') }}</p>
    </div>

    <!-- Pro-delen: grafen och nedbrytningen, bara för den valda valutan. -->
    <template v-if="reporting">
        <div v-if="report.period.groups.length > 0 && only(report.period.totals).length > 0" class="mt-8 break-inside-avoid">
            <UiCard>
                <template #heading>{{ t(chartHasIncome ? 'container.costs.chart_income' : 'container.costs.chart') }}</template>

                <TransactionTimeChart
                    :groups="report.period.groups"
                    :totals="only(report.period.totals)"
                    :from="report.filter.from ?? null"
                    :to="report.filter.to ?? null"
                />
            </UiCard>
        </div>

    </template>

    <!-- Kategori och item sida vid sida från `lg:`; finns bara ett av korten
         får det hela bredden. Items: rapportens items med rapport, annars de
         fasta talen. -->
    <div
        v-if="showCategories || hasExpense"
        class="mt-8 grid gap-8"
        :class="showCategories && hasExpense ? 'lg:grid-cols-2' : ''"
    >
        <UiCard v-if="showCategories" class="break-inside-avoid">
            <template #heading>{{ t('container.costs.breakdown') }}</template>

            <TransactionCategoryBreakdown
                :totals="categoryTotals"
                :groups="report.category.groups"
            />
        </UiCard>

        <UiCard v-if="hasExpense" class="break-inside-avoid">
            <template #heading>{{ t('container.costs.donut') }}</template>

            <TransactionBars
                :totals="only(basis)"
                :groups="reporting ? report.items.groups : costs.breakdown"
                :row-href="itemHref"
            />
        </UiCard>
    </div>

    <!--
        Tabellen. Rubriken är *Kostnader* och inte bildens *Senaste
        kostnader*: det är hela listan, en sida i taget, och bildens
        *Senaste kostnader* är de första raderna av den (Beslut 1).
    -->
    <div class="mt-8">
        <h2 class="text-title font-semibold text-ink">{{ t('container.costs.heading') }}</h2>

        <!--
            Registreringsraden (ADR-0074 § 2): rad noll i listan den fyller
            på, efter brickorna, Pro-delen och staplarna. Ritas bara när
            användaren har ett item att skriva på.
        -->
        <div v-if="items.length > 0" ref="createBox" class="mt-4 print:hidden">
            <InlineCreate :open="createOpen" :label="t('container.costs.add')" :dirty="createDirty" @update:open="setOpen">
                <details ref="itemMenu" class="relative mb-4" @keydown="closeItemMenu">
                    <summary class="inline-flex min-h-11 cursor-pointer list-none items-center gap-2 rounded-control border border-border bg-surface px-3 text-meta font-medium text-ink hover:bg-surface-sunken">
                        <span class="max-w-40 truncate">
                            {{ selected === null ? t('container.costs.add_choose_item') : selected.name }}
                        </span>

                        <UiIcon name="chevron-down" :size="20" class="size-5 shrink-0" />
                    </summary>

                    <div class="absolute left-0 z-10 mt-2 w-64 rounded-card border border-border bg-surface p-3 shadow-sm">
                        <p class="text-meta text-ink-subtle">{{ t('container.costs.add_choose_item') }}</p>

                        <ul class="mt-1 flex max-h-80 flex-col overflow-y-auto">
                            <li v-for="item in items" :key="item.ulid">
                                <button
                                    type="button"
                                    :aria-current="selected?.ulid === item.ulid ? 'true' : undefined"
                                    class="flex min-h-11 w-full items-center justify-between gap-2 rounded-control px-2 text-left text-body text-ink hover:bg-surface-sunken"
                                    :class="{ 'font-semibold': selected?.ulid === item.ulid }"
                                    @click="chooseItem(item)"
                                >
                                    <span class="truncate">{{ item.name }}</span>
                                    <UiIcon v-if="selected?.ulid === item.ulid" name="check" :size="16" class="size-4 shrink-0 text-accent" />
                                </button>
                            </li>
                        </ul>
                    </div>
                </details>

                <TransactionForm
                    :key="formKey"
                    :container-ulid="container.ulid"
                    :item-ulid="selected?.ulid ?? null"
                    :cost-defaults="costDefaults"
                    :transaction-tags="transactionTags"
                    :return-to="page.url"
                    @dirty="createDirty = $event"
                    @created="onCreated"
                />

                <button
                    type="button"
                    class="mt-3 inline-flex min-h-11 items-center justify-center rounded-control border border-border bg-surface px-4 text-body font-medium text-ink outline-none hover:bg-surface-sunken focus-visible:ring-2 focus-visible:ring-focus"
                    @click="cancel"
                >
                    {{ t('confirm.cancel') }}
                </button>
            </InlineCreate>

            <p v-if="hiddenNotice" role="status" class="mt-1 text-meta text-ink-muted">
                {{ t('container.costs.created_hidden') }}
            </p>
        </div>

        <p v-if="! hasRows" class="mt-2 text-body text-ink-muted">
            {{ emptyText }}
        </p>

        <TransactionTable
            v-else
            :rows="rows.data"
            :container-ulid="container.ulid"
            :highlight="highlight"
            tags-clickable
            @tag="selectTag"
        />

        <!--
            Sidnumreringen. Länkarna ritas bara när det finns en sida att
            gå till, och sidtalet är serverns — vyn räknar inte sidor.
        -->
        <nav
            v-if="rows.last_page > 1"
            class="mt-4 flex flex-wrap items-center gap-4 text-body print:hidden"
        >
            <Link
                v-if="rows.prev_page_url"
                :href="pageUrl(rows.current_page - 1)"
                preserve-scroll
                preserve-state
                class="inline-flex min-h-11 items-center text-accent hover:underline"
            >
                {{ t('container.costs.previous') }}
            </Link>

            <span class="text-ink-muted">
                {{ t('container.costs.page', { page: rows.current_page, last: rows.last_page }) }}
            </span>

            <Link
                v-if="rows.next_page_url"
                :href="pageUrl(rows.current_page + 1)"
                preserve-scroll
                preserve-state
                class="inline-flex min-h-11 items-center text-accent hover:underline"
            >
                {{ t('container.costs.next') }}
            </Link>
        </nav>
    </div>

    <UiConfirmDialog
        :open="confirmingCancel"
        :heading="t('inline_create.discard.heading')"
        :cancel-label="t('inline_create.discard.cancel')"
        :confirm-label="t('inline_create.discard.confirm')"
        :trigger="dialogTrigger"
        @confirm="discard"
        @cancel="confirmingCancel = false"
    />
</template>
