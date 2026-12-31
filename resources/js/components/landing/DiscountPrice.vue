<script setup>
import { useFormat } from '../../composables/useFormat.js';
import { useTranslations } from '../../composables/useTranslations.js';

/*
 * Prisblocket på ett plankort med rabatt, delat av startsidan och prissidan
 * ([[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-30 (2)). Beloppen
 * kommer från servern; inget räknas här.
 */
const props = defineProps({
    /* `{total, discount, then, currency}` i minsta enhet. */
    offer: { type: Object, required: true },
});

const { t } = useTranslations();
const { formatAmount } = useFormat();

function money(amount) {
    return formatAmount(amount, props.offer.currency, { wholeWithoutDecimals: true });
}
</script>

<template>
    <p class="-mt-1.5 mb-1.5 self-start rounded-pill bg-landing-sun px-3 py-0.5 text-meta font-semibold text-landing-deep">
        {{ t('pricing.discount_off', { amount: money(offer.discount) }) }}
    </p>
    <p class="font-serif text-[50px] font-medium leading-tight">{{ money(offer.total) }}</p>
    <p class="text-body text-ink-muted">{{ t('pricing.first_year') }}</p>
    <p class="mt-1 text-meta text-ink-muted">{{ t('pricing.then_per_year', { price: money(offer.then) }) }}</p>
</template>
