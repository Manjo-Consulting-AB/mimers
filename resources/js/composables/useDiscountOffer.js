import { computed, onBeforeUnmount, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { useFormat } from './useFormat.js';
import { useTranslations } from './useTranslations.js';

/*
 * Rabatten på de öppna sidorna och registreringen, se [[ADR-0086 Pro, Pro+ och
 * grundarpris]] § Tillägg 2026-12-30 (2). `discount` är den fördröjda proppen
 * ur `ReadPublicDiscount`: `{state, plans}`. Den saknas tills den hämtats.
 *
 * Misslyckas hämtningen, i webbläsaren eller på servern, är läget `unknown`:
 * Inertias `finish` kommer för den fördröjda hämtningen hur den än slutar, och
 * saknas proppen då kom inget svar.
 */
export function useDiscountOffer(props, currency) {
    const { t } = useTranslations();
    const { formatAmount } = useFormat();
    const failed = ref(false);

    if (props.discount_saved) {
        const stop = router.on('finish', (event) => {
            const { visit } = event.detail;

            if (visit.deferredProps && visit.only.includes('discount')) {
                failed.value = true;
            }
        });

        onBeforeUnmount(stop);
    }

    const state = computed(() => {
        if (!props.discount_saved) {
            return 'none';
        }

        if (props.discount) {
            return props.discount.state;
        }

        return failed.value ? 'unknown' : 'pending';
    });

    /* Planens rabatterade belopp i besökarens valuta, eller null. */
    function offerFor(code) {
        const amounts = state.value === 'active' ? props.discount.plans[code]?.prices[currency.value] : null;

        return amounts ? { ...amounts, currency: currency.value } : null;
    }

    /* Medan svaret väntas döljs priset på de betalda korten, med platsen kvar. */
    function priceHidden(code) {
        return state.value === 'pending' && code !== 'free';
    }

    function money(amount) {
        return formatAmount(amount, currency.value, { wholeWithoutDecimals: true });
    }

    /* Raden: ingen alls när koden inte gäller. Gäller rabatten flera planer nämns Pro. */
    const notice = computed(() => {
        if (state.value === 'none' || state.value === 'invalid') {
            return null;
        }

        if (state.value === 'active') {
            const code = ['pro', 'pro_plus'].find((plan) => offerFor(plan) !== null);

            if (code) {
                const offer = offerFor(code);

                return t('common.discount_active', {
                    price: money(offer.total),
                    plan: props.discount.plans[code].name,
                    then: money(offer.then),
                });
            }
        }

        return t('common.discount_saved');
    });

    return { offerFor, priceHidden, notice };
}
