<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import UiBadge from './UiBadge.vue';
import UiIcon from './UiIcon.vue';
import UiListRow from './UiListRow.vue';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Skalets sektioner, se [[ADR-0048 Mobilen och plusknappen]] § 1 och
 * [[M23 Mobilen och kartan]] § 151.
 *
 * **En lista, två ytor.** Över `md:` ritar AppLayout den i sidhuvudet; under
 * `md:` ritar MobileMenu samma rader i sidomenyn. Sektionerna kommer ur SAMMA
 * data — listan `sections` nedan — så att ingenting finns i den ena och
 * saknas i den andra: en rad som läggs till här syns på båda ställena, och en
 * rad som tas bort försvinner från båda. Det är `Klart när`-punkten, och den
 * är därför komponenten finns och inte två avskrifter.
 *
 * **Ägarbytena flyttade till inställningarna** (M28 · issue 248): raden
 * `transfers` står inte längre i skalet utan sist i
 * resources/js/layouts/settingsSections.js, med samma `nav.transfers` som förut
 * — menyn användaren når via avataren. Rutten `/transfers` är oförändrad.
 *
 * **Ordningen är listans**, `dashboard, tasks, inbox, documents, finances, containers,
 * search, settings`, samma ord som sidorna de leder till. Sedan issue 653
 * ritar en yta bara en del av listan: `part` väljer vilka nycklar som ritas, och
 * sidopanelen staplar delarna i mockupens ordning ([[ADR-0050
 * Desktopdesignen]] § 1) — översikten överst (`top`), containrarna, resten av
 * raderna (`rows`, förvalet), de senast besökta, favoriterna, papperskorgen
 * (`trash`) och användarens egen rad sist (`account`). Delarna är urval ur
 * SAMMA lista och inte egna listor, så en rad som flyttar flyttar i varje yta.
 *
 * **Papperskorgen fick en egen del** (M39 · issue 320 · [[ADR-0065 Den samlade
 * papperskorgen]] § 1): raden står längst ned i sidopanelen, strax ovanför
 * avdelaren över användarens namn, och den ritas därför ur `trash` och inte ur
 * `rows`. Posten har ingen räknare — en sådan hade kostat en fråga per
 * sidladdning — och `matchPrefix` gör den aktuell även under `/trash/…`.
 *
 * **Etiketten slås upp ur `nav.<key>`** och kommer aldrig ur en sträng här
 * ([[ADR-0013 Språk och i18n]]): texten formuleras på servern och slås bara
 * upp på klienten, precis som `container.nav.<key>` i ContainerLayout.
 * Det gäller också raden för inställningarna (issue 1822): den bar förut
 * användarens namn (issue 163), men en testare som fick instruktionen "gå till
 * Settings" hittade inget sådant ord i menyn, eftersom sidan heter Settings.
 * Raden bär därför `nav.settings` som alla andra rader, och ingen rad har en
 * `title`: den hade bara upprepat den synliga texten.
 *
 * **Varje rad bär en ikon ur den slutna listan** (issue 289 ·
 * [[ADR-0057 Ikoner och typsnitt]] § 1). Rollen står i `allSections` bredvid
 * `key` och `href`, så raden och ikonen följs åt mellan ytorna. Containerns
 * rad pekar på sidan `/containers` och bär därför `container` — samma roll
 * som varje container i ShellContainerList, aldrig artens. `UiIcon` målar med
 * `currentColor`, så raden behåller sin textfärg och den aktiva raden sitt
 * `text-white`; ingen egen färg sätts här.
 *
 * **Nyligen besökta är INGEN av delarna** (issue 160 · [[ADR-0049
 * Nyligen besökta]] § Beslut). Den är en lista över items och inte en rad i
 * navigeringen, och den bor därför i
 * resources/js/components/RecentVisitList.vue — skalet ritar den direkt
 * ovanför favoriterna, i bandet över `md:` och i sidomenyn under det. Att
 * lägga den i `sections` hade gett en rad som pekade på en sida som inte finns
 * och en rubrik i navigeringen; ordningen här är oförändrad sedan issue 151.
 *
 * **Raderna blev sidopanelen** (issue 169 · [[ADR-0050 Desktopdesignen]] § 1).
 * Över `md:` står de inte längre i en vågrät rad i sidhuvudet utan i den mörka
 * sidopanelen, och de staplas därför på varandra på båda sidor om
 * brytpunkten: `md:flex-row` var sidhuvudets form och hade gett panelen sex
 * rader i sidled. Träffytan och etiketterna är oförändrade; ordningen mellan
 * delarna står hos den yta som staplar dem.
 *
 * **Den aktuella raden bär `aria-current="page"` och en token-färg.** Vilken
 * rad det är avgörs av `page.url` mot radens `href` — vägen och inte hela
 * adressen, för `page.url` bär querysträngen — och `matchPrefix` på
 * inställningsraden fångar undersidorna under `/settings`, dit
 * omdirigeringen från issue 53c leder. Färgen är `--color-shell-active`,
 * rollen ADR-0042 ger "den aktiva raden i sidopanelen".
 *
 * `part` skiljer blocken åt. `top` är översikten som står överst i panelen,
 * `rows` är navigeringen mellan sidorna, `trash` är papperskorgen strax
 * ovanför användarens rad, `account` är användarens egen rad med vägen ut, och
 * `favorites` är `FAVORITER`-sektionen ur issue 106. De är anrop av SAMMA
 * komponent i stället för fem komponenter: raderna är desamma, och det är bara
 * urvalet och var de står som skiljer.
 */
const props = defineProps({
    /*
     * Vilket block som ritas: `top`, `rows` (förval), `trash`, `account` eller
     * `favorites`.
     */
    part: { type: String, default: 'rows' },
    /*
     * Bara ikonen per rad (ADR-0130, issue 805): ordet blir `sr-only` och
     * `title`, antalet en bricka i ikonens hörn. Bara sidopanelen skickar den.
     */
    compact: { type: Boolean, default: false },
});

const { t } = useTranslations();
const page = usePage();

const user = computed(() => page.props.auth.user);

/*
 * Den delade proppen `favorites`, filtrerad genom `ResolveItemScope` på
 * servern (issue 106). Vyn prövar inte omfånget en gång till: en andra regel
 * om vad man når är en andra sanning om samma sak.
 */
const favorites = computed(() => page.props.favorites ?? []);

/*
 * Inboxens antal ur den delade proppen (M27 · issue 245,
 * [[ADR-0054 Inboxen]] § 7). Talet är serverns — två `count()` i
 * App\Http\Middleware\HandleInertiaRequests::inboxCount() — och vyn räknar
 * ingenting: en klient som räknade själv hade behövt hela mängden, och
 * siffran hade kunnat glida ifrån listan på `/inbox`. Utan en inbox är talet
 * 0, och då ritas inget tal — en nolla är inget att bearbeta.
 */
const inboxCount = computed(() => page.props.inboxCount ?? 0);

const allSections = [
    { key: 'dashboard', href: '/dashboard', icon: 'dashboard' },
    // Inboxen (M27 · issue 245, [[ADR-0054 Inboxen]] § 7): raden står först
    // under dashboarden, bredvid uppgifterna som den hör ihop med, och bär
    // antalet obearbetat — uppgifter plus bilagor — så att skalet säger till
    // när det finns något att bearbeta utan att användaren öppnar sidan.
    // Ordningen Inbox, To do, Containers, Documents, History, Search är
    // Tonys, 2026-10-17.
    { key: 'inbox', href: '/inbox', icon: 'inbox' },
    { key: 'tasks', href: '/tasks', icon: 'tasks' },
    { key: 'containers', href: '/containers', icon: 'container' },
    // Den globala dokumentlistan (M28 · issue 255 · Beslut 1): etiketten är
    // sidans eget ord (`documents.heading`).
    { key: 'documents', href: '/documents', icon: 'documents' },
    // Finances över hela kontot (issue 1806 · ADR-0103 Riktning 1): raden står
    // direkt efter dokumenten, på samma sätt som containerns flik.
    { key: 'finances', href: '/finances', icon: 'cost' },
    // Den globala historiken (M30 · issue 272 · Beslut 1): raden står före
    // sökningen — historiken spänner över varje container användaren når —
    // och etiketten är sidans eget ord (`history.heading`).
    { key: 'history', href: '/history', icon: 'history' },
    { key: 'search', href: '/search', icon: 'search' },
    // Inställningarna är den enda raden som också är aktuell på en UNDERSIDA:
    // `/settings` omdirigerar till profilen (issue 53c), så en jämförelse som
    // bara såg den exakta adressen hade lämnat raden omarkerad på varje
    // inställningssida. `matchPrefix` står därför på den och ingen annan —
    // `/containers` får inte samma flagga, för på en containersida är det
    // containerraden i sidopanelen som är den aktuella (issue 169).
    { key: 'settings', href: '/settings', icon: 'settings', matchPrefix: true },
    // Hjälpsidan (M78 · issue 458): raden står i `trash`-delen, strax ovanför
    // papperskorgen, och hamnar därmed längst ned i sidopanelen och i
    // mobilmenyn. Den bär ingen räknare och ingen `matchPrefix` — /help har
    // inga undersidor.
    { key: 'help', href: '/help', icon: 'help' },
    // Den samlade papperskorgen (M39 · issue 320 · [[ADR-0065 Den samlade
    // papperskorgen]] § 1): raden står sist i listan och ritas i sin egen del
    // längst ned i sidopanelen, strax ovanför användarens namn. Den är aktuell
    // också under `/trash/…`, och den bär ingen räknare — en sådan hade krävt
    // en fråga per sidladdning.
    { key: 'trash', href: '/trash', icon: 'trash', matchPrefix: true },
];

/*
 * Vilka nycklar varje `part` ritar, ur SAMMA lista. En rad byter yta genom att
 * flyttas mellan raderna här; listan ovan är fortfarande den enda sanningen om
 * vad en rad är.
 */
const partKeys = {
    'top': ['dashboard'],
    'rows': ['inbox', 'tasks', 'containers', 'documents', 'finances', 'history', 'search'],
    'trash': ['help', 'trash'],
    'account': ['settings'],
};

/* Ordet som tooltip i `compact`; annars inget attribut alls. */
function compactTip(text) {
    return props.compact ? { title: text } : {};
}

const badgeLabel = computed(() => (inboxCount.value > 9 ? '9+' : String(inboxCount.value)));

const sections = computed(() =>
    allSections.filter((section) => partKeys[props.part].includes(section.key)
        && !(props.compact && section.key === 'containers')),
);

/*
 * Sidans väg, utan querysträngen. `page.url` är hela adressen — Inertia
 * lägger frågan och dess parametrar i den — och en jämförelse mot `href` hade
 * fallit så fort en lista paginerades eller ett filter sattes.
 */
const currentPath = computed(() => page.url.split('?')[0]);

/*
 * Är den här raden sidan användaren står på? Se `matchPrefix` ovan.
 */
function isCurrent(section) {
    return currentPath.value === section.href
        || (section.matchPrefix === true && currentPath.value.startsWith(`${section.href}/`));
}
</script>

<template>
    <ul v-if="props.part !== 'favorites'" class="flex flex-col gap-1 text-sm" :class="props.compact ? '' : 'px-2'">
        <li v-for="section in sections" :key="section.key" class="flex">
            <Link
                v-if="user"
                :href="section.href"
                prefetch
                :aria-current="isCurrent(section) ? 'page' : undefined"
                v-bind="compactTip(t(`nav.${section.key}`))"
                class="inline-flex min-h-11 items-center gap-2 rounded-control outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                :class="[props.compact ? 'relative min-w-11 justify-center' : '', 'w-full', isCurrent(section) ? 'bg-shell-active text-white' : 'hover:bg-shell-active/50']"
            >
                <UiIcon :name="section.icon" class="shrink-0" />

                <span v-if="props.compact" class="sr-only">{{ t(`nav.${section.key}`) }}</span>
                <template v-else>{{ t(`nav.${section.key}`) }}</template>

                <span
                    v-if="props.compact && section.key === 'inbox' && inboxCount > 0"
                    class="absolute -top-0.5 -right-0.5 rounded-pill bg-shell-active px-1 text-meta leading-4 font-semibold tabular-nums text-white"
                    aria-hidden="true"
                >{{ badgeLabel }}</span>

                <!--
                    Antalet står till höger om raden (M27 · issue 245). Det
                    ritas bara när det finns något att bearbeta, och det är
                    samma tal i sidopanelen och i sidomenyn — raden kommer ur
                    samma lista. En bricka och inte ett naket textelement: skalets
                    egna prov läser radens markup, och brickan är designsystemets
                    form för ett kort ord vid sidan av ett annat.
                -->
                <UiBadge
                    v-if="!props.compact && section.key === 'inbox' && inboxCount > 0"
                    state="neutral"
                    class="ml-auto tabular-nums"
                >
                    {{ inboxCount }}
                </UiBadge>
            </Link>
        </li>

        <!--
            Utloggningen är en <Link method="post">, inte ett eget formulär:
            /logout är en POST-rutt (routes/web.php) och Inertia skickar
            CSRF-tokenet åt oss. Utan den går det att logga in men inte ut i
            webbläsaren — och i sidomenyn är raden den enda vägen ut.

            Raden hör till `account` och inte till navigeringen (issue 653):
            den är ett mål och inte en sida, och den står sist i panelen
            tillsammans med användarens namn.
        -->
        <li v-if="props.part === 'account' && user" class="flex">
            <Link
                href="/logout"
                method="post"
                as="button"
                v-bind="compactTip(t('auth.logout'))"
                class="inline-flex min-h-11 w-full items-center gap-2 rounded-control outline-none hover:bg-shell-active/50 focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                :class="props.compact ? 'min-w-11 justify-center' : ''"
            >
                <UiIcon name="arrow-right" class="shrink-0" />

                <span v-if="props.compact" class="sr-only">{{ t('auth.logout') }}</span>
                <template v-else>{{ t('auth.logout') }}</template>
            </Link>
        </li>

        <li v-else-if="props.part === 'account'" class="flex">
            <Link
                href="/login"
                v-bind="compactTip(t('nav.login'))"
                class="inline-flex min-h-11 w-full items-center gap-2 rounded-control outline-none hover:bg-shell-active/50 focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                :class="props.compact ? 'min-w-11 justify-center' : ''"
            >
                <UiIcon name="arrow-right" class="shrink-0" />

                <span v-if="props.compact" class="sr-only">{{ t('nav.login') }}</span>
                <template v-else>{{ t('nav.login') }}</template>
            </Link>
        </li>
    </ul>

    <!--
        FAVORITER, se issue 106 och [[M17 Designsystemet]] § 106. Sektionen
        ritas bara när listan har rader: en rubrik över en tom lista är en yta
        som lovar något den inte har, och den som inte har några favoriter ska
        inte mötas av ett tomt fack. Ingen räknare och ingen antydan om hur
        många som fallit bort ur omfånget (issue 73 § Beslut 6).
    -->
    <nav v-else-if="favorites.length" v-show="!props.compact" :aria-label="t('nav.favorites')" class="w-full pt-6">
        <h2 class="text-meta font-semibold uppercase tracking-wide text-ink-subtle">
            {{ t('nav.favorites') }}
        </h2>

        <ul class="flex flex-col">
            <UiListRow v-for="favorite in favorites" :key="favorite.url">
                <template #icon>
                    <UiIcon name="favorite" />
                </template>

                <template #title>
                    <Link :href="favorite.url" class="flex min-h-11 items-center rounded-control hover:bg-shell-active/50">
                        {{ favorite.name }}
                    </Link>
                </template>
            </UiListRow>
        </ul>
    </nav>
</template>
