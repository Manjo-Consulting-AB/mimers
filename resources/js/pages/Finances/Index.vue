<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import TransactionDonut, { formatAmount } from '../../components/TransactionDonut.vue';
import TransactionTable from '../../components/TransactionTable.vue';
import UiCard from '../../components/UiCard.vue';
import UiStat from '../../components/UiStat.vue';
import { useTranslations } from '../../composables/useTranslations.js';

defineOptions({ layout: AppLayout });

/*
 * Finances över hela kontot — den fria halvan, se issue 1806 · [[ADR-0103
 * Finances över hela kontot]] Riktning 3. Samma innehåll som containerns flik
 * (`Containers/Costs.vue`), men över varje container användaren når.
 *
 * **Sidan räknar ingenting.** Brickorna, donuten och raderna kommer
 * färdiga ur App\Http\Controllers\FinanceController. Summorna är per valuta
 * och aldrig en summa över två; nettoraden ritas bara när det finns intäkter.
 * Brickorna och donuten är fasta och påverkas inte av ett filter.
 *
 * **`report` ritas inte här** — proppen kommer med, men rapportens yta bygger
 * issue 535. Tabellen ritar kolumnen *Container*, och varje rad länkar till
 * itemets kostnadsflik i radens egen container.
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
    /* Rapportens proppar, eller null. Ritas först i issue 535. */
    report: { type: Object, default: null },
});

const { t } = useTranslations();

const hasRows = computed(() => props.rows.data.length > 0);
const hasCosts = computed(() => props.totals.length > 0);
const hasIncome = computed(() => props.totals.some((total) => (total.income ?? 0) !== 0));

/*
 * Sidnumreringen bygger relativa länkar och tar med rapportens filter, så att
 * en sida två inte byter fråga (samma regel som på containerns flik).
 */
const FILTER_KEYS = ['from', 'to', 'item', 'category', 'counterparty', 'kind'];

const pageUrl = (page) => {
    const params = new URLSearchParams({ page: String(page) });
    const filter = props.report?.filter;

    for (const key of FILTER_KEYS) {
        if (filter?.[key] && ! (key === 'kind' && filter[key] === 'all')) {
            params.set(key, filter[key]);
        }
    }

    for (const ulid of filter?.container ?? []) {
        params.append('container[]', ulid);
    }

    return `/finances?${params.toString()}`;
};
</script>

<template>
    <Head :title="t('finances.title')" />

    <div>
        <h1 class="text-2xl font-semibold">{{ t('finances.heading') }}</h1>
    </div>

    <div class="mt-6 flex flex-wrap gap-4">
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
            />
        </UiCard>
    </div>

    <div class="mt-8">
        <h2 class="text-title font-semibold text-ink">{{ t('finances.heading') }}</h2>

        <p v-if="! hasRows" class="mt-2 text-body text-ink-muted">
            {{ t('finances.empty') }}
        </p>

        <TransactionTable v-else :rows="rows.data" show-container />

        <nav
            v-if="rows.last_page > 1"
            class="mt-4 flex flex-wrap items-center gap-4 text-body"
        >
            <Link
                v-if="rows.prev_page_url"
                :href="pageUrl(rows.current_page - 1)"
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
                :href="pageUrl(rows.current_page + 1)"
                preserve-scroll
                class="inline-flex min-h-11 items-center text-accent hover:underline"
            >
                {{ t('container.costs.next') }}
            </Link>
        </nav>
    </div>
</template>
