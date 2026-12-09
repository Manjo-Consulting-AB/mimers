<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import FormField from './FormField.vue';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Sökfältet, se issue 59b § Beslut 5. Det ritas i AppLayout och syns därför på
 * varje inloggad sida — en sökning som bara finns på söksidan är en sökning
 * ingen hittar. Sedan issue 630 ritas det också på söksidan själv, i `page`-
 * varianten, precis under förklaringen.
 *
 * **Två varianter, `header` (förval) och `page`** (issue 630 § Beslut 2).
 * Skillnaden är id, etikett och bredd — och, sedan issue 656, hur sökningen
 * skickas:
 *
 *   - `header`  → `id="search-q"`, etiketten `label-hidden`, `max-w-xs`. Ett
 *                 vanligt GET-formulär som söker vid Enter och byter sida.
 *   - `page`    → `id="search-page-q"`, etiketten SYNLIG, `max-w-xl`. Fältet
 *                 söker medan man skriver, se nedan.
 *
 * Två `id` behövs därför att båda fälten finns samtidigt på `/search`: det i
 * toppraden och det på sidan. Förvalet `header` gör att
 * `<SearchField v-if="user" />` i AppLayout står kvar ordagrant.
 *
 * **`header` är ett vanligt GET-formulär mot /search.** Ingen Inertia-länk,
 * ingen `router.get`, ingen `useForm`: webbläsaren skickar querysträngen
 * själv, och Enter i fältet är hela interaktionen. Servern svarar med samma
 * sida i ett sökt läge, och URL:en går att spara och dela (Beslut 1). Ett
 * sidbyte per bokstav vore fel för ett fält som byter sida.
 *
 * **`page` söker 300 ms efter den senaste tangenttryckningen** (issue 656 ·
 * [[ADR-0121 Sökningens omfång och filter]] § 6 · [[ADR-0062 Kartans luft,
 * listans ruta och den löpande sökningen]] § 7). Enter skickar direkt och tar
 * bort den väntande fördröjningen, flera tangenttryck inom fönstret ger ett
 * anrop, och en ny sökning avbryter den förra. Sökningar från fältet skickas
 * med `replace`, så att bakåtknappen inte går tillbaka en bokstav i taget.
 * Ett sökord som efter trimning är det servern redan tillämpat skickas inte.
 *
 * **Filtren följer med** (`page`): `scope`, `container[]`, `tags[]` och
 * `category` ur `filter`-proppen står kvar när sökordet ändras, och ett tomt
 * fält går till utgångsläget med filtren kvar. Fälten speglas med `watch` och
 * hoppar över synkningen medan en fördröjning väntar eller en sökning är på
 * väg, så att serverns svar aldrig skriver över det användaren skriver.
 *
 * **Fältet står still medan svaret är på väg.** Det är aldrig `disabled`, och
 * `preserveState` behåller fokus och markör. Bara knappen säger att den väntar.
 *
 * **Värdet är en egen `ref` med `v-model`, aldrig `:value`** (issue 2004).
 * `pending = true` i submit ritar om komponenten innan webbläsaren läser
 * formuläret, och Vue skriver alltid tillbaka en bunden `value` vid en
 * omritning. Med `:value="page.props.q"` blev det skrivna ordet `''` igen,
 * och varje sökning skickades som `q=` — utan träffar och utan återkoppling.
 *
 * **Felet vid fältet kommer från servern.** Är `q` längre än 255 tecken svarar
 * SearchController med ett vanligt valideringsfel, och Inertia lägger det i
 * `errors` (Beslut 4). FormField ritar det, precis som i varje annat
 * webbformulär — ingen egen regel i JavaScript, ingen klientvalidering.
 *
 * **Knappen säger att den väntar** (issue 68a § Beslut 4). Formuläret är
 * fortfarande en vanlig GET i `header` — transporten är orörd — men `pending`
 * sätts i submit-händelsen, så knappen är inaktiverad och bär en väntetext från
 * det att webbläsaren tar över tills den nya sidan ritas. I `page` sätts samma
 * flagga av `router.get`s `onStart`/`onFinish`.
 *
 * 44 px träffyta på både fältet och knappen (issue 68a § Beslut 3): fältet
 * sitter i toppnavigeringen och träffas med tummen.
 */
const { t } = useTranslations();
const page = usePage();

/*
 * Varianterna (issue 630 § Beslut 2). `header` är förvalet, så skalets
 * `<SearchField v-if="user" />` behöver inte skicka någonting.
 */
const props = defineProps({
    variant: { type: String, default: 'header' },
    /*
     * Filtret sökningen från sidans fält bär med sig (issue 656 ·
     * ADR-0121 § 6): `{scope, containers, tags, category}`. Bara `page`
     * använder den; skalets fält lämnar den osatt och söker vid Enter.
     */
    filter: { type: Object, default: null },
});

const isPage = computed(() => props.variant === 'page');

/* Två id därför att båda fälten finns samtidigt på /search. */
const fieldId = computed(() => (isPage.value ? 'search-page-q' : 'search-q'));

const query = ref(page.props.q ?? '');

/* Fördröjningen mellan sista tangenttryckningen och sökningen (ADR-0062 § 7). */
const SEARCH_DELAY_MS = 300;

let searchTimer = null;
let cancelToken = null;
let visitSeq = 0;

const searchInFlight = ref(false);

/*
 * Skalet står kvar mellan två Inertia-besök, så fältet i toppraden lever
 * vidare när sidan byts. Byter sidan `q` följer rutan med — utom medan
 * användaren skriver eller en sökning från fältet är på väg, då serverns svar
 * inte får skriva över fältet.
 */
watch(() => page.props.q, (q) => {
    if (isPage.value && (searchTimer !== null || searchInFlight.value)) {
        return;
    }

    query.value = q ?? '';
});
const error = computed(() => page.props.errors?.q ?? null);
const pending = ref(false);

function clearSearchTimer() {
    if (searchTimer !== null) {
        clearTimeout(searchTimer);
        searchTimer = null;
    }
}

/*
 * Filtren ur proppen som en querysträng. Bara värden som betyder något skrivs
 * ut: `scope=all` och tomma listor lämnas utanför, så adressen går att läsa
 * och dela.
 */
function filterParams() {
    const params = new URLSearchParams();
    const filter = props.filter;

    if (filter === null) {
        return params;
    }

    if (filter.scope !== undefined && filter.scope !== null && filter.scope !== 'all') {
        params.set('scope', filter.scope);
    }

    for (const ulid of filter.containers ?? []) {
        params.append('container[]', ulid);
    }

    for (const name of filter.tags ?? []) {
        params.append('tags[]', name);
    }

    if (filter.category !== undefined && filter.category !== null && filter.category !== '') {
        params.set('category', filter.category);
    }

    return params;
}

function address(params) {
    const queryString = params.toString();

    return queryString === '' ? '/search' : `/search?${queryString}`;
}

/*
 * Sökningen från sidans fält. Ett ord som efter trimning är det servern redan
 * tillämpat skickas inte — tomt räknas som `null` — så att en fördröjning som
 * hinner gå ut efter en oförändrad text inte gör ett onödigt anrop.
 *
 * Den förra visiten avbryts uttryckligen innan en ny startar, och `visitSeq`
 * gör att en avbruten visits `onFinish` inte nollställer flaggorna för den som
 * tog över. Adressen bär filtren men aldrig en markör: ett nytt sökord börjar
 * på första sidan.
 */
function search() {
    const next = query.value.trim();
    const current = String(page.props.q ?? '').trim();

    if (next === current) {
        /*
         * Ordet är det servern redan tillämpat, men en sökning från fältet kan
         * vara på väg med ett ANNAT ord: användaren skrev något och raderade
         * det igen innan svaret kom. Den visiten avbryts, annars landar den och
         * filtrerar listan på ett ord fältet inte längre visar. En avbruten
         * visit lämnar ingen `onFinish` som nollställer flaggorna, så det görs
         * här; `visitSeq` höjs så att en sen återkallelse från den avbrutna
         * visiten inte rör den som eventuellt startar sedan.
         */
        if (searchInFlight.value) {
            visitSeq++;

            if (cancelToken !== null) {
                cancelToken.cancel();
                cancelToken = null;
            }

            pending.value = false;
            searchInFlight.value = false;
        }

        return;
    }

    clearSearchTimer();

    if (cancelToken !== null) {
        cancelToken.cancel();
        cancelToken = null;
    }

    const seq = ++visitSeq;
    const params = filterParams();

    if (next !== '') {
        params.set('q', next);
    }

    searchInFlight.value = true;

    router.get(address(params), {}, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onCancelToken: (token) => {
            if (seq === visitSeq) {
                cancelToken = token;
            }
        },
        onStart: () => {
            if (seq === visitSeq) {
                pending.value = true;
            }
        },
        onFinish: () => {
            if (seq !== visitSeq) {
                return;
            }

            pending.value = false;
            searchInFlight.value = false;
            cancelToken = null;
        },
    });
}

/* Medan man skriver: skjut upp sökningen. Bara sidans fält gör det. */
function onSearchInput() {
    if (! isPage.value) {
        return;
    }

    clearSearchTimer();

    searchTimer = setTimeout(() => {
        searchTimer = null;
        search();
    }, SEARCH_DELAY_MS);
}

/* Enter: skicka nu och ta bort den väntande fördröjningen. */
function submitSearch() {
    clearSearchTimer();
    search();
}

/*
 * `header` lämnar formuläret till webbläsaren och sätter bara vänteläget;
 * `page` tar över submit och skickar själv, eftersom adressen då också bär
 * filtren.
 */
function onSubmit(event) {
    if (isPage.value) {
        event.preventDefault();
        submitSearch();

        return;
    }

    pending.value = true;
}

onBeforeUnmount(() => {
    clearSearchTimer();

    if (cancelToken !== null) {
        cancelToken.cancel();
        cancelToken = null;
    }
});
</script>

<template>
    <form
        method="get"
        action="/search"
        class="w-full"
        :class="isPage ? 'max-w-xl' : 'max-w-xs'"
        @submit="onSubmit"
    >
        <FormField
            v-slot="{ describedBy }"
            :label="t('search.field.label')"
            :id="fieldId"
            :error="error"
            :label-hidden="!isPage"
        >
            <div class="flex gap-2">
                <input
                    :id="fieldId"
                    name="q"
                    type="search"
                    v-model="query"
                    :placeholder="t('search.field.placeholder')"
                    :aria-describedby="describedBy"
                    class="min-h-11 w-full rounded border border-slate-300 px-2 text-sm"
                    @input="onSearchInput"
                >

                <button
                    type="submit"
                    :disabled="pending"
                    class="inline-flex min-h-11 items-center rounded bg-blue-700 px-3 text-sm font-medium text-white disabled:opacity-50"
                >
                    {{ pending ? t('common.pending.default') : t('search.field.submit') }}
                </button>
            </div>
        </FormField>
    </form>
</template>
