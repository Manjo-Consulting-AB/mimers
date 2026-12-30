<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import UiButton from '../UiButton.vue';
import { usePaddleCheckout } from '../../composables/usePaddleCheckout.js';
import {
    DEFAULT_CURRENCY,
    browserTimeZone,
    checkoutCurrency,
    currencyForTimeZone,
    currencyReloadUrl,
} from '../../composables/usePriceCurrency.js';
import { useTranslations } from '../../composables/useTranslations.js';

/*
 * Avsnittet *Upgrade* på plansidan, se [[ADR-0139 Betalningen genom Paddle]]
 * § Köpet. Servern avgör om det ritas, vilka priser som visas och vilken
 * transaktion kassan öppnas för; den här filen räknar och formulerar inget.
 *
 * **Valutan** frågas av Paddle när avsnittet monteras och går inte att välja
 * ([[ADR-0141 Priser i kronor och dollar]] § Tillägg 2026-12-30). Svarar inte
 * Paddle gäller tidszonen. Inget pris visas förrän valutan är bestämd. Köpet
 * påverkas inte: Paddle väljer beloppet efter köparens land. Ett nedsatt pris
 * visas bara i den valuta servern frågade om, så med en rabattkod laddas sidan
 * om med `?currency=` när den bestämda valutan är en annan.
 *
 * **Efter köpet** säger sidan `processing` och frågar servern varannan sekund
 * i högst en minut. Är planen aktiv visas `done`; annars `slow`. Vid `done`
 * hämtas hela sidan en gång, så att förbrukning, gränser och portal hör till
 * den nya planen.
 */
const props = defineProps({
    /*
     * `{plans, replaces, discount, discountUnknown, discountCurrency,
     * currency_zones, previewPriceId, clientToken, environment, locale}`.
     */
    upgrade: { type: Object, required: true },

    /* Det valda kontots ULID. */
    accountUlid: { type: String, required: true },

    /* Den nuvarande planen, `{code, ...}`; ändras när köpet är aktiverat. */
    currentPlanCode: { type: String, required: true },

    /*
     * Sant när servern slutat erbjuda köpet, det vill säga kontot har nu ett
     * gällande betalt abonnemang. Plankoden räcker inte: Pro från en kod som
     * köps som Pro har samma kod före och efter.
     */
    paid: { type: Boolean, default: false },

    /* En transaktion kassan ska öppnas för vid sidvisningen (`_ptxn`). */
    transaction: { type: String, default: null },

    /* `idle`, `processing`, `done` eller `slow`. */
    phase: { type: String, default: 'idle' },
});

const emit = defineEmits(['update:phase']);

const { t } = useTranslations();
const { createTransaction, open, previewPrice } = usePaddleCheckout(() => props.transaction);

const POLL_MS = 2000;
const MAX_POLLS = 30;

const pending = ref(null);
const error = ref(null);
const discountUnknown = ref(false);
const purchased = ref(null);
let timer = null;
let startCode = props.currentPlanCode;
let polls = 0;
let refreshed = false;

/* Null tills Paddle svarat eller reserven tagit över. */
const decided = ref(null);
const fetching = ref(false);
let unmounted = false;

const priceReady = computed(() => decided.value !== null && !fetching.value);

/*
 * Tills priset får visas ritas korten dolda i serverns valuta, så att höjden
 * står kvar.
 */
const currency = computed(() => (priceReady.value ? decided.value : props.upgrade.discountCurrency));

/* Korten i valutan; det nedsatta priset bara om det gäller den. */
const plans = computed(() => props.upgrade.plans.map((plan) => ({
    ...plan,
    price: plan.price[currency.value],
    founderPrice: plan.founderPrice?.[currency.value] ?? null,
    discounted: currency.value === props.upgrade.discountCurrency ? plan.discounted : null,
})));

/* Hela sidan, inte `only`: vid en partiell omladdning frågas inte Paddle. */
function fetchDiscount(selected) {
    const url = currencyReloadUrl(window.location.href, {
        discount: props.upgrade.discount,
        asked: props.upgrade.discountCurrency,
        selected,
    });

    if (url === null) {
        return;
    }

    router.get(url, {}, {
        preserveScroll: true,
        preserveState: true,
        replace: true,
        onStart: () => { fetching.value = true; },
        onFinish: () => { fetching.value = false; },
    });
}

/* Körs en gång per montering, så sidan laddas om högst en gång. */
async function decideCurrency() {
    const zones = props.upgrade.currency_zones;
    const selected = await checkoutCurrency(() => previewPrice(props.upgrade), {
        currencies: [DEFAULT_CURRENCY, ...Object.keys(zones)],
        fallback: currencyForTimeZone(browserTimeZone(), zones),
    });

    /* Har användaren lämnat sidan får den inte laddas om. */
    if (unmounted) {
        return;
    }

    fetchDiscount(selected);
    decided.value = selected;
}

const replaces = computed(() => {
    const row = props.upgrade.replaces;

    if (!row) {
        return null;
    }

    return t('plan.upgrade.replaces', {
        plan: t(`plan.names.${row.plan}`),
        date: row.untilLabel,
    });
});

function stopPolling() {
    if (timer !== null) {
        clearInterval(timer);
        timer = null;
    }
}

/* Aktiv när planen har bytts, och — vid ett eget köp — till den köpta. */
function isActive(code) {
    if (code === startCode) {
        return false;
    }

    return purchased.value === null || code === purchased.value || code === `${purchased.value}_founder`;
}

function startPolling() {
    emit('update:phase', 'processing');
    polls = 0;
    refreshed = false;
    stopPolling();

    timer = setInterval(() => {
        polls += 1;

        if (polls > MAX_POLLS) {
            stopPolling();
            emit('update:phase', 'slow');

            return;
        }

        router.reload({ only: ['plan', 'upgrade', 'status'] });
    }, POLL_MS);
}

/* Båda bevakarna kan slå till för samma köp; sidan hämtas bara en gång. */
function finish() {
    stopPolling();
    emit('update:phase', 'done');

    if (!refreshed) {
        refreshed = true;
        router.reload();
    }
}

watch(() => props.currentPlanCode, (code) => {
    if (props.phase !== 'idle' && isActive(code)) {
        finish();
    }
});

watch(() => props.paid, (paid) => {
    if (paid && props.phase !== 'idle') {
        finish();
    }
});

async function openCheckout(transactionId, plan) {
    purchased.value = plan;
    startCode = props.currentPlanCode;
    await open(props.upgrade, transactionId, startPolling);
}

async function buy(plan) {
    pending.value = plan;
    error.value = null;
    discountUnknown.value = false;

    try {
        const result = await createTransaction(props.accountUlid, plan, props.upgrade.discount);

        discountUnknown.value = result.discountUnknown === true;
        await openCheckout(result.transactionId, plan);
    } catch (e) {
        error.value = e.message === 'billing.customer_conflict' ? 'conflict' : 'unavailable';
    } finally {
        pending.value = null;
    }
}

/* Betalningslänken: kassan öppnas för transaktionen servern pekat ut. */
onMounted(() => {
    decideCurrency();

    if (props.transaction) {
        openCheckout(props.transaction, null).catch(() => {
            error.value = 'unavailable';
        });
    }
});

onBeforeUnmount(() => {
    unmounted = true;
    stopPolling();
});
</script>

<template>
    <section class="mt-8 rounded border border-slate-200 bg-white p-4 md:p-6">
        <h3 class="text-lg font-semibold">{{ t('plan.upgrade.heading') }}</h3>
        <p class="mt-2 text-sm text-slate-700">{{ t('plan.upgrade.intro') }}</p>
        <p v-if="replaces" class="mt-2 text-sm text-slate-700">{{ replaces }}</p>

        <p v-if="props.phase === 'processing'" role="status" class="mt-4 text-sm font-medium text-slate-900">
            {{ t('plan.upgrade.processing') }}
        </p>
        <p v-else-if="props.phase === 'done'" role="status" class="mt-4 text-sm font-medium text-slate-900">
            {{ t('plan.upgrade.done', { plan: t(`plan.names.${props.currentPlanCode}`) }) }}
        </p>
        <p v-else-if="props.phase === 'slow'" role="status" class="mt-4 text-sm text-slate-900">
            {{ t('plan.upgrade.slow') }}
        </p>

        <p v-if="error" role="alert" class="mt-4 text-sm text-red-700">{{ t(`plan.upgrade.${error}`) }}</p>
        <p v-if="discountUnknown || props.upgrade.discountUnknown" role="status" class="mt-4 text-sm text-slate-700">
            {{ t('plan.upgrade.discount_unknown') }}
        </p>

        <p v-if="props.phase === 'idle'" class="mt-4 text-center text-sm text-slate-600">{{ t('pricing.currency_note') }}</p>

        <div v-if="props.phase === 'idle'" :aria-busy="!priceReady" class="mt-4 flex flex-col gap-4 md:flex-row">
            <div
                v-for="plan in plans"
                :key="plan.code"
                class="flex flex-1 flex-col gap-3 rounded border border-slate-200 p-4"
            >
                <h4 class="text-base font-semibold">{{ t(`plan.names.${plan.code}`) }}</h4>

                <div :class="{ invisible: !priceReady }">
                    <p v-if="plan.discounted">
                        <span class="text-2xl font-semibold">{{ plan.discounted.price }}</span>
                        <span v-if="plan.discounted.size" class="ml-2 text-sm font-medium text-slate-900">{{ plan.discounted.size }}</span>
                        <span class="mt-1 block text-sm text-slate-600">{{ plan.discounted.note }}</span>
                    </p>
                    <p v-else-if="plan.founderPrice">
                        <span class="text-2xl font-semibold">{{ plan.founderPrice }}</span>
                        <span class="ml-1 text-sm text-slate-600">{{ t('plan.period.year') }}</span>
                        <span class="mt-1 block text-sm text-slate-600 line-through">{{ plan.price }}</span>
                    </p>
                    <p v-else>
                        <span class="text-2xl font-semibold">{{ plan.price }}</span>
                        <span class="ml-1 text-sm text-slate-600">{{ t('plan.period.year') }}</span>
                    </p>
                </div>

                <ul class="flex flex-col gap-1 text-sm text-slate-800">
                    <li v-for="row in plan.highlights" :key="row.key">
                        <span class="text-slate-600">{{ t(`plan.limits.${row.key}`) }}:</span>
                        {{ row.value }}
                    </li>
                </ul>

                <UiButton
                    class="mt-auto self-start"
                    :pending="pending === plan.code"
                    @click="buy(plan.code)"
                >
                    {{ t('plan.upgrade.buy', { plan: t(`plan.names.${plan.code}`) }) }}
                </UiButton>
            </div>
        </div>
    </section>
</template>
