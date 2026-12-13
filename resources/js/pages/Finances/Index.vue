<script setup>
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import AppHero from '../../components/AppHero.vue';
import TransactionCategoryBreakdown from '../../components/TransactionCategoryBreakdown.vue';
import TransactionDonut from '../../components/TransactionDonut.vue';
import TransactionFilterBar from '../../components/TransactionFilterBar.vue';
import TransactionTable from '../../components/TransactionTable.vue';
import TransactionTimeChart from '../../components/TransactionTimeChart.vue';
import UiCard from '../../components/UiCard.vue';
import UiStat from '../../components/UiStat.vue';
import { useFormat } from '../../composables/useFormat.js';
import { useTranslations } from '../../composables/useTranslations.js';

defineOptions({ layout: AppLayout });

/*
 * Finances över hela kontot — rapportvyn ritas ur `report` (issue 1807 ·
 * ADR-0103 Riktning 4, 5 och 7), den fria halvan är issue 1806 · [[ADR-0103
 * Finances över hela kontot]] Riktning 3. Samma innehåll som containerns flik
 * (`Containers/Costs.vue`), men över varje container användaren når.
 *
 * **Sidan räknar ingenting.** Brickorna, donuten och raderna kommer
 * färdiga ur App\Http\Controllers\FinanceController. Summorna är per valuta
 * och aldrig en summa över två; nettoraden ritas bara när det finns intäkter.
 * Brickorna och donuten är fasta och påverkas inte av ett filter.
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

const signedPercent = (percent) => `${percent > 0 ? '+' : ''}${percent}`;

/* En tårtbit länkar bara för en användare med rapport; `container[]` ersätter filtret. */
const sliceHref = computed(() => (
    props.report === null
        ? null
        : (ulid) => `/finances?container[]=${ulid}`
));

const byContainerBreakdown = computed(() => props.report?.breakdown?.group_by === 'container');

const hasRows = computed(() => props.rows.data.length > 0);
const hasCosts = computed(() => props.totals.length > 0);
const hasIncome = computed(() => props.totals.some((total) => (total.income ?? 0) !== 0));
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

    <div class="mt-4 flex flex-wrap gap-4">
        <template v-if="hasIncome">
            <template v-for="total in totals" :key="`total-${total.currency}`">
                <UiStat
                    :value="formatAmount(total.amount, total.currency)"
                    :label="t('item.cost.total_expenses')"
                />
                <UiStat
                    :value="formatAmount(total.income ?? 0, total.currency)"
                    :label="t('item.cost.total_income')"
                />
                <UiStat
                    :value="formatAmount(total.net ?? 0, total.currency)"
                    :label="t('item.cost.total_net')"
                />
            </template>
        </template>

        <template v-else>
            <UiStat
                v-for="total in totals"
                :key="`total-${total.currency}`"
                :value="formatAmount(total.amount, total.currency)"
                :label="t('container.costs.total')"
            />
        </template>

        <UiStat
            v-for="total in yearTotals"
            :key="`year-${total.currency}`"
            :value="formatAmount(total.amount, total.currency)"
            :label="t('container.costs.this_year', { year })"
        />
    </div>

    <div v-if="hasCosts" class="mt-8">
        <UiCard>
            <template #heading>{{ t('finances.donut') }}</template>

            <TransactionDonut
                :totals="totals"
                :breakdown="byContainer"
                :label="t('container.costs.total')"
                :slice-href="sliceHref"
            />
        </UiCard>
    </div>

    <p
        v-if="report && report.excluded > 0"
        role="status"
        class="mt-6 text-meta text-ink-muted"
    >
        {{ t(report.excluded === 1 ? 'finances.excluded_one' : 'finances.excluded', { count: report.excluded }) }}
    </p>

    <div
        v-if="report === null"
        class="mt-6 rounded-card border border-border bg-surface-sunken p-4 text-body text-ink"
    >
        <p>{{ t('container.costs.upgrade') }}</p>
    </div>

    <template v-else>
        <TransactionFilterBar :filter="report.filter" :options="filterOptions" ref="filterBar" />

        <div v-if="report.comparison.length > 0" class="mt-4">
            <p class="text-meta text-ink-subtle">{{ t('container.costs.comparison') }}</p>

            <ul class="mt-1 flex flex-wrap gap-4">
                <li v-for="row in report.comparison" :key="row.currency" class="text-body text-ink">
                    <span class="font-semibold">{{ formatAmount(row.current, row.currency) }}</span>

                    <span v-if="row.percent !== null" class="ml-2 text-ink-muted">
                        {{ t('container.costs.comparison_percent', { percent: signedPercent(row.percent) }) }}
                    </span>
                </li>
            </ul>
        </div>

        <div v-if="report.period.groups.length > 0" class="mt-8">
            <UiCard>
                <template #heading>{{ t('container.costs.chart') }}</template>

                <TransactionTimeChart :groups="report.period.groups" :totals="report.period.totals" />
            </UiCard>
        </div>

        <div v-if="report.breakdown.groups.length > 0" class="mt-8">
            <UiCard>
                <template #heading>
                    {{ t(byContainerBreakdown ? 'finances.breakdown_container' : 'finances.breakdown_category') }}
                </template>

                <TransactionCategoryBreakdown
                    :totals="report.breakdown.totals"
                    :groups="report.breakdown.groups"
                />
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
            class="mt-4 flex flex-wrap items-center gap-4 text-body"
        >
            <Link
                v-if="rows.prev_page_url"
                :href="rows.prev_page_url"
                preserve-scroll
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
                class="inline-flex min-h-11 items-center text-accent hover:underline"
            >
                {{ t('container.costs.next') }}
            </Link>
        </nav>
    </div>
</template>
