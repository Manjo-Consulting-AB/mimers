<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import DiscountPrice from './DiscountPrice.vue';
import { formatByteSize } from '../attachmentPresentation.js';
import { useFormat } from '../../composables/useFormat.js';
import { usePriceCurrency } from '../../composables/usePriceCurrency.js';
import { useTranslations } from '../../composables/useTranslations.js';

/*
 * Planöversikten på startsidan, se [[ADR-0119 Startsidan och prissidan]] § 2,
 * § 7 och § 8 samt docs/Design/Landningssida.md § 2 (sektion 09).
 *
 * **Ingen siffra och ingen gräns bor här.** Planerna kommer som prop från
 * `App\Support\Plan\PlanSummary`, samma klass som `/pricing` använder, och
 * priserna formateras med `formatAmount` ([[ADR-0114 Format för tal och
 * datum]]) och bytena med `formatByteSize`, samma funktion som prissidan.
 * Jämna belopp skrivs utan decimaler, också gratisplanens nolla, i den valuta
 * tidszonen pekar ut ([[ADR-0141 Priser i kronor och dollar]] § Tillägg
 * 2026-12-30 (2)).
 *
 * **Startsidan informerar, `/pricing` säljer** (§ 2). Korten har ingen
 * köpknapp; den enda vägen vidare är *See plans and pricing* till `/pricing`.
 *
 * **Planerna delar en vit yta** och Pro har en mörk, `.landing-dark`
 * ([[ADR-0132 Startsidans nya uttryck]] § 8). Pro bär etiketten *Recommended*
 * ([[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (2) punkt 12).
 *
 * **Grundarpriset står bredvid listpriset**, aldrig i stället för det, och
 * bara när `config('pricing.show_founder_price')` gett proppen ett belopp
 * (§ 8). Förklaringen är prissidans egen nyckel — samma beslut, samma mening.
 */
const props = defineProps({
    /*
     * `{code, name, price, founder_price, prices, founder_prices, limits}` i
     * visningsordning. `prices` och `founder_prices` är beloppet i minsta
     * enhet per valuta och `limits` bär gränserna; `null` är obegränsat.
     */
    plans: { type: Array, required: true },

    /* Slutdatumet för grundarpriset som `YYYY-MM-DD`, eller null när inget är satt. */
    founderUntil: { type: String, default: null },

    /* Tidszonerna per valuta utom euro. */
    currencyZones: { type: Object, required: true },

    /* Funktionerna ur `useDiscountOffer`, som startsidan äger. */
    offerFor: { type: Function, required: true },
    priceHidden: { type: Function, required: true },
});

const { t } = useTranslations();
const { formatAmount, formatLocale } = useFormat();
const { currency } = usePriceCurrency(props.currencyZones);
const page = usePage();
const pricing = computed(() => page.props.publicPaths?.pricing ?? '/pricing');

const hasFounderPrice = computed(() => props.plans.some((plan) => plan.founder_price !== null));

/* Asterisken knyter förklaringen till etiketten på korten, så den står bara när något kort visar etiketten. */
const hasFounderLabel = computed(() => props.plans.some((plan) => plan.founder_price !== null && !props.offerFor(plan.code)));

/* Slutdatumet i användarens format (UTC, så att dagen aldrig glider); utan datum står den vanliga texten. */
const founderExplanation = computed(() => {
    if (!props.founderUntil) {
        return t('pricing.founder_explanation');
    }

    const date = new Intl.DateTimeFormat(formatLocale.value, { dateStyle: 'long', timeZone: 'UTC' })
        .format(new Date(`${props.founderUntil}T00:00:00Z`));

    return t('pricing.founder_explanation_until', { date });
});

/* Gratisplanen visar noll; ordet Free står redan som planens namn. */
function priceLabel(price) {
    return formatAmount(price.amount, price.currency, { wholeWithoutDecimals: true });
}

/* Planens belopp i besökarens valuta. */
function chosenPrice(amounts) {
    return { amount: amounts[currency.value], currency: currency.value };
}

/* Utrymmet, och de övriga talen, med `null` som obegränsat. */
function limitLabel(value, format = String) {
    return value === null ? t('pricing.unlimited') : format(value);
}

function storageLabel(plan) {
    return limitLabel(plan.limits.storage_bytes, formatByteSize);
}

function containersLabel(plan) {
    return limitLabel(plan.limits.containers);
}

function versioningLabel(plan) {
    return t('pricing.per_item', { count: plan.limits.versioning_max_versions });
}

function familyLabel(plan) {
    const members = plan.limits.family_members;

    return members === 0
        ? t('pricing.not_included')
        : t('pricing.family_people', { count: members + 1 });
}
</script>

<template>
    <div>
        <h2 class="font-serif text-4xl leading-tight tracking-tight text-ink md:text-5xl font-medium text-balance">{{ t('landing.pricing.heading') }}</h2>
        <p class="mt-[18px] max-w-[62ch] text-lg text-ink-muted">{{ t('landing.pricing.body') }}</p>

        <div class="mt-11 grid grid-cols-1 overflow-hidden rounded-[22px] bg-surface lg:grid-cols-3">
            <article
                v-for="plan in props.plans"
                :key="plan.code"
                class="flex flex-col p-[30px] text-ink"
                :class="plan.code === 'pro' ? 'landing-dark bg-landing-pine' : ''"
            >
                <div class="flex min-h-7 flex-wrap items-center justify-between gap-2">
                    <h3 class="font-serif text-[clamp(26px,2.4vw,34px)] font-medium leading-tight tracking-tight text-ink">{{ plan.name }}</h3>

                    <p
                        v-if="plan.code === 'pro'"
                        class="rounded-pill bg-landing-sun px-3 py-0.5 text-meta font-semibold text-landing-deep"
                    >
                        {{ t('landing.pricing.recommended') }}
                    </p>
                </div>

                <!-- Prisblocket har en gemensam minsta höjd från lg:, så att listorna börjar på samma rad. -->
                <div class="mt-3.5 flex flex-col lg:min-h-44" :class="{ invisible: props.priceHidden(plan.code) }">
                    <DiscountPrice v-if="props.offerFor(plan.code)" :offer="props.offerFor(plan.code)" />
                    <template v-else>
                        <template v-if="plan.founder_price">
                            <p class="text-[15px] font-medium text-ink-muted">* {{ t('pricing.rows.founder_price') }}</p>
                            <p class="font-serif text-[50px] font-medium leading-tight">{{ priceLabel(chosenPrice(plan.founder_prices)) }}</p>
                            <p class="text-[15px] text-ink-muted">{{ t('pricing.per_year') }}</p>
                            <p class="mt-1 text-meta text-ink-muted">{{ t('pricing.founder_keep') }}</p>
                            <p class="text-meta text-ink-muted">{{ t('pricing.regular_price', { price: priceLabel(chosenPrice(plan.prices)) }) }}</p>
                        </template>
                        <template v-else>
                            <p class="font-serif text-[50px] font-medium leading-tight">{{ priceLabel(chosenPrice(plan.prices)) }}</p>
                            <p v-if="plan.price.amount > 0" class="text-[15px] text-ink-muted">{{ t('pricing.per_year') }}</p>
                        </template>
                    </template>
                </div>

                <dl class="mt-5 text-body">
                    <div class="flex justify-between gap-4 border-t border-[#8aa197]/35 py-2.5">
                        <dt class="text-ink-muted">{{ t('pricing.rows.storage_bytes') }}</dt>
                        <dd class="text-right text-ink">{{ storageLabel(plan) }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 border-t border-[#8aa197]/35 py-2.5">
                        <dt class="text-ink-muted">{{ t('pricing.rows.containers') }}</dt>
                        <dd class="text-right text-ink">{{ containersLabel(plan) }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 border-t border-[#8aa197]/35 py-2.5">
                        <dt class="text-ink-muted">{{ t('pricing.rows.versioning_max_versions') }}</dt>
                        <dd class="text-right text-ink">{{ versioningLabel(plan) }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 border-t border-[#8aa197]/35 py-2.5">
                        <dt class="text-ink-muted">{{ t('pricing.rows.ai_assistants') }}</dt>
                        <dd class="text-right text-ink">{{ plan.limits.ai_assistants ? t('pricing.included') : t('pricing.not_included') }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 border-t border-[#8aa197]/35 py-2.5">
                        <dt class="text-ink-muted">{{ t('pricing.rows.family_members') }}</dt>
                        <dd class="text-right text-ink">{{ familyLabel(plan) }}</dd>
                    </div>
                </dl>
            </article>
        </div>

        <p v-if="hasFounderPrice" class="mt-[18px] max-w-[62ch] text-[15px] text-ink-muted">{{ hasFounderLabel ? '* ' : '' }}{{ founderExplanation }}</p>
        <p class="mt-2 text-[15px] text-ink-muted">{{ t('pricing.vat') }}</p>
        <p class="mt-2 max-w-[62ch] text-[15px] text-ink-muted">{{ t('pricing.currency_note') }}</p>

        <p class="mt-6">
            <Link
                :href="pricing"
                class="inline-flex min-h-11 items-center font-medium text-success hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
            >
                {{ t('landing.pricing.see_plans') }}
            </Link>
        </p>
    </div>
</template>
