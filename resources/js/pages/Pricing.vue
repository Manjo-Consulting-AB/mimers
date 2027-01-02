<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { publicPageLayout } from '../layouts/publicLayout.js';
import PublicPage from '../components/PublicPage.vue';
import DiscountPrice from '../components/landing/DiscountPrice.vue';
import { formatByteSize } from '../components/attachmentPresentation.js';
import { useDiscountOffer } from '../composables/useDiscountOffer.js';
import { useFormat } from '../composables/useFormat.js';
import { usePriceCurrency } from '../composables/usePriceCurrency.js';
import { useTranslations } from '../composables/useTranslations.js';

defineOptions({ layout: publicPageLayout });

/*
 * Prissidan, `/pricing` — M131 · issue #2134, [[ADR-0119 Startsidan och
 * prissidan]] § 2–8.
 *
 * **Ingen siffra och ingen gräns bor här.** Planerna, priserna,
 * grundarpriserna och gränserna kommer ur `App\Support\Plan\PlanSummary`, som
 * läser tabellen `plan`; knapparnas mål och de juridiska adresserna kommer ur
 * `PricingController`. Vyn formaterar beloppen med `formatAmount` ur
 * [[ADR-0114 Format för tal och datum]] och bytena med `formatByteSize`, samma
 * funktion som plansidan använder — den speglar serverns `Number::fileSize()`.
 *
 * **Jämförelsens radordning är sidans** (§ 3), därför står nycklarna i
 * `COMPARISON_ROWS` och inte i klassen: startsidan visar en sammanfattning och
 * behöver inte samma rader. Grundarprisraden ritas bara när någon plan bär ett
 * grundarpris, så `PRICING_SHOW_FOUNDER=false` tar bort både beloppet och
 * raden.
 *
 * **En knapp per plan** (§ 6). Alla tre går till `/register`, utan
 * planparameter. De juridiska länkarna
 * står direkt under knapparna, och raderna om momsen och landet under planerna
 * (§ 4 och § 7). Pro märks *Most popular*. Beloppen visas i den valuta
 * tidszonen pekar ut ([[ADR-0141 Priser i kronor och dollar]] § Tillägg
 * 2026-12-30 (2)).
 */
const props = defineProps({
    /*
     * Planerna i visningsordning: `{code, name, price, founder_price, prices,
     * founder_prices, limits, register_url}`. `prices` och `founder_prices` är
     * beloppet i minsta valutaenhet per valuta. `founder_price` och
     * `founder_prices` är null för Free och när grundarraden saknas eller är
     * avstängd. `limits` bär gränserna och funktionerna; `null` är obegränsat.
     */
    plans: { type: Array, required: true },

    /* De juridiska adresserna: `{terms, refund, privacy}`. */
    links: { type: Object, required: true },

    /* Slutdatumet för grundarpriset som `YYYY-MM-DD`, eller null när inget är satt. */
    founder_until: { type: String, default: null },

    /* Tidszonerna per valuta utom euro, ur `PriceCurrency::zones()`. */
    currency_zones: { type: Object, required: true },

    /* Sant när en gäst har en sparad rabattkod. Koden själv skickas aldrig. */
    discount_saved: { type: Boolean, default: false },

    /* Den fördröjda proppen: vad koden ger, `{state, plans}`. */
    discount: { type: Object, default: null },
});

const { t } = useTranslations();
const { formatAmount, formatLocale } = useFormat();
const { currency } = usePriceCurrency(props.currency_zones);
const { offerFor, priceHidden, notice } = useDiscountOffer(props, currency);

/* Den mörka Pro-kolumnen och det gula märket ritas bara för en gäst (ADR-0136 § 2). */
const isGuest = computed(() => !usePage().props.auth?.user);

/* Raden om gratiskontot: bara en gäst, bara på de betalda planerna (ADR-0137 § 1). */
function showUpgradeNote(plan) {
    return isGuest.value && plan.code !== 'free';
}

/* Gränserna och funktionerna i jämförelsens ordning (§ 3). */
const COMPARISON_ROWS = [
    'containers',
    'storage_bytes',
    'max_file_bytes',
    'versioning_max_versions',
    'shared_users_per_container',
    'reminders_ics',
    'export',
    'cost_registration',
    'cost_reports',
    'pdf_binder',
    'ownership_transfer',
    'loan_reminders',
    'webhooks',
    'ai_assistants',
    'mcp_rate_factor',
    'priority_support',
    'family_members',
];

/* Frågorna i FAQ:n; uppgraderingsfrågan står först och visas för alla. */
const FAQ_KEYS = ['switch', 'cancel', 'downgrade', 'refund', 'priority'];
const faqKeys = ['upgrade', ...FAQ_KEYS];

/* Grundarpriset ritas bara när det finns något att visa. */
const hasFounderPrice = computed(() => props.plans.some((plan) => plan.founder_price !== null));

/* Asterisken knyter förklaringen till etiketten på korten, så den står bara när något kort visar etiketten. */
const hasFounderLabel = computed(() => props.plans.some((plan) => plan.founder_price !== null && !offerFor(plan.code)));

/* Slutdatumet i användarens format (UTC, så att dagen aldrig glider); utan datum står den vanliga texten. */
const founderExplanation = computed(() => {
    if (!props.founder_until) {
        return t('pricing.founder_explanation');
    }

    const date = new Intl.DateTimeFormat(formatLocale.value, { dateStyle: 'long', timeZone: 'UTC' })
        .format(new Date(`${props.founder_until}T00:00:00Z`));

    return t('pricing.founder_explanation_until', { date });
});

/*
 * Prisraden står först, grundarprisraden därefter — och bara när den har ett
 * belopp att visa.
 */
const comparisonRows = computed(() => (
    hasFounderPrice.value
        ? ['price_per_year', 'founder_price', ...COMPARISON_ROWS]
        : ['price_per_year', ...COMPARISON_ROWS]
));

/* Ett belopp i användarens format; gratisplanen säger Free, inte 0. */
function priceLabel(price) {
    return price.amount === 0 ? t('pricing.free_price') : formatAmount(price.amount, price.currency, { wholeWithoutDecimals: true });
}

/* Planens belopp i besökarens valuta. */
function chosenPrice(amounts) {
    return { amount: amounts[currency.value], currency: currency.value };
}

/* En cell i jämförelsen. `null` är obegränsat och skrivs som ett ord. */
function cell(plan, row) {
    if (row === 'price_per_year') {
        return priceLabel(chosenPrice(plan.prices));
    }

    if (row === 'founder_price') {
        return plan.founder_price === null ? '—' : priceLabel(chosenPrice(plan.founder_prices));
    }

    const value = plan.limits[row];

    if (row === 'storage_bytes' || row === 'max_file_bytes') {
        return value === null ? t('pricing.unlimited') : formatByteSize(value);
    }

    if (row === 'containers' || row === 'shared_users_per_container') {
        return value === null ? t('pricing.unlimited') : String(value);
    }

    if (row === 'versioning_max_versions') {
        return t('pricing.per_item', { count: value });
    }

    if (row === 'mcp_rate_factor') {
        if (value === 0) {
            return t('pricing.not_included');
        }

        return value === 1 ? t('pricing.standard') : t('pricing.times_standard', { factor: value });
    }

    if (row === 'family_members') {
        return value === 0
            ? t('pricing.not_included')
            : t('pricing.family_people', { count: value + 1 });
    }

    return value ? t('pricing.included') : t('pricing.not_included');
}
</script>

<template>
    <Head :title="t('pricing.title')" />

    <PublicPage :title="t('pricing.heading')" :intro="t('pricing.intro')">
        <p v-if="notice" role="status" class="mb-4 text-body text-ink">{{ notice }}</p>

        <section
            class="grid grid-cols-1 gap-6 lg:grid-cols-3"
            :class="isGuest ? 'lg:gap-0 lg:overflow-hidden lg:rounded-[22px]' : ''"
        >
            <article
                v-for="plan in props.plans"
                :key="plan.code"
                class="flex flex-col rounded-card border p-6 text-ink"
                :class="[
                    isGuest ? 'lg:rounded-none lg:border-0 lg:p-[30px]' : '',
                    plan.code === 'pro' && isGuest ? 'landing-dark bg-landing-pine border-transparent' : 'bg-surface',
                    plan.code === 'pro' && !isGuest ? 'border-accent' : (plan.code === 'pro' && isGuest ? '' : 'border-border'),
                ]"
            >
                <div class="flex min-h-7 flex-wrap items-center justify-between gap-2">
                    <h2 class="font-serif text-[clamp(26px,2.4vw,34px)] font-medium leading-tight tracking-tight text-ink">{{ plan.name }}</h2>

                    <p
                        v-if="plan.code === 'pro'"
                        class="rounded-pill px-3 py-0.5 text-meta font-semibold"
                        :class="isGuest ? 'bg-landing-sun text-landing-deep' : 'bg-accent-soft text-accent'"
                    >
                        {{ t('pricing.most_popular') }}
                    </p>
                </div>

                <div class="mt-3.5 flex flex-col lg:min-h-44" :class="{ invisible: priceHidden(plan.code) }">
                    <DiscountPrice v-if="offerFor(plan.code)" :offer="offerFor(plan.code)" />
                    <template v-else>
                        <template v-if="plan.founder_price">
                            <p class="text-body font-medium text-ink-muted">* {{ t('pricing.rows.founder_price') }}</p>
                            <p class="font-serif text-[50px] font-medium leading-tight">{{ priceLabel(chosenPrice(plan.founder_prices)) }}</p>
                            <p class="text-body text-ink-muted">{{ t('pricing.per_year') }}</p>
                            <p class="mt-1 text-meta text-ink-muted">{{ t('pricing.founder_keep') }}</p>
                            <p class="text-meta text-ink-muted">{{ t('pricing.regular_price', { price: priceLabel(chosenPrice(plan.prices)) }) }}</p>
                        </template>
                        <p v-else>
                            <span class="font-serif text-[50px] font-medium leading-tight">{{ priceLabel(chosenPrice(plan.prices)) }}</span>
                            <span v-if="plan.price.amount > 0" class="ml-1 text-body text-ink-muted">{{ t('pricing.per_year') }}</span>
                        </p>
                    </template>
                </div>

                <div class="mt-6 flex flex-col lg:mt-auto">
                    <p
                        v-if="showUpgradeNote(plan)"
                        :id="`upgrade-note-${plan.code}`"
                        class="mb-3 text-meta text-ink-muted"
                    >
                        {{ t('pricing.upgrade_note', { plan: plan.name }) }}
                    </p>

                    <Link
                        :href="plan.register_url"
                        :aria-describedby="showUpgradeNote(plan) ? `upgrade-note-${plan.code}` : undefined"
                        class="inline-flex min-h-11 items-center justify-center rounded-control px-4 font-medium focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                        :class="plan.code === 'pro' ? 'bg-cta text-ink-on-cta' : 'border border-border text-ink'"
                    >
                        {{ t(`pricing.cta.${plan.code}`) }}
                    </Link>
                </div>
            </article>
        </section>

        <p class="mt-4 text-center text-sm">
            <Link :href="props.links.terms" class="text-accent hover:underline">{{ t('pricing.links.terms') }}</Link>
            ·
            <Link :href="props.links.refund" class="text-accent hover:underline">{{ t('pricing.links.refund') }}</Link>
            ·
            <Link :href="props.links.privacy" class="text-accent hover:underline">{{ t('pricing.links.privacy') }}</Link>
        </p>

        <p v-if="hasFounderPrice" class="mx-auto mt-4 max-w-2xl text-center text-sm text-ink-muted">
            {{ hasFounderLabel ? '* ' : '' }}{{ founderExplanation }}
        </p>

        <p class="mt-2 text-center text-sm text-ink-muted">{{ t('pricing.vat') }}</p>
        <p class="mx-auto mt-2 max-w-2xl text-center text-sm text-ink-muted">{{ t('pricing.currency_note') }}</p>

        <section class="mt-12">
            <h2 class="font-serif text-2xl font-medium text-ink">{{ t('pricing.compare_heading') }}</h2>

            <table class="mt-4 w-full table-fixed border-collapse text-left text-xs md:text-sm">
                <thead>
                    <tr class="border-b border-border">
                        <th scope="col" class="w-2/5 p-1.5 font-medium text-ink-muted md:p-2 lg:sticky lg:top-0 lg:bg-surface">
                            {{ t('pricing.feature_column') }}
                        </th>
                        <th
                            v-for="plan in props.plans"
                            :key="plan.code"
                            scope="col"
                            class="p-1.5 text-center font-medium text-ink md:p-2 lg:sticky lg:top-0"
                            :class="plan.code === 'pro' ? 'bg-accent-soft' : 'lg:bg-surface'"
                        >
                            {{ plan.name }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in comparisonRows"
                        :key="row"
                        class="border-b border-border last:border-0"
                    >
                        <th scope="row" class="p-1.5 font-normal text-ink-muted md:p-2">
                            {{ t(`pricing.rows.${row}`) }}
                        </th>
                        <td
                            v-for="plan in props.plans"
                            :key="plan.code"
                            class="break-words p-1.5 text-center text-ink md:p-2"
                            :class="plan.code === 'pro' ? 'bg-accent-soft' : ''"
                        >
                            {{ cell(plan, row) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>

        <section class="mt-12">
            <h2 class="font-serif text-2xl font-medium text-ink">{{ t('pricing.faq.heading') }}</h2>

            <dl class="mt-4 flex max-w-[68ch] flex-col gap-6">
                <div v-for="key in faqKeys" :key="key">
                    <dt class="font-medium text-ink">{{ t(`pricing.faq.${key}.question`) }}</dt>
                    <dd class="mt-1 text-ink-muted">{{ t(`pricing.faq.${key}.answer`) }}</dd>
                </div>
            </dl>
        </section>
    </PublicPage>
</template>
