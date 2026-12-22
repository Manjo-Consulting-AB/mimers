<script setup>
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import AppHero from '../../components/AppHero.vue';
import TransactionCategoryBreakdown from '../../components/TransactionCategoryBreakdown.vue';
import TransactionBars from '../../components/TransactionBars.vue';
import TransactionFilterBar from '../../components/TransactionFilterBar.vue';
import TransactionTable from '../../components/TransactionTable.vue';
import TransactionTimeChart from '../../components/TransactionTimeChart.vue';
import UiCard from '../../components/UiCard.vue';
import FinanceCurrencyTable from '../../components/FinanceCurrencyTable.vue';
import FinanceStats from '../../components/FinanceStats.vue';
import FinancePrintLine from '../../components/FinancePrintLine.vue';
import FinanceToolbar from '../../components/FinanceToolbar.vue';
import { chooseCurrency } from '../../components/financeCurrency.js';
import { useFormat } from '../../composables/useFormat.js';
import { useTranslations } from '../../composables/useTranslations.js';

defineOptions({ layout: AppLayout });

/*
 * Finances över hela kontot — rapportvyn ritas ur `report` (issue 1807 ·
 * ADR-0103 Riktning 4, 5 och 7), den fria halvan är issue 1806 · [[ADR-0103
 * Finances över hela kontot]] Riktning 3. Samma innehåll som containerns flik
 * (`Containers/Costs.vue`), men över varje container användaren når.
 *
 * **Sidan räknar ingenting.** Brickorna, staplarna och raderna kommer
 * färdiga ur App\Http\Controllers\FinanceController. Summorna är per valuta
 * och aldrig en summa över två; nettoraden ritas bara när det finns intäkter.
 * Brickorna och staplarna per container är fasta och påverkas inte av ett filter.
 *
 * **`report`** är `null` när ingen container ingår i rapporten, och då ritas
 * uppgraderingsytan i stället för filterraden. Filtret läses ur `report.filter`,
 * aldrig ur adressen. Containerfältets alternativ är de containrar som bär
 * utgifter (`byContainer`), den enda lista sidan har. Källan är tillfällig
 * (arkitektsvaret på #1807): containrar med bara intäkter saknas, och
 * containrar utanför rapporten går att välja men ger ett tomt urval. En
 * uppföljning ger FinanceController en `filterOptions`; fram till dess ritar
 * filterraden bara container, riktning och period.
 *
 * Tabellen ritar kolumnen *Container*, och varje rad länkar till itemets
 * kostnadsflik i radens egen container.
 */
const props = defineProps({
    /* Total per valuta: `[{currency, amount, count, income, net}]`. */
    totals: { type: Array, required: true },
    /* *This year* per valuta. */
    yearTotals: { type: Array, required: true },
    /* Utgifter per container: `[{key: {ulid, name}, totals}]`. */
    byContainer: { type: Array, required: true },
    /* Årtalet, räknat på servern i användarens tidszon. */
    year: { type: Number, required: true },
    /* En sida rader (paginatorn), med `container` på varje rad. */
    rows: { type: Object, required: true },
    /* `{filter, period, breakdown, comparison, excluded}`, eller null utan rapport. */
    report: { type: Object, default: null },
    /* Taggarna `[{ulid, name, color}]`; tom utom när exakt en container är vald. */
    tagOptions: { type: Array, required: true },
});

const { t } = useTranslations();
const { formatAmount } = useFormat();

const filterOptions = computed(() => ({
    containers: props.byContainer.map((group) => group.key),
    tags: props.tagOptions,
}));

/* Klicket på en tagg i en rad lägger den i filtret (ADR-0124 § 9). */
const filterBar = ref(null);

/*
 * Bara väljarens egna taggar går att klicka på, och aldrig med fler än en
 * container vald. `tagOptions` räcker inte ensam: servern snävar ett urval till
 * de rapporterbara, och den ofiltrerade listan har rader från andra containrar.
 */
const clickableTags = computed(() => (
    props.report !== null && (props.report.filter.container ?? []).length <= 1
        ? props.tagOptions.map((tag) => tag.ulid)
        : []
));

const hasRows = computed(() => props.rows.data.length > 0);

/*
 * Valutan (ADR-0131): rapportens totaler med rapport, annars de fasta.
 * `/finances` har ingen egen valuta att föredra, så utan val vinner den med
 * flest transaktioner. Valet är webbläsarens.
 */
const basis = computed(() => (props.report !== null ? props.report.totals : props.totals));
const currencies = computed(() => basis.value.map((total) => total.currency));
const picked = ref(null);
const currency = computed(() => chooseCurrency(basis.value, null, picked.value));
const only = (rows) => (rows ?? []).filter((row) => row.currency === currency.value);
const hasExpense = computed(() => (only(basis.value)[0]?.amount ?? 0) > 0);
const byContainerBreakdown = computed(() => props.report?.breakdown?.group_by === 'container');
const categoryTotals = computed(() => only(props.report?.breakdown?.totals));
const chartHasIncome = computed(() => only(props.report?.period?.totals).some((total) => (total.income ?? 0) > 0));
const showBreakdown = computed(() => props.report !== null
    && props.report.breakdown.groups.length > 0
    && categoryTotals.value.some((total) => total.amount > 0));
const showItems = computed(() => props.report !== null
    && props.report.items.groups.length > 0
    && only(props.report.totals).some((total) => total.amount > 0));

/* En container i nedbrytningen länkar till rapporten för just den containern. */
const containerHref = (ulid) => `/finances?container[]=${ulid}`;
</script>

<template>
    <Head :title="t('finances.title')" />

    <!--
        Hjälten (issue 437 och 438 · [[ADR-0090 Dashboardens hjälte]] § Tillägg
        2026-11-22) bär rubriken och undertiteln, som på de andra toppsidorna.
        Rubriknyckeln är sidans egen; avståndet under bandet är dokumentsidans.
    -->
    <AppHero
        :heading="t('finances.heading')"
        :subtitle="t('hero.subtitle.finances')"
    />

    <!-- Containrar utanför rapporten står före brickorna (ADR-0131). -->
    <p
        v-if="report && report.excluded > 0"
        role="status"
        class="mt-6 text-meta text-ink-muted"
    >
        {{ t(report.excluded === 1 ? 'finances.excluded_one' : 'finances.excluded', { count: report.excluded }) }}
    </p>

    <TransactionFilterBar
        v-if="report !== null"
        ref="filterBar"
        :filter="report.filter"
        :options="filterOptions"
    >
        <FinanceToolbar :currencies="currencies" :model-value="currency" @update:model-value="picked = $event" />
    </TransactionFilterBar>

    <div v-else class="mt-6 flex flex-wrap items-end gap-3 print:hidden sm:justify-end">
        <FinanceToolbar :currencies="currencies" :model-value="currency" @update:model-value="picked = $event" />
    </div>

    <FinancePrintLine :filter="report !== null ? report.filter : null" :currency="currency" />

    <FinanceStats
        :totals="basis"
        :currency="currency"
        :comparison="report !== null ? report.comparison : null"
        :year-totals="report !== null ? null : yearTotals"
        :year="year"
        :heading="report !== null ? null : t('container.costs.all_time')"
    />

    <FinanceCurrencyTable v-if="currencies.length > 1" :totals="basis" />

    <!-- Utan rapport: staplar per container, för den valda valutan. -->
    <div v-if="report === null && hasExpense" class="mt-8 break-inside-avoid">
        <UiCard>
            <template #heading>{{ t('finances.donut') }}</template>

            <TransactionBars :totals="only(totals)" :groups="byContainer" />
        </UiCard>
    </div>

    <div
        v-if="report === null"
        class="mt-6 rounded-card border border-border bg-surface-sunken p-4 text-body text-ink"
    >
        <p>{{ t('container.costs.upgrade') }}</p>
    </div>

    <template v-else>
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

        <!-- Nedbrytningen och itemen sida vid sida från `lg:`; finns bara ett
             av korten får det hela bredden. -->
        <div
            v-if="showBreakdown || showItems"
            class="mt-8 grid gap-8"
            :class="showBreakdown && showItems ? 'lg:grid-cols-2' : ''"
        >
            <UiCard v-if="showBreakdown" class="break-inside-avoid">
                <template #heading>
                    {{ t(byContainerBreakdown ? 'finances.breakdown_container' : 'finances.breakdown_category') }}
                </template>

                <TransactionBars
                    v-if="byContainerBreakdown"
                    :totals="categoryTotals"
                    :groups="report.breakdown.groups"
                    :row-href="containerHref"
                />
                <TransactionCategoryBreakdown
                    v-else
                    :totals="categoryTotals"
                    :groups="report.breakdown.groups"
                />
            </UiCard>

            <UiCard v-if="showItems" class="break-inside-avoid">
                <template #heading>{{ t('container.costs.donut') }}</template>

                <TransactionBars :totals="only(report.totals)" :groups="report.items.groups" />
            </UiCard>
        </div>
    </template>

    <div class="mt-8">
        <h2 class="text-title font-semibold text-ink">{{ t('finances.heading') }}</h2>

        <p v-if="! hasRows" class="mt-2 text-body text-ink-muted">
            {{ t('finances.empty') }}
        </p>

        <TransactionTable
            v-else
            :rows="rows.data"
            show-container
            :tags-clickable="clickableTags"
            @tag="filterBar?.addTag($event)"
        />

        <nav
            v-if="rows.last_page > 1"
            class="mt-4 flex flex-wrap items-center gap-4 text-body print:hidden"
        >
            <Link
                v-if="rows.prev_page_url"
                :href="rows.prev_page_url"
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
                :href="rows.next_page_url"
                preserve-scroll
                preserve-state
                class="inline-flex min-h-11 items-center text-accent hover:underline"
            >
                {{ t('container.costs.next') }}
            </Link>
        </nav>
    </div>
</template>
