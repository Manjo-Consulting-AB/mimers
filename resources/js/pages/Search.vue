<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '../layouts/AppLayout.vue';
import AppHero from '../components/AppHero.vue';
import SearchField from '../components/SearchField.vue';
import SearchFilterColumn from '../components/SearchFilterColumn.vue';
import UiEmptyState from '../components/UiEmptyState.vue';
import { useTranslations } from '../composables/useTranslations.js';
import { excerpt } from '../support/searchExcerpt.js';

defineOptions({ layout: AppLayout });

/*
 * Den globala sökningen, se issue 59b § Beslut 1, 3, 4, 6 och 8 samt
 * [[ADR-0121 Sökningens omfång och filter]] § 1–4. Sidan ligger under
 * AppLayout och på toppnivå: frågan spänner över alla containers användaren
 * når, och det är därför den har en egen URL.
 *
 * **Sökrutan i toppraden ritas av AppLayout** (SearchField, `header`-varianten)
 * och syns på varje inloggad sida. Sedan issue 630 § Beslut 3 ritar sidan
 * DESSUTOM ett eget fält i `page`-varianten, direkt under förklaringen: två
 * av testarna 2026-10-02 saknade ett fält på `/search` där de två meningarna
 * står, och det enda fältet stod uppe i hörnet. Fältet står i båda lägena —
 * under förklaringen i utgångsläget, och under rubriken med sökordet ifyllt
 * efter en sökning.
 *
 * **Sidans fält söker medan man skriver** (issue 656 · [[ADR-0121 Sökningens
 * omfång och filter]] § 6), och filtren följer med varje sådan sökning. Skalets
 * fält söker fortfarande bara vid Enter: det byter sida, och ett sidbyte per
 * bokstav vore fel. Det är `SearchField` som äger skillnaden mellan varianterna;
 * sidan skickar `activeFilter` — omfång, urval, kategori och taggar — till
 * både fältet och kolumnen, så att ett nytt sökord aldrig tyst tappar ett
 * filter.
 *
 * **Tre lägen, och bara ett av dem körde en fråga** (Beslut 4):
 *
 *   - `q` är null             → utgångsläget: vad man kan söka på, och vad
 *                               sökningen matchar
 *   - `q` finns, inga träffar → tomläget: rubriken med sökordet, en
 *                               vägledning och en länk som rensar sökningen
 *   - `q` finns, träffar      → listan
 *
 * Utgångsläget är inte ett fel: `/search` utan `q` betyder att någon klickat
 * på sökfältet, och servern har då inte ställt någon fråga alls.
 *
 * **Kolumnen står kvar i alla tre lägena** (ADR-0121 § 3). Filterkolumnen
 * (SearchFilterColumn) ritas utanför grenarna: också tomläget behöver den,
 * så att man kan vidga urvalet, och utgångsläget visar containrarna utan tal.
 * Över `lg:` står den till vänster om listan; under `lg:` ligger den i en
 * hopfällbar panel ovanför, stängd som förval, med en rad som säger vad som
 * är valt. De två lägena ritar samma komponent med olika `idPrefix`, eftersom
 * två `<input>` med samma `id` är en dubblerad identifierare.
 *
 * **Rubriken över listan säger totalen** (`total`, § 3). Tomläget är
 * oförändrat: rubriken nämner sökordet och ingenting annat.
 *
 * **Varje träff bär sin container** (Beslut 3). `container` ligger BREDVID
 * ItemResource — resursen bär ingen container med flit, för `/api` har inte bett om
 * den, och ett fält som bara webben behöver hör inte inuti den
 * ([[ADR-0021 Frontendteknik]] § Konsekvenser). Itemets namn länkar till
 * detaljvyn; containerns namn till containerns förstasida.
 *
 * **Sorteringen är serverns** (`orderBy('name')` i
 * App\Actions\Item\SearchAccessibleItems) — vyn sorterar aldrig om, och den
 * filtrerar ingenting: urvalet och omfånget är actionens.
 *
 * **Den tomma träfflistan vet ingenting om omfånget** (Beslut 6). Rubriken
 * nämner sökordet och ingenting annat: inget tal om hur många rader som
 * fanns, ingen antydan om att något dolts, ingen uppräkning av vilka containers
 * som genomsöktes. Vägledningen under den är statisk och vet inte heller något
 * om omfånget. En användare utan åtkomst till någonting alls får ordagrant
 * samma yta som en vars sökord inte matchar.
 *
 * **Tomläget är en rubrik, en vägledning och en väg tillbaka** (issue 563).
 * Rubriken ritas av `UiEmptyState` med `headingLevel` 2, direkt under
 * `AppHero`s `<h1>`, eftersom tomläget här ersätter sidans huvudinnehåll.
 * Vägledningen säger vad man kan göra i stället, och länken *Clear search* är
 * en vanlig `<a href="/search">` — ingen `Link` och ingen JavaScript — som
 * rensar sökningen och lämnar sidan i utgångsläget.
 *
 * **Ingen "menade du"-rad** (Beslut 7). Svensk stemming finns inte i MVP
 * ([[ADR-0012 Sök]]), och ingen kompensation byggs här: en klientomskrivning
 * av sökordet är en andra sökmotor och blir kvar långt efter att den riktiga
 * bytts ut. Utgångsläget säger i stället vad frågan faktiskt gör — att den
 * matchar en del av ett ord (issue 78 § Beslut 5). Den gamla meningen lovade
 * hela ord, vilket är FULLTEXT-grenens regel och inte den här körda frågans.
 *
 * **Vägen hit står i layouten** (issue 78 § Beslut 2): `nav.search` länkar
 * hit från navigeringen. Sidan själv ritar ingen andra väg in.
 *
 * **Show more hämtar nästa sida med markören och lägger den UNDER de träffar
 * som redan står** (ADR-0121 § 4), samma mönster som papperskorgen: en lokal
 * `rows`-lista byggs på i `onSuccess`, och den första sidan ersätter listan.
 * Marköranropet bär sökordet och det filter servern tillämpade, aldrig en
 * halvskriven fråga, och `only` hämtar bara de proppar som byggs på.
 */
const props = defineProps({
    /* Sökordet servern ställde frågan med, eller null när ingen fråga kördes. */
    q: { type: String, default: null },
    /* ItemResource per träff, med containerns { ulid, name, kind } bredvid. */
    results: { type: Array, required: true },
    /* Filtret servern tillämpade: `{scope, containers}` (ADR-0121 § 1–2). */
    filter: { type: Object, required: true },
    /* Containrarna i omfånget, `{ulid, name, kind, count}` (§ 3). */
    containers: { type: Array, required: true },
    /*
     * Namnen som går att filtrera på i omfånget och urvalet (issue 656 ·
     * ADR-0121 § 5): `{tags, categories}`, sorterade och utan dubbletter.
     * Filterkolumnen ritar grupperna ur dem.
     */
    taxonomy: { type: Object, required: true },
    /* Antalet träffar över alla sidor, eller null när ingen fråga kördes. */
    total: { type: Number, default: null },
    /* Antalet vilande containrar användaren når; de är inte med i sökningen (ADR-0138 § 5). */
    dormantCount: { type: Number, default: 0 },
    /* Markören till nästa sida, eller null på den sista (§ 4). */
    nextCursor: { type: String, default: null },
});

const { t } = useTranslations();
const page = usePage();

/*
 * Filtret som ADRESSEN bär (issue 656 · ADR-0121 § 5–6). Servern ekar
 * `scope` och `container[]` i `filter`, men kategori- och taggnamnen står
 * bara i adressen: applikationen ändras inte av den här issuen, och vyn kan
 * därför inte läsa dem ur propparna. `page.url` är den enda källan som följer
 * med varje Inertia-besök — också en bakåtknapp — så sidans fält och
 * filterkolumnen får samma bild av vad som är valt.
 */
const activeFilter = computed(() => {
    const queryString = page.url.includes('?')
        ? page.url.slice(page.url.indexOf('?') + 1)
        : '';
    const params = new URLSearchParams(queryString);

    return {
        scope: props.filter.scope,
        containers: props.filter.containers,
        tags: params.getAll('tags[]'),
        category: params.get('category'),
    };
});

/*
 * Träfflistan är lokal därför att Show more bygger på den. Första sidan och
 * varje filterbyte ersätter listan ur `results`; bara marköranropet lägger
 * till. `watch` lyssnar på frågan och filtret och inte på `results`, så att
 * ett marköranrop — som bär samma filter — inte nollställer det man byggt.
 */
const rows = ref([...props.results]);
const cursor = ref(props.nextCursor);
const loadingMore = ref(false);

watch(
    /*
     * En sträng och inte en array: `page.url` ändras också av marköranropet,
     * och en array-jämförelse hade setts som ny varje gång — då hade Show more
     * nollställt listan den just byggde på. Samma värden ger samma sträng.
     */
    () => JSON.stringify([
        props.q,
        activeFilter.value.scope,
        activeFilter.value.containers,
        activeFilter.value.tags,
        activeFilter.value.category,
    ]),
    () => {
        rows.value = [...props.results];
        cursor.value = props.nextCursor;
    },
);

/*
 * Utdraget per rad ([[ADR-0127 Anteckningens verktyg]] § 7), räknat en gång
 * här och inte i mallen. Segmenten ritas som text och `<mark>`, aldrig som HTML.
 */
const excerpts = computed(() => new Map(
    rows.value.map((row) => [row.ulid, excerpt(row, props.q ?? '')]),
));

/* Raden i den hopfällda panelen under `lg:`: vad som är valt, med ord. */
const filterSummary = computed(() => {
    if (props.filter.containers.length > 0) {
        return t('search.filter.summary_selected', { count: props.filter.containers.length });
    }

    return t(`search.filter.summary_${props.filter.scope}`);
});

/*
 * Chipsen ovanför listan — [[ADR-0121 Sökningens omfång och filter]] § 7.
 * Ett aktivt omfång (annat än All) och varje vald container står som en chip,
 * så att ingen sökning smalnar av utan att det syns. Namnet kommer ur
 * `containers`, som är samma lista servern snittade frågan med: en ULID som
 * föll bort när valet lästes finns inte i `filter.containers` och får därför
 * ingen chip.
 */
const selectedContainers = computed(() => {
    const byUlid = new Map(props.containers.map((container) => [container.ulid, container.name]));

    return props.filter.containers.map((ulid) => ({
        ulid,
        name: byUlid.get(ulid) ?? ulid,
    }));
});

const filtersActive = computed(
    () => props.filter.scope !== 'all' || props.filter.containers.length > 0,
);

/*
 * *Clear filters* bär `scope=all` i adressen, och då skriver servern `NULL`
 * över det sparade valet (§ 7). `q` följer med, så rensningen tömmer filtret
 * och inte sökordet.
 */
const clearFiltersHref = computed(() => {
    if (props.q === null || props.q === '') {
        return '/search?scope=all';
    }

    return `/search?scope=all&q=${encodeURIComponent(props.q)}`;
});

/*
 * Sidans fält får fokus när sidan öppnas med ett urval men utan sökord
 * (ADR-0121 § 8). Fältet ritas av SearchField och äger sitt id
 * (`search-page-q`); sidan fokuserar det genom id:t i stället för att ändra
 * komponenten, som ligger utanför den här issuen.
 */
onMounted(() => {
    if (props.q === null && props.filter.containers.length > 0) {
        document.getElementById('search-page-q')?.focus();
    }
});

/*
 * Nästa sida, under de träffar som redan står. Filtret är det servern
 * tillämpade — en halvskriven fråga ska inte ändra vilken sida som hämtas.
 * `only` hämtar bara de två proppar som byggs på.
 */
function loadMore() {
    if (cursor.value === null || loadingMore.value) {
        return;
    }

    const params = new URLSearchParams();

    if (props.q !== null) {
        params.set('q', props.q);
    }

    if (activeFilter.value.scope !== 'all') {
        params.set('scope', activeFilter.value.scope);
    }

    for (const ulid of activeFilter.value.containers) {
        params.append('container[]', ulid);
    }

    /* Kategori och taggar följer med nästa sida (§ 5): annars hade sidan
       två visat träffar som inte matchar filtret man ser. */
    for (const name of activeFilter.value.tags) {
        params.append('tags[]', name);
    }

    if (activeFilter.value.category !== null && activeFilter.value.category !== '') {
        params.set('category', activeFilter.value.category);
    }

    params.set('cursor', cursor.value);

    router.get(`/search?${params.toString()}`, {}, {
        preserveState: true,
        preserveScroll: true,
        only: ['results', 'nextCursor'],
        onStart: () => { loadingMore.value = true; },
        onSuccess: (response) => {
            rows.value = [...rows.value, ...response.props.results];
            cursor.value = response.props.nextCursor;
        },
        onFinish: () => { loadingMore.value = false; },
    });
}
</script>

<template>
    <Head :title="t('search.title')" />

    <AppHero
        :heading="t('search.heading')"
        :subtitle="t('hero.subtitle.search')"
    />

    <template v-if="q === null">
        <p class="mt-4 text-slate-700">{{ t('search.intro') }}</p>
        <p class="mt-2 text-sm text-slate-600">{{ t('search.match_rule') }}</p>
    </template>

    <!-- Fältet står mellan grenarna med flit (issue 630 § Beslut 3): i
         utgångsläget under förklaringen, efter en sökning under rubriken
         med sökordet ifyllt — samma element, ett ställe. -->
    <div class="mt-6">
        <SearchField variant="page" :filter="activeFilter" />
    </div>

    <!--
        Layouten (ADR-0121 § 3): kolumnen till vänster och listan till höger
        över `lg:`; under `lg:` är kolumnen en hopfällbar panel ovanför
        listan, stängd som förval. Panelen bär en rad som säger vad som är
        valt, så att valet går att läsa utan att fälla upp den.
    -->
    <div class="mt-6 lg:grid lg:grid-cols-[16rem_1fr] lg:items-start lg:gap-6">
        <aside class="hidden rounded-card border border-border bg-surface p-4 lg:block">
            <SearchFilterColumn
                id-prefix="search-filter-desktop"
                :filter="activeFilter"
                :containers="containers"
                :taxonomy="taxonomy"
                :q="q"
            />
        </aside>

        <details class="mt-6 rounded-card border border-border bg-surface p-4 lg:hidden">
            <summary class="flex min-h-11 cursor-pointer items-center justify-between gap-2 text-body font-semibold text-ink">
                <span>{{ t('search.filter.heading') }}</span>
                <span class="text-meta font-normal text-ink-muted">{{ filterSummary }}</span>
            </summary>

            <SearchFilterColumn
                id-prefix="search-filter-mobile"
                class="mt-2"
                :filter="activeFilter"
                :containers="containers"
                :taxonomy="taxonomy"
                :q="q"
            />
        </details>

        <div class="mt-6 lg:mt-0">
            <!--
                Chipsen (ADR-0121 § 7): det aktiva omfånget och de valda
                containrarna står ovanför listan, så att filtret aldrig döljer
                träffar i tysthet. *Clear filters* bär `scope=all` i adressen —
                servern skriver då `NULL` — och `q` följer med.
            -->
            <div v-if="filtersActive" class="mb-4 flex flex-wrap items-center gap-x-3 gap-y-1">
                <ul class="flex flex-wrap gap-2">
                    <li
                        v-if="filter.scope !== 'all'"
                        class="rounded-full border border-border bg-surface px-3 py-1 text-meta text-ink"
                    >
                        {{ t(`search.filter.scope_${filter.scope}`) }}
                    </li>

                    <li
                        v-for="container in selectedContainers"
                        :key="container.ulid"
                        class="rounded-full border border-border bg-surface px-3 py-1 text-meta text-ink"
                    >
                        {{ container.name }}
                    </li>
                </ul>

                <a
                    :href="clearFiltersHref"
                    class="inline-flex min-h-11 items-center text-sm text-blue-700 hover:underline"
                >
                    {{ t('search.filter.clear_filters') }}
                </a>
            </div>

            <template v-if="q !== null">
                <!-- Rubriken säger totalen (§ 3). Tomläget nedanför bär sitt
                     eget ord och inget tal. -->
                <h2 v-if="rows.length > 0" class="text-body font-semibold text-ink">
                    {{ t('search.results', { total }) }}
                </h2>

                <UiEmptyState
                    v-if="rows.length === 0"
                    mode="filtered"
                    :heading-level="2"
                    class="mt-8"
                >
                    <template #title>{{ t('search.empty', { q }) }}</template>

                    {{ t('search.empty_hint') }}

                    <!-- En vanlig länk och ingen `Link`: att rensa sökningen är en
                         ny sidvisning utan `q`, och en ankarlänk fungerar utan
                         JavaScript och bär samma klasser som träfflistans länkar
                         (issue 563). -->
                    <template #action>
                        <a href="/search" class="inline-flex min-h-11 items-center text-blue-700 hover:underline">
                            {{ t('search.clear') }}
                        </a>
                    </template>
                </UiEmptyState>

                <ul v-else class="mt-8 flex flex-col divide-y divide-slate-200">
                    <li v-for="result in rows" :key="result.ulid" class="py-4">
                        <Link
                            :href="`/containers/${result.container.ulid}/items/${result.ulid}`"
                            class="inline-flex min-h-11 items-center font-medium text-blue-700 hover:underline"
                        >
                            {{ result.name }}
                        </Link>

                        <p v-if="excerpts.get(result.ulid)" class="text-sm text-slate-600">
                            <template v-for="(segment, index) in excerpts.get(result.ulid).segments" :key="index">
                                <mark v-if="segment.match">{{ segment.text }}</mark>
                                <template v-else>{{ segment.text }}</template>
                            </template>
                        </p>

                        <p class="mt-1 flex flex-wrap items-center gap-x-2 text-sm text-slate-600">
                            <span>{{ t('search.in_container') }}</span>

                            <!-- Containernamnet går till ITEMLISTAN (issue 89 ·
                                 [[ADR-0039 Containerns översikt]] § Konsekvenser):
                                 träffen är ett item, och den som följer containern
                                 ur en träff söker det sammanhang itemet låg i. -->
                            <Link
                                :href="`/containers/${result.container.ulid}/items`"
                                class="inline-flex min-h-11 items-center text-blue-700 hover:underline"
                            >
                                {{ result.container.name }}
                            </Link>

                            <!-- Arten skrivs ut ORDAGRANT (issue 84 · [[ADR-0036
                                 Containerns art]]): fältet är fritt, och `t()`
                                 returnerar nyckeln själv när uppslaget misslyckas,
                                 så ingen nyckel får byggas ur värdet. Spärren
                                 frågar om fältet är SATT och aldrig vilket värde
                                 det bär — en sökträff i en container utan art
                                 visar ingen art, inte en tom fläck. -->
                            <span v-if="result.container.kind">{{ result.container.kind }}</span>
                        </p>
                    </li>
                </ul>

                <!-- Nästa sida (§ 4): knappen syns bara när markören finns,
                     alltså inte på den sista sidan. -->
                <p v-if="cursor !== null" class="mt-6">
                    <button
                        type="button"
                        :disabled="loadingMore"
                        class="inline-flex min-h-11 items-center rounded-control border border-border bg-surface px-4 text-sm text-ink disabled:opacity-60"
                        @click="loadMore"
                    >
                        {{ loadingMore ? t('common.pending.default') : t('search.show_more') }}
                    </button>
                </p>

                <!-- Vilande containrar söks inte (ADR-0138 § 5). Raden står
                     under träffarna, också när inget hittades. -->
                <p v-if="dormantCount > 0" class="mt-6 text-meta text-ink-muted">
                    {{ dormantCount === 1
                        ? t('container.dormant.search_note_one')
                        : t('container.dormant.search_note', { count: dormantCount }) }}
                </p>
            </template>
        </div>
    </div>
</template>
