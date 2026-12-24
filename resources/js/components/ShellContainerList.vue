<script setup>
import { computed, ref, useId, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import ItemIcon from './ItemIcon.vue';
import UiIcon from './UiIcon.vue';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Skalets containerlista, se issue 169 · [[ADR-0050 Desktopdesignen]] § 1 och
 * [[ADR-0036 Containerns art]].
 *
 * **En lista, två ytor** — samma konstruktion som ShellSections: AppLayout
 * ritar den i sidopanelen över `md:`, MobileMenu i
 * sidomenyn under, och båda ur SAMMA propp. En sektion som finns i den ena
 * och saknas i den andra är ett fel ([[ADR-0048 Mobilen och plusknappen]] § 1),
 * och det är därför den här filen finns och inte två avskrifter.
 *
 * **Listan är en OPTIONAL prop, och den hämtas först när ytan ritas.**
 * `shellContainers` delas av HandleInertiaRequests som `Inertia::optional()`
 * — av samma skäl som `recentVisits` (issue 160 · [[ADR-0049 Nyligen
 * besökta]]): raden behövs bara i de två ytorna, och en vanlig sidladdning
 * ska inte bära den. `load` är ytans svar på frågan "ritas jag?": AppLayout
 * sätter den när sidopanelen ritas, MobileMenu när menyn öppnas.
 *
 * **Frågan ställs om efter varje navigering.** Layouten är persistent, men en
 * vanlig sidladdning bär inte proppen — efter ett klick i menyn är den
 * `undefined` igen. Att fråga en gång per komponent (som förut) tömde därför
 * sidopanelen på varje sida utom den första. Listan hämtas nu varje gång
 * ytan ritas och sidan saknar proppen, och det senaste svaret står kvar under
 * tiden — blocket blinkar inte bort mellan sidorna, och en container som
 * just skapats eller bytt namn syns vid nästa sidbyte.
 *
 * **Proppen är `undefined` till dess att svaret är här, och `[]` när det
 * kommit och är tomt** — samma skillnad som i RecentVisitList: en rubrik över
 * en lista som är på väg hade varit ett svar komponenten inte har. Blocket
 * ritas därför på `loaded` och inte på listans längd (issue 677): den sista
 * raden är *Add container*, och den finns för varje inloggad. Är listan tom
 * står högens rubrik (*My containers*) ensam över den raden, i stället för
 * ingenting alls.
 *
 * **Rubriken är artens eget ord** och slås aldrig upp i `lang/`
 * ([[ADR-0036 Containerns art]]): fältet är fritt och kan innehålla vad som
 * helst, så en översättning hade varit ett påstående om vilka arter som
 * finns. Undantaget är högen, som servern skickar som `kind: null` och som
 * skalet formulerar själv (`dashboard.containers.others`) — samma ord som
 * dashboardens kort använder.
 *
 * **Den delade gruppen står sist** (M136 · [[ADR-0050 Desktopdesignen]]
 * § Uppföljning 2026-12-08, punkt 1): containrar användaren är inbjuden till
 * ritas under `container.index.shared` efter *Add container*, i samma radform
 * som de egna. `groups` bär därför bara de egna grupperna.
 *
 * **Rubrikerna fälls ihop** (M136 · [[ADR-0050 Desktopdesignen]]
 * § Uppföljning 2026-12-08, punkt 2): varje grupprubrik — högen, varje art
 * och den delade gruppen — är en `<button type="button">` i sin `<h2>` som
 * fäller gruppens `<ul>` ihop och ut. Knappen bär `aria-expanded` och
 * `aria-controls`, och `useId()` håller listans id unikt när samma komponent
 * ritas både i sidopanelen och i mobilmenyn: två `<ul>` med samma id hade
 * gjort `aria-controls` till en gissning. Listan döljs med `v-show` och inte
 * `v-if`, så att `aria-controls` alltid pekar på ett element som finns — en
 * aktiv container i en hopfälld grupp syns inte, och det är avsiktligt.
 *
 * **Hopfällningen sparas per enhet** i `localStorage` under
 * `mimers.shell.collapsed-groups`, som en JSON-lista med gruppnycklar —
 * `others` för högen, `shared` för den delade gruppen och `kind:` följt av
 * artens text för en art. En vy-inställning och inga data, alltså inget
 * anrop till servern. Läsningen ligger i `try`/`catch`: saknas lagringen,
 * är den spärrad eller innehåller den trasig JSON är allt utfällt. Inget är
 * hopfällt förrän användaren fäller ihop något. Raden *Add container* och
 * rubriken över en tom lista är ingen grupp och fälls aldrig ihop.
 *
 * **Adressen byggs här och inte på servern**, till skillnad från favoriternas
 * och besökens (issue 51 § Beslut 7): `/containers/{ulid}` är ruttens enda
 * variabel och ULID:n står i raden, precis som i `ContainerCard`. Servern
 * hade behövt skicka samma ULID två gånger — en gång som data och en gång
 * inbakad i en adress.
 *
 * **Den aktiva containern bär `aria-current="page"` och en token-färg**
 * ([[ADR-0050 Desktopdesignen]] § 1, beslut 3). Vilken container som är aktiv
 * avgörs av `page.url` — samma form som `currentPath` i ShellSections: vägen
 * utan querysträng, jämförd mot `/containers/{ulid}` och dess undersidor.
 * Serverns `activeContainer` läses INTE här (issue 676): proppen sätts av den
 * kontroller som öppnade containern (issue 83) och är sann även på
 * `/dashboard`, där ingen containerrad är den användaren står på — två rader
 * markerade samtidigt. Proppen lever kvar för Containers/Index.vue och rörs
 * inte; det är bara den här listan som slutar fråga den.
 *
 * **Varje rad är en `<Link>` med fokusring.** Träffytan är `min-h-11` (44 px,
 * issue 68a § Beslut 3) och ringen är `--color-focus` ([[ADR-0042
 * Designsystemet]] § Beslut) — samma form som raderna i ShellSections, och
 * `outline-none` utan en ring som tar över river tangentbordsarbetet.
 *
 * **Varje rad bär containerns egen ikon, annars rollen `container`** (issue
 * 316 · [[ADR-0064 Containerns ikon]] § 5). Containerns valda ikon ritas med
 * `ItemIcon` i storleken 20 före namnet; en container utan ikon — eller med
 * ett namn som inte finns — ritar lådan via `fallback="container"`. Ikonen
 * väljs aldrig ur `kind`, som är fritt ([[ADR-0036 Containerns art]]).
 * *Add container* bär rollen `add`. Containerns ikon ritas med `plain`
 * (issue 322 · [[M41 Fynd 2026-10-19]] § 322) och inte med `tile`: panelen
 * är mörk, och palettens ruta är nästan vit och blir en fläck mot
 * `--color-shell`. Med `plain` ärver linjen radens textfärg — panelens för
 * en inaktiv rad och `text-white` för den aktiva — som varje annan ikon i
 * skalet. Containerns valda färg visas därför inte i menyn; den står kvar i
 * trädets rotrad, kartans mitt och containerns ruta. Den aktiva raden
 * behåller `bg-shell-active text-white` som förut.
 *
 * **Hover är en bakgrund, inte en understrykning** (issue 676): klassen är
 * `hover:bg-shell-active/50` i `:class`-grenen för en INAKTIV rad, så den
 * aktiva raden behåller sin fulla markering när pekaren vilar på den.
 * Tailwinds `hover:` gäller bara enheter med pekare (`@media (hover: hover)`),
 * så mobilmenyn får ingen kvarhängande bakgrund efter ett tryck.
 */
const props = defineProps({
    /*
     * Sant när ytan som bär listan ritas: sidomenyn är öppen, eller
     * desktopens sidopanelen är ritad. Se docblocken ovan.
     */
    load: { type: Boolean, default: false },
});

const { t } = useTranslations();
const page = usePage();

/*
 * Har sidan svaret? `undefined` är "frågan är inte besvarad för den här
 * sidan" — efter varje vanlig navigering, se docblocken.
 */
const answered = computed(() => page.props.shellContainers !== undefined);

/*
 * Det senaste svaret, kvar över navigeringarna. `undefined` till dess att det
 * första kommit, och `[]` är ett svar: användaren har inga containrar. Blocket
 * ritas i det senare fallet — se docblocken — med raden *Add container* ensam.
 */
const latest = ref(undefined);

watch(
    () => page.props.shellContainers,
    (list) => {
        if (list !== undefined) {
            latest.value = list;
        }
    },
    { immediate: true },
);

/*
 * Två delar sedan M136 ([[ADR-0050 Desktopdesignen]] § Uppföljning
 * 2026-12-08, punkt 1): `groups` är de EGNA grupperna, grupperade per art av
 * servern, och `sharedGroup` är den enda delade gruppen. Servern skickar
 * `shared` på varje grupp; bara de egna ritas före *Add container*.
 */
const groups = computed(() => (latest.value ?? []).filter((group) => group.shared !== true));

const sharedGroup = computed(() => (latest.value ?? []).find((group) => group.shared === true));

const loaded = computed(() => latest.value !== undefined);

/*
 * Gruppernas nycklar i `localStorage` — se docblocken. Högen och den delade
 * gruppen har fasta nycklar, och en art bär sitt eget ord i nyckeln.
 */
const COLLAPSED_GROUPS_KEY = 'mimers.shell.collapsed-groups';

function groupKey(group) {
    if (group.shared === true) {
        return 'shared';
    }

    return group.kind == null ? 'others' : `kind:${group.kind}`;
}

/*
 * En instansunik del i listornas id: samma komponent ritas i både
 * sidopanelen och mobilmenyn, och två `<ul>` med samma id hade gjort
 * `aria-controls` till en gissning.
 */
const uid = useId();

function groupListId(index) {
    return `shell-container-group-${uid}-${index}`;
}

/*
 * Läses när komponenten skapas och skrivs vid varje klick. `try`/`catch` på
 * båda hållen: lagringen kan saknas, vara spärrad eller kasta, och då är allt
 * utfällt — en trasig lista är samma sak som ingen lista.
 */
function readCollapsedGroups() {
    try {
        const parsed = JSON.parse(window.localStorage.getItem(COLLAPSED_GROUPS_KEY) ?? '[]');

        return Array.isArray(parsed) ? parsed.filter((key) => typeof key === 'string') : [];
    } catch {
        return [];
    }
}

function writeCollapsedGroups(keys) {
    try {
        window.localStorage.setItem(COLLAPSED_GROUPS_KEY, JSON.stringify(keys));
    } catch {
        /* Valet gäller då bara tills sidan laddas om. */
    }
}

const collapsedGroups = ref(readCollapsedGroups());

function isCollapsed(group) {
    return collapsedGroups.value.includes(groupKey(group));
}

function toggleGroup(group) {
    const key = groupKey(group);

    collapsedGroups.value = isCollapsed(group)
        ? collapsedGroups.value.filter((collapsed) => collapsed !== key)
        : [...collapsedGroups.value, key];

    writeCollapsedGroups(collapsedGroups.value);
}

/*
 * Sidans väg, utan querysträngen — samma form som `currentPath` i
 * ShellSections: `page.url` bär frågan och dess parametrar.
 */
const currentPath = computed(() => page.url.split('?')[0]);

/*
 * Ritas ytan och saknar sidan svaret — fråga. Villkoret blir sant igen efter
 * varje navigering och förblir sant medan omladdningen pågår, så samma sida
 * frågar bara en gång.
 */
watch(
    () => props.load && !answered.value,
    (missing) => {
        if (missing) {
            router.reload({ only: ['shellContainers'] });
        }
    },
    { immediate: true },
);

/*
 * Är den här containern den sidan användaren står på? Sidans väg och
 * ingenting annat — se docblocken. På `/dashboard`, `/tasks`, `/search` och
 * `/containers` är ingen rad aktiv.
 */
function isActive(container) {
    return currentPath.value === `/containers/${container.ulid}`
        || currentPath.value.startsWith(`/containers/${container.ulid}/`);
}
</script>

<template>
    <nav v-if="loaded" :aria-label="t('nav.containers')" class="w-full pt-6">
        <!--
            De egna grupperna, en per art och högen först — ordningen kommer
            ur servern (App\Actions\Container\ContainerKindGroups) och skrivs
            inte om här. Rubriken är artens eget ord; en art med en enda
            container har ingen grupp alls, för servern lägger den i högen.
            Bara de egna räknas per art sedan M136; den delade gruppen ritas
            efter *Add container* nedanför.
        -->
        <div v-for="(group, index) in groups" :key="groupKey(group)" class="flex flex-col gap-1">
            <h2 class="text-meta font-semibold tracking-wide text-ink-subtle uppercase">
                <button
                    type="button"
                    :aria-expanded="!isCollapsed(group)"
                    :aria-controls="groupListId(index)"
                    class="flex min-h-11 w-full items-center justify-between gap-2 rounded-control text-left outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                    @click="toggleGroup(group)"
                >
                    {{ group.kind ?? t('dashboard.containers.others') }}

                    <UiIcon
                        name="chevron-down"
                        :size="16"
                        class="shrink-0"
                        :class="isCollapsed(group) ? '-rotate-90' : ''"
                    />
                </button>
            </h2>

            <ul
                :id="groupListId(index)"
                v-show="!isCollapsed(group)"
                class="flex flex-col gap-1 px-2 text-sm"
            >
                <li v-for="container in group.containers" :key="container.ulid" class="flex">
                    <!-- Låst (ADR-0092, issue 449): ingen länk, ett lås. -->
                    <span
                        v-if="container.locked"
                        role="link"
                        aria-disabled="true"
                        :title="t('container.locked.requires')"
                        :aria-label="t('container.locked.aria', { name: container.name })"
                        class="inline-flex min-h-11 w-full items-center gap-2 opacity-70"
                    >
                        <UiIcon name="lock" class="shrink-0" />

                        {{ container.name }}
                    </span>

                    <Link
                        v-else
                        :href="`/containers/${container.ulid}`"
                        prefetch
                        :aria-current="isActive(container) ? 'page' : undefined"
                        class="inline-flex min-h-11 w-full items-center gap-2 rounded-control outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                        :class="isActive(container) ? 'bg-shell-active text-white' : 'hover:bg-shell-active/50'"
                    >
                        <ItemIcon
                            :name="container.icon"
                            :color="container.icon_color"
                            :size="20"
                            plain
                            fallback="container"
                            class="shrink-0"
                        />

                        {{ container.name }}

                        <!-- Vilande (ADR-0138 § 5): märket i sidopanelens egen ton. -->
                        <span v-if="container.dormant" class="ml-auto text-meta opacity-70">
                            {{ t('container.dormant.badge') }}
                        </span>
                    </Link>
                </li>
            </ul>
        </div>

        <!--
            Högens rubrik står ensam när användaren inte har några containrar
            (issue 677): blocket ritas ändå, för raden under är *Add
            container*. Samma ord och samma klasser som grupprubriken ovanför.
        -->
        <h2 v-if="!groups.length" class="text-meta font-semibold tracking-wide text-ink-subtle uppercase">
            {{ t('dashboard.containers.others') }}
        </h2>

        <!--
            Sista raden i listan (issue 677), i samma `<ul>`-form som raderna
            ovanför: vägen till att skapa en container, alltid för en inloggad
            — `GET /containers/create` har ingen grind, och `POST /containers`
            prövar `ContainerPolicy::create()`. Klassen är containrarnas, plus
            `gap-2` för ikonen, och hover är en bakgrund som på varje annan rad.
        -->
        <ul class="flex flex-col gap-1 px-2 text-sm">
            <li class="flex">
                <Link
                    href="/containers/create"
                    prefetch
                    class="inline-flex min-h-11 w-full items-center gap-2 rounded-control outline-none hover:bg-shell-active/50 focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                >
                    <UiIcon name="add" class="shrink-0" />

                    {{ t('nav.add_container') }}
                </Link>
            </li>
        </ul>

        <!--
            De delade containrarna, i EN grupp efter *Add container* (M136 ·
            [[ADR-0050 Desktopdesignen]] § Uppföljning 2026-12-08, punkt 1).
            Rubriken är samma ord som `/containers` använder, och raderna ritas
            som de egna: en låst container som lås, de andra som länkar med
            ikon, aktiv markering, hover och fokusring. Gruppen finns bara när
            servern skickat någon delad container.
        -->
        <div v-if="sharedGroup" class="flex flex-col gap-1">
            <h2 class="text-meta font-semibold tracking-wide text-ink-subtle uppercase">
                <button
                    type="button"
                    :aria-expanded="!isCollapsed(sharedGroup)"
                    :aria-controls="groupListId(groups.length)"
                    class="flex min-h-11 w-full items-center justify-between gap-2 rounded-control text-left outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                    @click="toggleGroup(sharedGroup)"
                >
                    {{ t('container.index.shared') }}

                    <UiIcon
                        name="chevron-down"
                        :size="16"
                        class="shrink-0"
                        :class="isCollapsed(sharedGroup) ? '-rotate-90' : ''"
                    />
                </button>
            </h2>

            <ul
                :id="groupListId(groups.length)"
                v-show="!isCollapsed(sharedGroup)"
                class="flex flex-col gap-1 px-2 text-sm"
            >
                <li v-for="container in sharedGroup.containers" :key="container.ulid" class="flex">
                    <!-- Låst (ADR-0092, issue 449): ingen länk, ett lås. -->
                    <span
                        v-if="container.locked"
                        role="link"
                        aria-disabled="true"
                        :title="t('container.locked.requires')"
                        :aria-label="t('container.locked.aria', { name: container.name })"
                        class="inline-flex min-h-11 w-full items-center gap-2 opacity-70"
                    >
                        <UiIcon name="lock" class="shrink-0" />

                        {{ container.name }}
                    </span>

                    <Link
                        v-else
                        :href="`/containers/${container.ulid}`"
                        prefetch
                        :aria-current="isActive(container) ? 'page' : undefined"
                        class="inline-flex min-h-11 w-full items-center gap-2 rounded-control outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                        :class="isActive(container) ? 'bg-shell-active text-white' : 'hover:bg-shell-active/50'"
                    >
                        <ItemIcon
                            :name="container.icon"
                            :color="container.icon_color"
                            :size="20"
                            plain
                            fallback="container"
                            class="shrink-0"
                        />

                        {{ container.name }}

                        <!-- Vilande (ADR-0138 § 5): märket i sidopanelens egen ton. -->
                        <span v-if="container.dormant" class="ml-auto text-meta opacity-70">
                            {{ t('container.dormant.badge') }}
                        </span>
                    </Link>
                </li>
            </ul>
        </div>
    </nav>
</template>
