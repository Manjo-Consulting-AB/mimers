<script setup>
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import TaxonomyPicker from './TaxonomyPicker.vue';
import UiCheckbox from './UiCheckbox.vue';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Filterkolumnen på den globala sökningen, se M135 · issue 655 ·
 * [[ADR-0121 Sökningens omfång och filter]] § 1–4.
 *
 * **Samma form som DocumentScopeFilterColumn.** Kryssrutorna skickar listor
 * (`container[]=…`), ett val görs direkt utan *Apply*-knapp, och servern är
 * den som filtrerar — komponenten sållar ingenting själv. Omfånget är tre
 * radioknappar överst: *All*, *Mine* och *Shared with me*, och de skickar
 * `scope`. Inget val är bara en färg: radioknappen bär sin prick och sin text
 * även för den som inte ser nyansen.
 *
 * **Adressen stavas ut.** Komponenten känner inte sin egen rutt — samma skäl
 * som i DocumentScopeFilterColumn — och bygger därför `/search?…` själv.
 * `q` följer med i varje anrop, så ett filterval aldrig tyst rensar sökordet.
 * `scope=all` och en tom urvalslista lämnas utanför strängen, så adressen går
 * att läsa och dela.
 *
 * **Kategori och taggar står under containrarna** (issue 656 · ADR-0121 § 5).
 * Alternativen är namnen ur `taxonomy` — `{tags, categories}` — och ett val
 * skickar `category` eller `tags[]` direkt, med `q`, omfånget och urvalet
 * kvar. Grupperna ritas bara när listan har namn: ett filter utan alternativ
 * är brus. Taggarna väljs i `TaxonomyPicker` som den är, med namnet som värde;
 * kategorin i en vanlig väljare eftersom den är ett enda namn.
 *
 * **Ett val lägger till en historikpost.** Kolumnens val skickar utan
 * `replace`, till skillnad från sidans fält (ADR-0062 § 7): ett filter man
 * valt ska gå att backa ur.
 *
 * **Antalet står efter namnet bara när containern har träffar.** Servern
 * skickar `count` som `null` i utgångsläget och som `0` för en container utan
 * träffar; båda ritas utan tal (§ 3).
 *
 * **Fältet *Filter containers* sållar i webbläsaren** när användaren har fler
 * än åtta containrar (§ 3). Det ställer ingen fråga till servern och tömmer
 * ingen kryssruta: en vald container står kvar i listan även när namnet inte
 * matchar det skrivna ordet.
 *
 * **Ingen sträng i JavaScript** ([[ADR-0013 Språk och i18n]]): varje text
 * kommer ur `t()` under `search.filter.*`.
 *
 * `idPrefix` håller isär den synliga kolumnen och den hopfällda panelen under
 * `lg:` — båda ritas i DOM:en, och två `<input>` med samma `id` är en
 * dubblerad identifierare (samma skäl som `SearchField`s två id:n).
 */
const props = defineProps({
    /*
     * Filtret som adressen bär: `{scope, containers, tags, category}`.
     * `scope` och `containers` är serverns eko, kategori- och taggnamnen
     * kommer ur adressen (§ 5) — den här issuen ändrar inte applikationen.
     */
    filter: { type: Object, required: true },
    /* Containrarna i omfånget: `{ulid, name, kind, count}`, sorterade på namn. */
    containers: { type: Array, required: true },
    /*
     * Namnen som går att filtrera på i omfånget och urvalet (§ 5):
     * `{tags: string[], categories: string[]}`, sorterade och utan
     * dubbletter. Bara containrar användaren når bidrar.
     */
    taxonomy: { type: Object, default: () => ({ tags: [], categories: [] }) },
    /* Sökordet servern ställde frågan med, eller null i utgångsläget. */
    q: { type: String, default: null },
    /* Fältets id-prefix — två kolumner ritas samtidigt, se docblocken ovan. */
    idPrefix: { type: String, default: 'search-filter' },
});

const { t } = useTranslations();

/* Omfången, i ADR-0121 § 1:s ordning. */
const scopes = ['all', 'owned', 'shared'];

/* Tröskeln för *Filter containers*, ADR-0121 § 3. */
const FILTER_THRESHOLD = 8;

const scope = ref('all');
const container = ref([]);
const containerQuery = ref('');
/* Valda taggar som NAMN, i den ordning de valdes (§ 5). */
const selectedTags = ref([]);
/* Kategorins namn, eller null när inget är valt (§ 5). */
const category = ref(null);

/* Vänteläget för hela kolumnen: varje val gör samma sorts anrop — en GET —
   så en enda flagga räcker. Stängs medan svaret är på väg. */
const pending = ref(false);

/*
 * Fälten speglas ur `filter`-proppen med `watch`, inte bara vid montering: en
 * bakåtknapp eller en omladdning ska visa det filter servern tillämpade och
 * inte det användaren kryssade sist.
 */
watch(
    () => props.filter,
    (filter) => {
        scope.value = filter.scope;
        container.value = [...filter.containers];
        selectedTags.value = [...(filter.tags ?? [])];
        category.value = filter.category ?? null;
    },
    { immediate: true, deep: true },
);

/*
 * Containrarna fältet visar. Utan ett skrivet ord är det hela listan. En vald
 * container står kvar även när den inte matchar, så att ett kryss aldrig
 * försvinner ur handen på den som just satte det.
 */
const visibleContainers = computed(() => {
    const needle = containerQuery.value.trim().toLowerCase();

    if (needle === '') {
        return props.containers;
    }

    return props.containers.filter(
        (option) => container.value.includes(option.ulid)
            || option.name.toLowerCase().includes(needle),
    );
});

const showContainerFilter = computed(() => props.containers.length > FILTER_THRESHOLD);

/*
 * Taggarna som alternativ i `TaxonomyPicker`. Väljaren vill ha `{ulid, name}`
 * och ett värde som pekar ut raden; här är namnet värdet, men ULID:n är ett
 * syntetiskt id så att ett namn med mellanslag inte hamnar i ett element-id.
 * Valet översätts tillbaka till namn innan det skickas (§ 5).
 */
const tagOptions = computed(() => props.taxonomy.tags.map((name, index) => ({
    ulid: `tag-${index}`,
    name,
})));

const tagModel = computed({
    get: () => tagOptions.value
        .filter((option) => selectedTags.value.includes(option.name))
        .map((option) => option.ulid),
    set: (ulids) => {
        const byUlid = new Map(tagOptions.value.map((option) => [option.ulid, option.name]));

        selectedTags.value = ulids
            .map((ulid) => byUlid.get(ulid))
            .filter((name) => name !== undefined);

        apply();
    },
});

/*
 * Kategorin är ett enda namn; tomt värde är *alla kategorier*. Ett namn som
 * inte längre finns bland alternativen — containern föll ur urvalet — visas
 * som tomt, samma regel som servern: ett okänt namn faller bort utan fel.
 */
const categoryModel = computed({
    get: () => (props.taxonomy.categories.includes(category.value) ? category.value : ''),
    set: (name) => {
        category.value = name === '' ? null : name;
        apply();
    },
});

/*
 * Skickar filtret som querysträng. `q` följer med utan att nämnas, och ett
 * nytt filter börjar på första sidan — markören finns inte i strängen.
 * `preserveScroll` för att listan inte ska hoppa till toppen, och
 * `preserveState` för att rutorna ska stå kvar.
 *
 * `scope` skrivs alltid ut, också som `all` (issue 2198): servern sparar valet
 * när adressen bär `scope` eller `container[]` ([[ADR-0121 Sökningens omfång
 * och filter]] § 7), och utan det hade ett avkryssat sista containerkryss
 * lämnat en adress utan filter — då hade det SPARADE urvalet lästs tillbaka
 * och containern dykt upp igen. `scope=all` utan urval sparar `NULL`.
 */
function apply() {
    const params = new URLSearchParams();

    if (props.q !== null && props.q !== '') {
        params.set('q', props.q);
    }

    params.set('scope', scope.value);

    for (const value of container.value) {
        params.append('container[]', value);
    }

    for (const name of selectedTags.value) {
        params.append('tags[]', name);
    }

    if (category.value !== null && category.value !== '') {
        params.set('category', category.value);
    }

    const query = params.toString();

    router.get(query === '' ? '/search' : `/search?${query}`, {}, {
        preserveState: true,
        preserveScroll: true,
        onStart: () => { pending.value = true; },
        onFinish: () => { pending.value = false; },
    });
}

/* Omfånget: den lokala raden sätts FÖRST och anropet efter, så att
   radioknappen svarar direkt i handen. */
function setScope(value) {
    if (value === scope.value) {
        return;
    }

    scope.value = value;
    apply();
}

/*
 * Urvalet bär sina grupper som en array. Samma ordning som i
 * DocumentScopeFilterColumn: rutan svarar direkt, `watch` rättar den mot
 * serverns svar när det kommer.
 */
const containerModel = computed({
    get: () => container.value,
    set: (values) => {
        container.value = values;
        apply();
    },
});
</script>

<template>
    <div class="flex flex-col">
        <h2 class="text-body font-semibold text-ink">{{ t('search.filter.heading') }}</h2>

        <!-- Omfånget (Beslut 1): tre val, med både prick och text. -->
        <fieldset class="mt-2">
            <legend class="text-meta font-semibold text-ink">{{ t('search.filter.scope') }}</legend>

            <ul class="mt-1 flex flex-col">
                <li v-for="value in scopes" :key="value">
                    <label
                        :for="`${idPrefix}-scope-${value}`"
                        class="flex min-h-11 items-center gap-2 text-body text-ink"
                    >
                        <input
                            :id="`${idPrefix}-scope-${value}`"
                            type="radio"
                            :name="`${idPrefix}-scope`"
                            :value="value"
                            :checked="scope === value"
                            :disabled="pending"
                            class="size-4 shrink-0 accent-accent outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2 disabled:opacity-50"
                            @change="setScope(value)"
                        >

                        {{ t(`search.filter.scope_${value}`) }}
                    </label>
                </li>
            </ul>
        </fieldset>

        <!--
            Containrarna (Beslut 2): varje container i omfånget, med antalet
            träffar efter namnet när hon har några. Fältet överst ritas bara
            när listan är längre än åtta rader.
        -->
        <details v-if="containers.length > 0" open class="mt-2">
            <summary class="flex min-h-11 cursor-pointer items-center text-meta font-semibold text-ink">
                {{ t('search.filter.containers') }}
            </summary>

            <div v-if="showContainerFilter" class="mt-1">
                <label :for="`${idPrefix}-containers-filter`" class="text-meta text-ink-subtle">
                    {{ t('search.filter.filter_containers') }}
                </label>

                <input
                    :id="`${idPrefix}-containers-filter`"
                    v-model="containerQuery"
                    type="search"
                    :placeholder="t('search.filter.filter_containers_placeholder')"
                    class="mt-1 min-h-11 w-full rounded-control border border-border bg-surface px-3 text-ink"
                >
            </div>

            <ul class="mt-1 flex flex-col">
                <li v-for="option in visibleContainers" :key="option.ulid">
                    <UiCheckbox
                        :id="`${idPrefix}-container-${option.ulid}`"
                        v-model="containerModel"
                        :value="option.ulid"
                        :disabled="pending"
                    >
                        {{ option.name }}

                        <span
                            v-if="option.count !== null && option.count > 0"
                            class="ml-auto text-meta text-ink-subtle"
                        >{{ option.count }}</span>
                    </UiCheckbox>
                </li>
            </ul>
        </details>

        <!--
            Kategorin (§ 5): ett enda namn. Tomt värde är *alla kategorier*.
            Gruppen ritas bara när omfånget och urvalet har en kategori.
        -->
        <label
            v-if="taxonomy.categories.length > 0"
            :for="`${idPrefix}-category`"
            class="mt-2 flex flex-col gap-1 text-meta font-semibold text-ink"
        >
            {{ t('search.filter.category') }}

            <select
                :id="`${idPrefix}-category`"
                v-model="categoryModel"
                :disabled="pending"
                class="min-h-11 w-full rounded-control border border-border bg-surface px-3 text-ink"
            >
                <option value="">{{ t('search.filter.category_all') }}</option>
                <option v-for="name in taxonomy.categories" :key="name" :value="name">
                    {{ name }}
                </option>
            </select>
        </label>

        <!--
            Taggarna (§ 5): väljaren är `TaxonomyPicker` orörd, med namnen som
            alternativ. Ett val skickar direkt och lägger till en post.
        -->
        <div v-if="taxonomy.tags.length > 0" class="mt-2">
            <label :for="`${idPrefix}-tags`" class="text-meta font-semibold text-ink">
                {{ t('search.filter.tags') }}
            </label>

            <TaxonomyPicker
                :id="`${idPrefix}-tags`"
                v-model="tagModel"
                :options="tagOptions"
                mode="multiple"
                :disabled="pending"
                class="mt-1"
            />
        </div>
    </div>
</template>
