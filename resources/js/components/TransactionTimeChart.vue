<script>
/*
 * Månadsnamnen kommer ur `Intl` och inte ur en egen lista — CLDR bär orden,
 * och en egen tabell hade varit en andra sanning om vad en månad heter.
 *
 * **Månadsnamnet är ett ord och följer språket** ([[ADR-0114 Format för tal
 * och datum]] § 4): etiketten är *Dec 26* även för en användare med `sv-SE`
 * som format. Därför tar funktionen språket och inte formatet, och
 * anroparen skickar `page.props.locale`. Årtalet står med två siffror, för en
 * period kan spänna över ett årsskifte och *Sep* ensamt hade varit tvetydigt
 * så snart spannet är längre än tolv månader.
 */
/**
 * '2026-09' → 'Sep 26' på språket `locale`. Periodnyckeln kommer ur
 * `substr(incurred_on, 1, 7)` (CostReport::groupByPeriod) och är alltid på
 * den formen.
 */
export function periodLabel(period, locale) {
    const [year, month] = String(period).split('-');

    return new Intl.DateTimeFormat(locale, { month: 'short', year: '2-digit' })
        .format(new Date(Number(year), Number(month) - 1, 1));
}
</script>

<script setup>
import { computed, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useFormat } from '../composables/useFormat.js';
import { useTranslations } from '../composables/useTranslations.js';
import { fillMonths } from './financeChart.js';

/*
 * Kostnader över tid — Pro-delen, se issue 176 · [[ADR-0131 Finances en valuta
 * och en period]] § Diagrammen.
 *
 * **SVG för hand, inget diagrampaket.** Staplarna är `<rect>` i en `viewBox`
 * med `preserveAspectRatio="none"`, så att grafen fyller kortets bredd. Därför
 * står ingen text i SVG:n — en text i en sträckt viewBox sträcks med. Y-axeln,
 * månadsnamnen, totalraden och teckenförklaringen är HTML.
 *
 * **Alla månader mellan periodens gränser ritas**, även de utan rader
 * (`fillMonths`). En tom månad är en lucka som syns.
 *
 * **En graf per valuta, och aldrig ett tal över två.** Servern skickar
 * färdigsummerade månader; det enda som beräknas här är staplehöjden.
 *
 * **En negativ månad ritas inte som en stapel.** Talet står kvar i raden
 * ovanför och i månadslistan.
 *
 * **Staplarna är dekorativa.** SVG:n är `aria-hidden`; månadslistan är
 * `sr-only` och bär samma sak som text.
 *
 * **Månadsnamnen glesas**: högst tolv, och högst fyra under `sm:`.
 */
const props = defineProps({
    /* Månaderna i stigande ordning: `[{key: {period}, totals: [{currency, amount, count}]}]`. */
    groups: { type: Array, required: true },
    /* Periodens total per valuta: `[{currency, amount, count}]`. */
    totals: { type: Array, required: true },
    /* Periodens gränser, `YYYY-MM-DD` eller null när de är öppna. */
    from: { type: String, default: null },
    to: { type: String, default: null },
});

const { t } = useTranslations();
const page = usePage();

const locale = computed(() => page.props.locale);
const { formatAmount } = useFormat();

const BASELINE = 30;
const MAX_HEIGHT = 30;
const MAX_LABELS = 12;
const MAX_LABELS_MOBILE = 4;

const expenseOf = (row) => (row === undefined ? 0 : (row.expense ?? ('income' in row ? 0 : row.amount)));
const incomeOf = (row) => row?.income ?? 0;

/* Månaden man pekar på eller trycker på: `currency:period`, eller null. */
const active = ref(null);

const press = (id) => {
    active.value = active.value === id ? null : id;
};

const leave = (event) => {
    if (event.pointerType === 'mouse') {
        active.value = null;
    }
};

const months = computed(() => fillMonths(props.groups, props.from, props.to));

const charts = computed(() => props.totals.map((total) => {
    const bars = months.value.map((group) => {
        const row = group.totals.find((candidate) => candidate.currency === total.currency);

        return {
            period: group.key.period,
            id: `${total.currency}:${group.key.period}`,
            label: periodLabel(group.key.period, locale.value),
            amount: expenseOf(row),
            income: incomeOf(row),
        };
    });

    const hasIncome = bars.some((bar) => bar.income > 0);
    const peak = Math.max(0, ...bars.flatMap((bar) => [bar.amount, bar.income]));
    const scale = Math.max(1, peak);
    const step = 100 / Math.max(bars.length, 1);
    const series = hasIncome ? 2 : 1;
    const width = Math.min((step * 0.6) / series, 8);
    const labelStep = Math.max(1, Math.ceil(bars.length / MAX_LABELS));
    const mobileStep = Math.max(1, Math.ceil(bars.length / MAX_LABELS_MOBILE));

    const heightOf = (value) => (value > 0 ? Math.max((value / scale) * MAX_HEIGHT, 0.5) : 0);

    return {
        currency: total.currency,
        total: formatAmount(expenseOf(total), total.currency),
        hasIncome,
        incomeTotal: formatAmount(incomeOf(total), total.currency),
        peak: formatAmount(peak, total.currency),
        bars: bars.map((bar, index) => {
            const center = index * step + step / 2;
            const height = heightOf(bar.amount);
            const incomeHeight = heightOf(bar.income);
            const desktop = index % labelStep === 0;
            const mobile = index % mobileStep === 0;

            let labelClass = 'invisible';

            if (mobile && desktop) {
                labelClass = '';
            } else if (mobile) {
                labelClass = 'sm:invisible';
            } else if (desktop) {
                labelClass = 'max-sm:invisible';
            }

            return {
                ...bar,
                text: formatAmount(bar.amount, total.currency),
                incomeText: formatAmount(bar.income, total.currency),
                x: center - (width * series) / 2,
                incomeX: center - (width * series) / 2 + width,
                width,
                height,
                y: BASELINE - height,
                incomeHeight,
                incomeY: BASELINE - incomeHeight,
                labelClass,
            };
        }),
    };
}));

/* Raden ovanför grafen: perioden, eller månaden man pekar på. */
const summary = (chart) => {
    const bar = chart.bars.find((candidate) => candidate.id === active.value);

    if (bar !== undefined) {
        return chart.hasIncome
            ? `${bar.label}: ${bar.text} / ${bar.incomeText}`
            : `${bar.label}: ${bar.text}`;
    }

    return chart.hasIncome
        ? `${t('item.cost.total_expenses')}: ${chart.total} · ${t('item.cost.total_income')}: ${chart.incomeTotal}`
        : `${t('container.costs.total')}: ${chart.total}`;
};
</script>

<template>
    <div class="flex flex-col gap-6">
        <div v-for="chart in charts" :key="chart.currency" class="flex min-w-0 flex-col gap-3">
            <!-- Raden finns alltid och har fast höjd, så att inget hoppar. -->
            <p class="min-h-6 text-body font-semibold text-ink" aria-live="off">{{ summary(chart) }}</p>

            <ul v-if="chart.hasIncome" class="flex flex-wrap gap-x-4 gap-y-1 text-meta text-ink-subtle">
                <li class="inline-flex items-center gap-1">
                    <span class="inline-block size-3 rounded-sm bg-accent [print-color-adjust:exact]" aria-hidden="true"></span>
                    {{ t('item.cost.total_expenses') }}
                </li>
                <li class="inline-flex items-center gap-1">
                    <span class="inline-block size-3 rounded-sm bg-success [print-color-adjust:exact]" aria-hidden="true"></span>
                    {{ t('item.cost.total_income') }}
                </li>
            </ul>

            <!-- `minmax(0, 1fr)`: etikettraden är min-content bred och drev annars
                 kolumnen, och därmed diagrammet, utanför kortet (M184). -->
            <div class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-2">
                <div class="flex h-40 flex-col justify-between text-meta text-ink-subtle" aria-hidden="true">
                    <span>{{ chart.peak }}</span>
                    <span>0</span>
                </div>

                <div class="relative h-40">
                    <svg
                        viewBox="0 0 100 30"
                        preserveAspectRatio="none"
                        class="h-full w-full"
                        aria-hidden="true"
                    >
                        <line
                            x1="0"
                            :y1="BASELINE"
                            x2="100"
                            :y2="BASELINE"
                            stroke="currentColor"
                            stroke-width="1"
                            vector-effect="non-scaling-stroke"
                            class="text-border"
                        />

                        <template v-for="bar in chart.bars" :key="bar.period">
                            <rect
                                v-if="bar.height > 0"
                                :x="bar.x"
                                :y="bar.y"
                                :width="bar.width"
                                :height="bar.height"
                                class="fill-accent"
                            />
                            <rect
                                v-if="bar.incomeHeight > 0"
                                :x="bar.incomeX"
                                :y="bar.incomeY"
                                :width="bar.width"
                                :height="bar.incomeHeight"
                                class="fill-success"
                            />
                        </template>
                    </svg>

                    <!-- Träffytor över månaderna: peka eller tryck för beloppet. -->
                    <div class="absolute inset-0 flex" aria-hidden="true">
                        <div
                            v-for="bar in chart.bars"
                            :key="bar.period"
                            class="min-w-0 flex-1"
                            :class="active === bar.id ? 'bg-surface-sunken/60' : ''"
                            @pointerenter="active = bar.id"
                            @pointerleave="leave"
                            @pointerdown="press(bar.id)"
                        ></div>
                    </div>
                </div>

                <div></div>
                <div class="flex text-meta text-ink-subtle" aria-hidden="true">
                    <div
                        v-for="bar in chart.bars"
                        :key="bar.period"
                        class="flex min-w-0 flex-1 justify-center"
                    >
                        <span class="whitespace-nowrap" :class="bar.labelClass">{{ bar.label }}</span>
                    </div>
                </div>
            </div>

            <!-- Listan bär grafen som text: månad och belopp. -->
            <ul class="sr-only">
                <li v-for="bar in chart.bars" :key="bar.period">
                    {{ bar.label }}: {{ bar.text }}<template v-if="chart.hasIncome"> / {{ bar.incomeText }}</template>
                </li>
            </ul>
        </div>
    </div>
</template>
