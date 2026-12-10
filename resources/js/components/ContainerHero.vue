<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import HeroFrame from './HeroFrame.vue';
import HeroCosts from './HeroCosts.vue';
import HeroStorage from './HeroStorage.vue';
import ContainerHeroNav from './ContainerHeroNav.vue';
import LinkedText from './LinkedText.vue';
import UiStat from './UiStat.vue';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Containerns hjälte, se issue 170 · [[ADR-0050 Desktopdesignen]] § 2–3 och
 * [[ADR-0047 Containerns bild]] § Beslut.
 *
 * **Hjälten är containerns huvud över `md:`.** Den visar bilden, arten, namnet
 * och HELA `description` som undertitel. Beskrivningen delas inte upp (issue
 * 88) och kortas inte (ADR-0050 § 2); blir den för lång är det en senare fråga.
 * Är den tom utelämnas undertiteln helt — en tom rad vore ett påstående om att
 * något saknas, samma regel som översiktens huvud.
 *
 * **Bilden, toningen och textens placering bor i `HeroFrame`.** Sedan issue
 * 435 delar hjälten ram med dashboardens hjälte ([[ADR-0090 Dashboardens
 * hjälte]] § 1): `HeroFrame` ritar bilden, toningen ur
 * [[ADR-0057 Ikoner och typsnitt]] § 6 och den vita textspalten, och den här
 * komponenten lägger sitt innehåll i ramens slot. Bilden är alltså
 * `ContainerCover` och ingenting annat, som förut: ramen väljer bild,
 * containerns ikon eller den neutrala ytan med containertecknet
 * (ADR-0047 § Beslut, [[ADR-0064 Containerns ikon]] § 5). Hjälten lägger den
 * som ett lager UNDER texten i stället för att bygga en andra väg till samma
 * bild.
 *
 * **Texten står alltid på den täta delen av toningen.** Lagret ovanpå bilden
 * är en toning från `--color-shell` till genomskinnligt, vänster till höger
 * ([[ADR-0057 Ikoner och typsnitt]] § 6), i stället för den jämna
 * mörkläggningen. Toningen håller full täthet en bit in — till 20 %, nästan
 * full till 30 % — och planar sedan ut:
 * namn, art och beskrivning står i den täta delen med vit text, och bilden
 * syns utan mörkläggning i hjältens högra del. Textspalten är kapad så att
 * den aldrig växer in i den glesa delen. Utan bild ritar `ContainerCover`
 * fortfarande den neutrala ytan ur [[ADR-0047 Containerns bild]] § Beslut —
 * toningen läggs över den som över varje annan yta.
 *
 * **Talen står på varje flik och är länkar.** `hero` styr bara hjältens
 * minsta HÖJD (`min-h-56` / `min-h-32`). Den låga hjälten bar först inga tal
 * ([[ADR-0050 Desktopdesignen]] § 2–3), men de försvann då så fort
 * användaren lämnade översikten — sedan 2026-10-17 ritas de i båda
 * formerna. Talen kommer ur den delade
 * proppen `containerCounts` — `{ items, todos, next }`, byggd i
 * App\Http\Middleware\HandleInertiaRequests::containerCounts() (issue 679) —
 * och hjälten läser den själv ur `page.props`. Hjälten frågar alltså ingenting
 * själv om siffrorna: en räkning här hade varit en andra väg till samma tal,
 * och de två hade glidit isär ([[ADR-0039 Containerns översikt]]
 * § Konsekvenser). Proppen är `null` utanför en container, och då ritas inga
 * tal. *Items* leder till itemlistan och *Open tasks* till uppgiftsfliken —
 * samma grepp som dashboardens brickor fick i issue 654: länken bor i hjälten
 * och inte i `UiStat`, som förblir en form ([[ADR-0042 Designsystemet]]
 * § Beslut). Taltutan ritas i formen `on-image` med ikonerna `item` och
 * `task` (issue 283), så den står på glaset ur ADR-0057 § 6.
 *
 * **Hjälten bär inga handlingar** ([[ADR-0050 Desktopdesignen]], uppföljning
 * 2026-10-17 § 3). *Edit container* och menyn med *Byt bild* stod här till
 * dess, men båda ledde till val som flikradens *Settings* redan bär — där
 * står också bildbytet (ADR-0047 § Beslut). Hjälten läser därför ingen
 * `can`-flagga.
 *
 * **Kostnadssummeringen står efter brickorna i samma rad** sedan issue 475.
 * Den läser den delade proppen `containerMonthCosts` ur `page.props` —
 * byggd i App\Http\Middleware\HandleInertiaRequests::containerMonthCosts()
 * ur App\Actions\Dashboard\HeroFigures — och ritas med `HeroCosts` i formen
 * `on-image`, med innevarande månads totaler för just den här containern
 * (issue 474). `null` utanför en container, och utan kostnadsrader i månaden
 * ritas ingenting. Summeringen är fast och fri
 * ([[ADR-0038 Gränsen för Pro i kostnaderna]] § Beslut — *Containerns
 * kostnadssumma*): den går inte att klicka på och länkar inte till
 * kostnadsfliken. Formen `large`/`compact` rör bara hjältens höjd, så
 * summeringen ritas likadant på översikten och på de andra flikarna.
 *
 * **Containerns meny står sist i samma rad** sedan M142 · issue #2243 ·
 * [[ADR-0050 Desktopdesignen]] § Uppföljning 2026-12-09. Över `md:` bär
 * hjälten containerns flikar som navigering, och flikraden under hjälten ritas
 * då inte (se `ContainerLayout.vue`). Menyn får `tabs` från skalet, sitt namn
 * ur containerns namn och söklänken ur containerns ULID — se
 * `ContainerHeroNav.vue`. Raden bryter fortfarande, så menyn hamnar under
 * brickorna när hjälten är smal. Den ritas när `counts` **eller** `tabs` finns:
 * menyn finns även när talen inte gör det, och tvärtom.
 *
 * **Namnet är sidans `<h1>`.** Över `md:` är hjälten sidans huvud, och
 * översikten döljer sitt eget huvud där (se resources/js/pages/Containers/
 * Overview.vue) — rubriken ska finnas på varje bredd, och den här raden är den
 * över brytpunkten.
 *
 * Ingen sträng i JavaScript ([[ADR-0013 Språk och i18n]]): brickornas etiketter
 * kommer ur `t()` med nycklarna `container.overview.items` och
 * `container.overview.todos` — samma nycklar översiktens egna brickor bär — och
 * artens värde skrivs ORDAGRANT, för fältet är fritt
 * ([[ADR-0036 Containerns art]]) och ingen nyckel byggs ur det.
 */
const props = defineProps({
    /*
     * `large` på översikten, `compact` på de andra flikarna — ADR-0050 § 2.
     * Formen styr hjältens minsta HÖJD (`min-h-56` / `min-h-32`); talen ritas
     * i båda. Den här komponenten ritas bara när skalet har ett
     * värde att ge den; frånvaron av en hjälte är skalets beslut och inte
     * hjältens.
     */
    hero: { type: String, required: true },
    /* Containern, ur App\Http\Resources\ContainerResource. */
    container: { type: Object, required: true },
    /*
     * Containerns flikar, `{ key, label, href, icon }`, när skalet har dem.
     * Menyn i hjälten ritas ur dem (M142 · issue #2243); förvalet `null` gör
     * att en hjälte utan flikar ritar raden som förut.
     */
    tabs: { type: Array, default: null },
});

const page = usePage();

const counts = computed(() => page.props.containerCounts ?? null);

/*
 * Uppgiftsbrickans länk (M146 · issue 2286). När talet är 0 och underraden
 * ritas leder brickan dit raden räknar — containerns *Next* — och annars dit
 * den alltid lett. `counts` är aldrig null i länken, som bara ritas när
 * proppen finns.
 */
const tasksHref = computed(() => {
    if ((counts.value?.todos ?? 0) > 0) {
        return `/containers/${props.container.ulid}/tasks`;
    }

    if ((counts.value?.next ?? 0) > 0) {
        return `/containers/${props.container.ulid}/tasks?list=next`;
    }

    return `/containers/${props.container.ulid}/tasks`;
});

/*
 * Månadens totaler för containern, ur samma delade props. `null` utanför en
 * container blir en tom lista, och `HeroCosts` ritar då ingenting.
 */
const monthCosts = computed(() => page.props.containerMonthCosts ?? []);

/*
 * Lagringskortet ritas bara i containerkontexten. `storageQuota.container`
 * är `null` för en gäst med bara en grant — hennes kontokontext saknar
 * containerns andel — och då finns ingen lagring att visa i hjälten.
 */
const storageQuota = computed(() => page.props.storageQuota ?? null);

const { t } = useTranslations();
</script>

<template>
    <!--
        Rammen äger bilden, toningen och textspalten; höjden kommer med
        `class` (ADR-0050 § 2: `min-h-56` på översikten, `min-h-32` på de
        andra flikarna) och faller igenom till ramens `<section>`.
    -->
    <HeroFrame
        :cover="container.cover"
        :icon="container.icon"
        :color="container.icon_color"
        variant="medium"
        :class="hero === 'large' ? 'min-h-56' : 'min-h-32'"
    >
        <!--
            Textspalten är kapad: namn, art och beskrivning ska stå på den
            täta delen av toningen och aldrig växa in i den glesa.
        -->
        <div class="min-w-0 max-w-lg">
            <!-- Arten är ett fritt textfält och skrivs ordagrant. -->
            <p v-if="container.kind" class="text-meta">{{ container.kind }}</p>

            <!--
                Namnet är sidans `<h1>`: över `md:` är hjälten containerns
                huvud, och de sidor som ritar den döljer sitt eget.
            -->
            <h1 class="text-heading font-semibold">{{ container.name }}</h1>

            <!--
                Hela beskrivningen, radbrytningarna bevarade och inget
                avkortande: `whitespace-pre-line` är samma form som
                översiktens huvud bar (issue 88).

                Sedan M139 ritas den med `LinkedText.vue` (M134 · issue 649
                · [[ADR-0120 Länkar mellan items i fler fält]] § 4): en
                länk läsaren får öppna blir en länk i samma flik, en länk
                till ett item hon inte når ritas struken. Kartan
                `item_links` kommer ur `ContainerResource`; texten är orörd
                och ingen `v-html` används.
            -->
            <p
                v-if="container.description"
                class="mt-1 whitespace-pre-line text-body"
            >
                <LinkedText
                    :text="container.description"
                    :links="container.item_links ?? {}"
                    class="[&_a]:underline"
                />
            </p>
        </div>

        <!--
            Talen, i båda formerna, bara när den delade proppen finns — sedan
            M142 bär varje taltuta sitt eget `v-if="counts"`, för raden ritas
            även när bara menyen finns. Varje taltuta är en länk — samma grepp
            som dashboardens brickor (issue 654): *Items* till itemlistan,
            *Open tasks* till uppgiftsfliken. Raden sträcker alla widgetarna —
            brickorna, `HeroCosts`, `HeroStorage` och menyen — till den högsta,
            så de är lika höga (issue #1651). Sedan M142 ritas raden också när
            bara menyen finns: containerns flikar hör till hjälten även utan
            tal.
        -->
        <div v-if="counts || tabs" class="mt-2 flex flex-wrap items-stretch gap-4">
            <Link
                v-if="counts"
                :href="`/containers/${container.ulid}/items`"
                class="rounded-card outline-none hover:shadow-sm focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
            >
                <UiStat
                    class="h-full"
                    :value="counts.items"
                    :label="t('container.overview.items')"
                    icon="item"
                    tone="on-image"
                />
            </Link>

            <Link
                v-if="counts"
                :href="tasksHref"
                class="rounded-card outline-none hover:shadow-sm focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
            >
                <UiStat
                    class="h-full"
                    :value="counts.todos"
                    :label="t('container.overview.todos')"
                    icon="task"
                    tone="on-image"
                >
                    <!--
                        Hjältens enda underrad (M146 · issue 2286): containerns
                        *Next* när den har något, annars ingen rad alls — ingen
                        tom och ingen med noll. Ingen ikon och ingen
                        varningsfärg; tonen är glasets, som *Files* / *Text* i
                        `HeroStorage` (ADR-0052 § Uppföljning 2026-12-10 § 7).
                    -->
                    <p
                        v-if="counts.next > 0"
                        class="mt-1 text-meta text-ink-on-accent"
                    >
                        {{ t('container.overview.next', { count: counts.next }) }}
                    </p>
                </UiStat>
            </Link>

            <!--
                Månadens totaler för containern, efter brickorna — och utanför
                länkarna. Summeringen är fast och fri (ADR-0038 § Beslut):
                ingen klickhanterare och ingen väg till kostnadsfliken. Utan
                rader ritas den inte alls.
            -->
            <HeroCosts
                v-if="monthCosts.length"
                :totals="monthCosts"
                tone="on-image"
            />

            <!--
                Lagringskortet, efter brickorna och kostnadssummeringen. I
                containerkontexten är huvudraden containerns andel av kontots
                tak, medan stapeln och *Files* / *Text* gäller kontot. Utan
                `storageQuota.container` — en gäst med bara en grant — ritas
                inget kort. Det ritas i båda formerna, för `hero` styr bara
                hjältens höjd.
            -->
            <HeroStorage
                v-if="storageQuota?.container"
                tone="on-image"
            />

            <!--
                Containerns meny, sist i raden och efter lagringskortet
                (M142 · issue #2243 · [[ADR-0050 Desktopdesignen]]
                § Uppföljning 2026-12-09). Den ritas bara när skalet skickar
                flikar; brickorna ovan ritas fortfarande bara när `counts`
                finns. Menyn bryts ned under brickorna eftersom raden är
                `flex-wrap`.
            -->
            <ContainerHeroNav
                v-if="tabs"
                :tabs="tabs"
                :label="container.name"
                :search-href="`/search?container[]=${container.ulid}`"
            />
        </div>
    </HeroFrame>
</template>
