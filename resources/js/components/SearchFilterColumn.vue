<script setup>
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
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
    /* Filtret så som servern tillämpade det: `{scope, containers}`. */
    filter: { type: Object, required: true },
    /* Containrarna i omfånget: `{ulid, name, kind, count}`, sorterade på namn. */
    containers: { type: Array, required: true },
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
 * Skickar filtret som querysträng. `q` följer med utan att nämnas, och ett
 * nytt filter börjar på första sidan — markören finns inte i strängen.
 * `preserveScroll` för att listan inte ska hoppa till toppen, och
 * `preserveState` för att rutorna ska stå kvar.
 */
function apply() {
    const params = new URLSearchParams();

    if (props.q !== null && props.q !== '') {
        params.set('q', props.q);
    }

    if (scope.value !== 'all') {
        params.set('scope', scope.value);
    }

    for (const value of container.value) {
        params.append('container[]', value);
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
    </div>
</template>
