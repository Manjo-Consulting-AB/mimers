<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import ItemForm from './ItemForm.vue';
import ItemIcon from './ItemIcon.vue';
import ItemTagList from './ItemTagList.vue';
import UiIcon from './UiIcon.vue';
import { useRelativeDate } from '../composables/useRelativeDate.js';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Itemfliken i läget *Träd* som tabell (issue 294 · [[ADR-0058 Trädet som
 * tabell]] § 1, 2, 3, 5 och 8).
 *
 * **Trädet är en tabell.** Kolumnerna är *Name*, *Category*, *Tags*,
 * *Documents*, *Tasks* och *Last updated*, och rubrikerna kommer ur
 * `lang/en/ui.php` som varje annan användarvänd text. Det här är en EGEN
 * komponent och inte en fjärde form av `ItemStructureTree`: en tabellrad och
 * ett led i en panel är olika element, och panelen (issue 103) och
 * föräldraväljaren (issue 153) ritar trädet som förut.
 *
 * **Containern är rotraden** (§ 2). Den har containerns namn och ingenting i
 * de andra kolumnerna, och trädets rötter står under den. Raden fälls aldrig
 * ihop ([[ADR-0060 Itemets ikon]] § 10): i stället för en fällknapp bär den
 * containerns ikon, och trädets rötter syns alltid. Ikonen står i samma
 * 44 px-kolumn som rötternas fällknappar, så att toppnivåns items står i
 * linje under den.
 *
 * **Rotradens ikon är containerns egen** (issue 316 · [[ADR-0064 Containerns
 * ikon]] § 5). `containerIcon` och `containerIconColor` kommer ur sidproppen
 * `container` och ritas med `ItemIcon` i `tile` — samma kolumn och storlek som
 * förut. Utan ett val ritar `fallback="container"` lådan, som i dag.
 *
 * **Itemraden bär listans ruta** (issue 327 · [[ADR-0067 Itemfliken utan
 * listläge]] § 3, [[ADR-0062 Kartans luft, listans ruta och den löpande
 * sökningen]] § 6). Rutan står mellan fällknappen — eller platshållaren för
 * ett löv — och namnet och ritar det första som finns, i listans ordning:
 *
 *   1. en VALD omslagsbild med miniatyr (`cover.hasThumb && cover.chosen`),
 *   2. itemets IKON,
 *   3. den AUTOMATISKA omslagsbilden med miniatyr (`cover.hasThumb`),
 *   4. den grå rutan med den neutrala `item`-ikonen.
 *
 * Ett val slår en gissning: den automatiska bilden är systemets gissning,
 * ikonen och den valda bilden är användarens val. Bilden är 32 px — lika stor
 * som ikonens ruta, så att raderna inte blir högre — och ritas som en `<img>`
 * mot `/files/{ulid}?variant=thumb` med `alt=""` ([[ADR-0019 Filleverans]]).
 * `hasThumb` säger att derivatet finns, och en bild utan derivat räknas som
 * ingen bild: en `<img>` mot en variant som inte finns är en trasig bild
 * (issue 61b § Beslut 1). Ikonen ritas med `ItemIcon` i `tile` och storleken
 * 20, och den kommer ur radens celler tillsammans med de övriga kolumnerna,
 * så vyn slår inte upp något själv. Rutan ligger i namncellen och göms aldrig
 * under `md:`; rotraden ritar containerns ikon som förut.
 *
 * **Noderna är förekomster och inte items**, samma regel som i
 * `ItemStructureTree.vue`: ett item med två föräldrar står på båda ställena.
 * Radens nyckel är därför hela ledet och inte ULID:n, så samma item två
 * gånger i trädet är två rader — med samma siffror, för siffrorna hör till
 * itemet (§ 3).
 *
 * **Hela raden är klickbar** (issue 343 · [[ADR-0068 Itemets sida och
 * skapandet]] § 16). Namnets `Link` bär en `::after` som täcker raden
 * (förankrad i namncellen, se nedan), så ett klick var som helst landar på
 * samma adress som namnet och tangentbordet och skärmläsaren har samma väg
 * som förut. Ingen `@click` på raden: ett klickbart element utan tabbstopp
 * är det GenomgangTest förbjuder. Fällknappen ligger över ytan med `z-10`
 * och behåller sitt klick.
 * `tr relative` räcker inte i WebKit (alla webbläsare på iOS, även Safari på
 * iPad och dator): en tabellrad blir inte innehållande block för en absolut
 * ättling, så `::after` lade sig mot en förfader utanför tabellen och täckte
 * sidan, sökfältet med. Tabellceller blir det däremot i alla motorer. Namncellen
 * (`td`) är därför `relative` på alla bredder och förankrar ytan i alla motorer.
 * Under `md:` är den den enda synliga cellen, så hela raden är klickbar. Från
 * `md:` är bara namncellen klickbar, i alla motorer: det är en medveten
 * regression mot förut i Chromium och Firefox på dator. Ett `relative` på `tr`
 * eller ett `max-md:relative` på cellen skulle lämna WebKit utan förankring från
 * `md:` (iPad i liggande läge, Safari på Mac), så sidan hade täckts igen.
 * `tr` bär därför ingen position alls; ett `relative` där vore verkningslöst.
 *
 * **Länken bär vägen i querysträngen**, precis som `ItemStructureTree` gör:
 * ett klick på ett led landar på samma förekomst och inte på en godtycklig.
 * Adressen byggs här och aldrig på serversidan.
 *
 * **Kolumnerna räknas inte här.** `treeRows` är item-ULID → `{category, tags,
 * documents, tasks, updated_at}` ur App\Actions\Item\ResolveItemTreeRows
 * (issue 292), och vyn slår bara upp. `Last updated` ritas enligt datumregeln
 * med `eventDate()` (issue 104), aldrig som en egen formatering (§ 1).
 * Taggraderna återbrukar `ItemTagList`: högst två ritas, och resten blir
 * `+N` (§ 1).
 *
 * **Filtret gäller trädet** (§ 5). `filtered` säger att servern har filtrerat,
 * och då är träffarna halvfeta medan vägen från roten ned till dem inte är
 * det — vikten skiljer dem, inte bara en färg. Grenarna som leder till en
 * träff är öppna från början, så träffarna syns utan klick; utan filter är
 * utgångsläget stängt, som i trädläget har varit sedan issue 154.
 *
 * **Tillståndet bor i den här instansen.** `open` nycklas på ledet, så samma
 * item på två ställen fälls upp var för sig — samma val som
 * `ItemStructureTree` gjorde.
 *
 * **`expandAll` är *Expand all* i filterraden** (issue 295 · [[ADR-0058
 * Trädet som tabell]] § 6). Flaggan ägs av vyn och kommer hit som en propp,
 * eftersom knappen står i filterraden och inte i tabellen. När den slås på
 * är varje gren öppen som standard; ett eget tryck på en fällknapp vinner
 * fortfarande över flaggan. Varje växling av flaggan glömmer de egna
 * trycken, så att en andra tryckning landar i utgångsläget — och, med
 * filter, grenarna till träffarna — och inte i en blandning av gamla tryck.
 * Rötterna rörs inte: de syns alltid, och rotraden har ingen fällknapp att
 * växla.
 *
 * **Ett plus på varje rad med `can_create`** (issue 1164 · [[ADR-0074
 * Registrering i vyn]] § 7). Knappen står sist i namncellen och skapar ett
 * BARN till raden: ett tryck fäller ut noden och ritar en extra rad direkt
 * under den, med `ItemForm inline` och nodens `parent`. Knappen ligger över
 * radens länkyta (`z-10`) som fällknappen, så ett tryck öppnar inte itemet.
 * Från `md:` syns den vid hover eller fokus på raden, under `md:` alltid,
 * eftersom en pekskärm inte har någon hover.
 *
 * **Vyn äger vilket formulär som är öppet** (`openForm`: `null`, `'root'`
 * eller nodens ULID), eftersom raden ovanför trädet räknas med och bara ett
 * formulär får vara öppet åt gången. Tabellen ber om ett byte med
 * `request-form` och rapporterar osparade ändringar med `dirty`; frågan om
 * att kasta dem ställer vyn. Escape och *Cancel* ber om att få stänga, och
 * fokus går tillbaka till plusknappen när formuläret stängts. Escape läses
 * med `@keydown` och en nyckelkontroll, som i `InlineCreate`.
 *
 * **Smal skärm** (§ 8): under `md:` ritas bara namnet, med kategorin som
 * undertext. Kolumnerna kommer fram från `md:`; tabellen skrollar aldrig i
 * sidled, den fäller i stället undan.
 */
const props = defineProps({
    /* Trädets rötter ur `structure`-proppen: `{ulid, name, match, children}`. */
    nodes: { type: Array, required: true },
    /*
     * Item-ULID → `{category, tags, documents, tasks, updated_at, icon,
     * icon_color, cover}`, ur App\Actions\Item\ResolveItemTreeRows. Samma
     * form som sidans `treeRows`-propp; vyn räknar ingenting själv. `cover`
     * är `{ulid, hasThumb, chosen}` eller null (issue 326 ·
     * [[ADR-0067 Itemfliken utan listläge]] § 4).
     */
    treeRows: { type: Object, default: () => ({}) },
    containerUlid: { type: String, required: true },
    containerName: { type: String, required: true },
    /*
     * Containerns ikonval ur sidproppen `container` (ContainerResource,
     * issue 314 · [[ADR-0064 Containerns ikon]] § 5). `null` ritar
     * `fallback="container"`, alltså lådan som förut.
     */
    containerIcon: { type: String, default: null },
    containerIconColor: { type: String, default: null },
    /*
     * Sant när servern har filtrerat trädet (issue 293): träffarna ritas
     * halvfeta och grenarna till dem är öppna från början. Utan filter är
     * varje nod en träff, och då hade flaggan gjort hela trädet halvfett.
     */
    filtered: { type: Boolean, default: false },
    /*
     * Sant när *Expand all* är påslaget (issue 295 · [[ADR-0058 Trädet som
     * tabell]] § 6). Knappen bor i filterraden och tillståndet i vyn; här
     * öppnar flaggan varje gren som standard.
     */
    expandAll: { type: Boolean, default: false },
    /*
     * ULID:en på itemet som just registrerades i vyn (issue 1163 ·
     * [[ADR-0074 Registrering i vyn]] § 2): raden får `bg-accent-soft` och
     * dess förfäder fälls ut. Vyn nollställer proppen efter 2000 ms; de
     * utfällda grenarna står kvar.
     */
    highlight: { type: String, default: null },
    /*
     * Formuläret som är öppet, ur vyn (issue 1164): `null`, `'root'` (raden
     * ovanför trädet) eller en nods ULID. Tabellen ritar bara det sista.
     */
    openForm: { type: String, default: null },
    /* Formulärets underlag ur vyn (issue 1164), samma som raden ovanför trädet. */
    categories: { type: Array, default: () => [] },
    tags: { type: Array, default: () => [] },
    /*
     * Containerns egna fält (issue 419 · [[ADR-0089 Egna fält på items]]
     * § Riktning 1): formulärraden är SAMMA ItemForm som registreringsraden,
     * och den ritar samma fält på båda ställena.
     */
    fields: { type: Array, default: () => [] },
    preselected: { type: String, default: null },
    accounts: { type: Array, default: () => [] },
    account: { type: String, default: '' },
    canManageTaxonomy: { type: Boolean, default: false },
    canCreateRoot: { type: Boolean, default: false },
    /* Ytan sparningen landar på igen (`page.url`). */
    returnTo: { type: String, default: null },
});

const emit = defineEmits(['request-form', 'dirty']);

const { t } = useTranslations();
const { eventDate } = useRelativeDate();

/* Den här instansens fällda grenar, nycklade på ledet. */
const open = ref({});

/*
 * Ledets nyckel: ULID:na från roten ned till noden, med punkt emellan — samma
 * sträng som `?path=` bär och som `:key` använder.
 */
function trailKey(trail) {
    return trail.join('.');
}

/*
 * Är grenen öppen? Ett uttryckligt tryck vinner; annars är utgångsläget
 * stängt, utom i ett filtrerat träd där grenen leder till en träff och alltså
 * ska synas utan klick (§ 5), eller när *Expand all* är påslaget (§ 6).
 */
function isOpen(key) {
    return open.value[key] ?? (props.expandAll || props.filtered);
}

/*
 * En växling av *Expand all* nollställer de egna trycken: påslagen öppnar
 * flaggan allt, och avslagen lämnar den utgångsläget kvar — med filter
 * grenarna till träffarna (§ 6). Utan nollställningen hade en andra tryckning
 * återvänt till en blandning av tryck gjorda däremellan. Rotraden rörs inte:
 * rötterna syns alltid ([[ADR-0060 Itemets ikon]] § 10).
 */
watch(() => props.expandAll, () => {
    open.value = {};
});

/* Ledena ned till varje förekomst av `ulid`, förfäderna först och noden sist. */
function trailsTo(nodes, ulid, trail, found) {
    for (const node of nodes) {
        const nodeTrail = [...trail, node.ulid];

        if (node.ulid === ulid) {
            found.push(nodeTrail);
        }

        trailsTo(node.children, ulid, nodeTrail, found);
    }

    return found;
}

watch(() => props.highlight, (ulid) => {
    if (ulid === null) {
        return;
    }

    for (const trail of trailsTo(props.nodes, ulid, [], [])) {
        for (let length = 1; length < trail.length; length += 1) {
            open.value[trailKey(trail.slice(0, length))] = true;
        }
    }
}, { immediate: true });

function toggle(key) {
    open.value[key] = ! isOpen(key);
}

/*
 * Plusknapparna (issue 1164), nycklade på ledet, och ledet formuläret öppnades
 * på: samma item på två ställen ger två plusknappar men ETT formulär, under
 * raden man tryckte på.
 */
const plusButtons = {};
const formTrail = ref(null);

function openChildForm(row) {
    open.value[row.key] = true;
    formTrail.value = row.key;
    emit('request-form', row.node.ulid);
}

function closeForm() {
    emit('request-form', null);
}

function isFormRow(row) {
    return props.openForm === row.node.ulid && formTrail.value === row.key;
}

function onFormKeydown(event) {
    if (event.key !== 'Escape') {
        return;
    }

    event.stopPropagation();
    closeForm();
}

/*
 * Fokus: ett nytt formulär får fokus i sitt första fält, och ett som stängs
 * lämnar fokus på plusknappen det öppnades från. Byter vyn direkt från ett
 * formulär till ett annat går fokus till det nya. Två `nextTick` så att
 * `InlineCreate`s egen fokusflytt till sin knapp (när raden ovanför trädet
 * stängs av bytet) har skett före.
 */
watch(() => props.openForm, async (now, before) => {
    const closed = formTrail.value;

    await nextTick();
    await nextTick();

    if (now !== null && now !== 'root') {
        document.getElementById(`tree-form-${closed}`)?.querySelector('input, select, textarea')?.focus();

        return;
    }

    if (before !== null && before !== 'root' && now === null) {
        plusButtons[closed]?.focus();
    }
});

/*
 * Trädet utplattat till de rader som syns, i ritad ordning. Rekursionen
 * hoppar över en stängd gren: barnen finns men ritas inte förrän grenen är
 * öppen, och en rad som inte syns ska inte heller finnas i listan.
 */
function walk(nodes, trail, depth, rows) {
    for (const node of nodes) {
        const nodeTrail = [...trail, node.ulid];
        const key = trailKey(nodeTrail);

        rows.push({ node, key, depth });

        if (node.children.length > 0 && isOpen(key)) {
            walk(node.children, nodeTrail, depth + 1, rows);
        }
    }

    return rows;
}

/* Rötterna syns alltid: rotraden har ingen gren att fälla (§ 10). */
const visibleRows = computed(() => walk(props.nodes, [], 0, []));

function nodeHref(row) {
    return `/containers/${props.containerUlid}/items/${row.node.ulid}?path=${row.key}`;
}

/* Kolumnerna för itemet, eller en tom rad om servern inte kände igen det. */
function cells(node) {
    return props.treeRows[node.ulid] ?? {};
}

/* Högst två taggar ritas; resten blir `+N` (§ 1). */
function shownTags(node) {
    return (cells(node).tags ?? []).slice(0, 2);
}

function extraTags(node) {
    return Math.max((cells(node).tags ?? []).length - 2, 0);
}

/* Noll dokument eller uppgifter är en tom cell och inte en `0` (issue 343 · § 16). */
function countText(count) {
    return count > 0 ? String(count) : '';
}

/* Träffen skiljs från vägen med vikten, och bara i ett filtrerat träd (§ 5). */
function isMatch(node) {
    return props.filtered && node.match === true;
}
</script>

<template>
    <!--
        Tabellen ritas även utan noder: rotraden är containerns egen rad och
        står kvar för en tom container ([[ADR-0067 Itemfliken utan listläge]]
        § 6). Den tomma meningen under den ägs av sidan.
    -->
    <table class="w-full border-collapse text-left">
        <thead>
            <tr class="border-b border-border">
                <th scope="col" class="py-2 pr-4 text-meta font-medium text-ink-subtle">
                    {{ t('item.tree.name') }}
                </th>
                <th scope="col" class="hidden py-2 pr-4 text-meta font-medium text-ink-subtle md:table-cell">
                    {{ t('item.tree.category') }}
                </th>
                <th scope="col" class="hidden py-2 pr-4 text-meta font-medium text-ink-subtle md:table-cell">
                    {{ t('item.tree.tags') }}
                </th>
                <th scope="col" class="hidden py-2 pr-4 text-meta font-medium text-ink-subtle md:table-cell">
                    {{ t('item.tree.documents') }}
                </th>
                <th scope="col" class="hidden py-2 pr-4 text-meta font-medium text-ink-subtle md:table-cell">
                    {{ t('item.tree.tasks') }}
                </th>
                <th scope="col" class="hidden py-2 pr-4 text-meta font-medium text-ink-subtle md:table-cell">
                    {{ t('item.tree.last_updated') }}
                </th>
            </tr>
        </thead>

        <tbody>
            <!--
                Containern som rotrad (§ 2, [[ADR-0060 Itemets ikon]] § 10):
                namn, ingen länk, ingen fällknapp och ingenting i de andra
                kolumnerna. Ikonen står i samma 44 px-kolumn som itemradernas
                fällknappar, så att toppnivåns items står i linje under den.
            -->
            <tr class="border-b border-border bg-surface-muted">
                <td class="py-1 pr-4 text-body">
                    <div class="flex items-center gap-1">
                        <span class="inline-flex min-w-11 shrink-0 items-center justify-center">
                            <ItemIcon
                                :name="containerIcon"
                                :color="containerIconColor"
                                :size="20"
                                tile
                                fallback="container"
                                class="shrink-0"
                            />
                        </span>

                        <span class="inline-flex min-h-11 items-center px-2 font-semibold text-ink">
                            {{ containerName }}
                        </span>
                    </div>
                </td>
                <td class="hidden py-1 pr-4 md:table-cell"></td>
                <td class="hidden py-1 pr-4 md:table-cell"></td>
                <td class="hidden py-1 pr-4 md:table-cell"></td>
                <td class="hidden py-1 pr-4 md:table-cell"></td>
                <td class="hidden py-1 pr-4 md:table-cell"></td>
            </tr>

            <!--
                Trädets synliga rader, i serverns ordning. `row.key` är hela
                ledet, så samma item på två ställen är två rader — med samma
                siffror, för de hör till itemet och inte till förekomsten.
            -->
            <template v-for="row in visibleRows" :key="row.key">
            <tr
                class="border-b border-border hover:bg-surface-sunken"
                :class="['group', highlight !== null && row.node.ulid === highlight ? 'bg-accent-soft' : '']"
            >
                <td class="relative py-1 pr-4 text-body">
                    <div class="flex items-center gap-1" :style="{ paddingLeft: `${row.depth * 20}px` }">
                        <!--
                            Fällknappens kolumn är lika bred på varje rad
                            (issue 343 · [[ADR-0068 Itemets sida och
                            skapandet]] § 16), så att namnen står i linje.
                            Knappen finns bara på en rad med barn — ett löv
                            har inget att fälla upp — och på ett löv står
                            kolumnen tom, utan ruta. Knappen ligger över
                            radens länkyta och behåller sitt eget klick.
                        -->
                        <span class="inline-flex w-11 shrink-0 items-center justify-center">
                            <button
                                v-if="row.node.children.length > 0"
                                type="button"
                                :aria-expanded="isOpen(row.key) ? 'true' : 'false'"
                                :aria-label="isOpen(row.key)
                                    ? t('item.structure.collapse', { name: row.node.name })
                                    : t('item.structure.expand', { name: row.node.name })"
                                class="relative z-10 inline-flex min-h-11 w-full items-center justify-center rounded-control text-ink-muted outline-none hover:bg-surface-sunken focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                                @click="toggle(row.key)"
                            >
                                <UiIcon
                                    name="chevron-right"
                                    :size="16"
                                    class="h-4 w-4"
                                    :class="isOpen(row.key) ? 'rotate-90' : ''"
                                />
                            </button>
                        </span>

                        <!--
                            Rutan mellan fällknappen (eller platshållaren) och
                            namnet ([[ADR-0067 Itemfliken utan listläge]] § 3).
                            DEN valda bilden går först: ett uttryckligt val
                            slår ikonen.
                        -->
                        <img
                            v-if="cells(row.node).cover?.hasThumb && cells(row.node).cover.chosen"
                            :src="`/files/${cells(row.node).cover.ulid}?variant=thumb`"
                            alt=""
                            class="h-8 w-8 shrink-0 rounded border border-slate-200 object-cover"
                        >

                        <!--
                            Ikonen står före den AUTOMATISKA bilden — en vald
                            ikon skyms inte av ett foto som råkar vara äldst
                            (ADR-0062 § 6).
                        -->
                        <ItemIcon
                            v-else-if="cells(row.node).icon"
                            :name="cells(row.node).icon"
                            :color="cells(row.node).icon_color"
                            :size="20"
                            tile
                            class="shrink-0"
                        />

                        <!--
                            Den automatiska bilden, när ikonen saknas. Utan
                            derivat ritas den neutrala rutan i stället för en
                            `<img>` mot en variant som inte finns (issue 61b
                            § Beslut 1).
                        -->
                        <img
                            v-else-if="cells(row.node).cover?.hasThumb"
                            :src="`/files/${cells(row.node).cover.ulid}?variant=thumb`"
                            alt=""
                            class="h-8 w-8 shrink-0 rounded border border-slate-200 object-cover"
                        />

                        <UiIcon
                            v-else
                            name="item"
                            :size="20"
                            tile="neutral"
                            class="shrink-0"
                        />

                        <div class="flex min-w-0 flex-col">
                            <Link
                                :href="nodeHref(row)"
                                class="inline-flex min-h-11 items-center rounded-control px-2 text-body outline-none after:absolute after:inset-0 after:content-[''] focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                                :class="isMatch(row.node)
                                    ? 'font-semibold text-ink'
                                    : 'text-ink-muted hover:bg-surface-sunken'"
                            >
                                {{ row.node.name }}
                            </Link>

                            <!-- Kategorin som undertext under `md:` (§ 8). -->
                            <span class="px-2 pb-1 text-xs text-ink-muted md:hidden">
                                {{ cells(row.node).category ?? '' }}
                            </span>
                        </div>

                        <!--
                            Plusset (issue 1164): skapar ett barn under raden.
                            Över länkytan med `relative z-10`. Dolt tills
                            raden hovras eller knappen får fokus från `md:`,
                            alltid synligt under `md:`.
                        -->
                        <button
                            v-if="row.node.can_create === true"
                            :ref="(el) => { plusButtons[row.key] = el; }"
                            type="button"
                            :aria-expanded="isFormRow(row) ? 'true' : 'false'"
                            :aria-label="t('item.tree.add_child', { name: row.node.name })"
                            class="relative z-10 ml-auto inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-control text-ink-muted outline-none hover:bg-surface-sunken focus-visible:opacity-100 focus-visible:ring-2 focus-visible:ring-focus md:opacity-0 md:group-hover:opacity-100"
                            :class="isFormRow(row) ? 'md:opacity-100' : ''"
                            @click="openChildForm(row)"
                        >
                            <UiIcon name="add" :size="16" />
                        </button>
                    </div>
                </td>

                <td class="hidden py-1 pr-4 text-body text-ink-muted md:table-cell">
                    {{ cells(row.node).category ?? '' }}
                </td>

                <td class="hidden py-1 pr-4 md:table-cell">
                    <div class="flex flex-wrap items-center gap-2">
                        <ItemTagList v-if="shownTags(row.node).length > 0" :tags="shownTags(row.node)" />
                        <span v-if="extraTags(row.node) > 0" class="text-xs text-ink-muted">
                            +{{ extraTags(row.node) }}
                        </span>
                    </div>
                </td>

                <td class="hidden py-1 pr-4 text-body text-ink-muted md:table-cell">
                    {{ countText(cells(row.node).documents) }}
                </td>

                <td class="hidden py-1 pr-4 text-body text-ink-muted md:table-cell">
                    {{ countText(cells(row.node).tasks) }}
                </td>

                <td class="hidden py-1 pr-4 text-body text-ink-muted md:table-cell">
                    <time :datetime="cells(row.node).updated_at">
                        {{ eventDate(cells(row.node).updated_at).text }}
                    </time>
                </td>
            </tr>

            <!--
                Formulärraden (issue 1164): en cell över alla kolumner, en
                nivå djupare än noden, direkt under raden man tryckte på.
            -->
            <tr v-if="isFormRow(row)" class="border-b border-border">
                <td colspan="6" class="py-2 pr-4">
                    <div
                        :id="`tree-form-${row.key}`"
                        :style="{ paddingLeft: `${(row.depth + 1) * 20}px` }"
                        @keydown="onFormKeydown"
                    >
                        <div class="rounded-control border border-border bg-surface p-3">
                            <ItemForm
                                inline
                                :return-to="returnTo"
                                :container-ulid="containerUlid"
                                :container-name="containerName"
                                :categories="categories"
                                :tags="tags"
                                :accounts="accounts"
                                :account="account"
                                :parent="{ ulid: row.node.ulid, name: row.node.name }"
                                :preselected="preselected"
                                :structure="nodes"
                                :can-create-root="canCreateRoot"
                                :can-manage-taxonomy="canManageTaxonomy"
                                :fields="fields"
                                @dirty="emit('dirty', $event)"
                                @cancel="closeForm"
                            />
                        </div>
                    </div>
                </td>
            </tr>
            </template>
        </tbody>
    </table>
</template>
