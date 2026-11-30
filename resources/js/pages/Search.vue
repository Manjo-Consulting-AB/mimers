<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../layouts/AppLayout.vue';
import AppHero from '../components/AppHero.vue';
import SearchField from '../components/SearchField.vue';
import UiEmptyState from '../components/UiEmptyState.vue';
import { useTranslations } from '../composables/useTranslations.js';

defineOptions({ layout: AppLayout });

/*
 * Den globala sökningen, se issue 59b § Beslut 1, 3, 4, 6 och 8. Sidan
 * ligger under AppLayout och på toppnivå: frågan spänner över alla containers
 * användaren når, och det är därför den har en egen URL.
 *
 * **Sökrutan i toppraden ritas av AppLayout** (SearchField, `header`-varianten)
 * och syns på varje inloggad sida. Sedan issue 630 § Beslut 3 ritar sidan
 * DESSUTOM ett eget fält i `page`-varianten, direkt under förklaringen: två
 * av testarna 2026-10-02 saknade ett fält på `/search` där de två meningarna
 * står, och det enda fältet stod uppe i hörnet. Fältet står i båda lägena —
 * under förklaringen i utgångsläget, och under rubriken med sökordet ifyllt
 * efter en sökning.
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
 */
defineProps({
    /* Sökordet servern ställde frågan med, eller null när ingen fråga kördes. */
    q: { type: String, default: null },
    /* ItemResource per träff, med containerns { ulid, name, kind } bredvid. */
    results: { type: Array, required: true },
});

const { t } = useTranslations();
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
        <SearchField variant="page" />
    </div>

    <template v-if="q !== null">
        <UiEmptyState
            v-if="results.length === 0"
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
            <li v-for="result in results" :key="result.ulid" class="py-4">
                <Link
                    :href="`/containers/${result.container.ulid}/items/${result.ulid}`"
                    class="inline-flex min-h-11 items-center font-medium text-blue-700 hover:underline"
                >
                    {{ result.name }}
                </Link>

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
    </template>
</template>
