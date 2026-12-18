<script setup>
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import UiBadge from './UiBadge.vue';
import { activeTabKey } from './activeTab.js';

/*
 * Flikraden, se issue 100 och [[ADR-0042 Designsystemet]] § Beslut.
 *
 * **En komponent och inte två.** Containerns flikar och itemets är olika rader
 * med samma beteende, och byggs raden två gånger glider de isär inom samma
 * milstolpe — det har `DelningsvyTest` och `containerSections.js` redan visat
 * en gång var. Formen bor här; vilka flikar som finns vet bara anroparen.
 *
 * **Etiketten kommer som prop, aldrig ur en sträng i filen.** Fliktexten slås
 * upp ur `lang/` av anroparen, precis som `container.nav.<key>` gör i dag
 * ([[ADR-0021 Frontendteknik]]: webbens text formuleras på servern). Samma sak
 * med radens eget namn: `label` är tablistens tillgängliga namn och är
 * `required` med flit — en namnlös tablist är en skärmläsare som säger
 * "fliklista" och ingenting mer. SprakTest fångar den som skriver en literal
 * här i stället.
 *
 * **Räknaren är valfri och ritas bara när den finns.** `count` är `null` för
 * en flik utan tal, och då ritas ingen bricka alls: en nolla hade varit ett
 * påstående om innehållet som anroparen inte har gjort. Talet bärs av `UiBadge`
 * i dess neutrala tillstånd (issue 99) — flikens egen roll är aktiv eller inte,
 * och räknaren är varken ett OK eller ett fel.
 *
 * **Regeln för den aktiva fliken bor i `activeTab.js`** (M142 · issue #2243 ·
 * [[ADR-0050 Desktopdesignen]] § Uppföljning 2026-12-09): flikraden och
 * containerns meny i hjälten markerar samma flik ur samma adress, och två
 * kopior hade glidit isär. Komponenten frågar `activeTabKey(props.tabs,
 * page.url)` och håller inget tillstånd med valet — se filen för regeln och
 * rangordningen.
 *
 * **Tangentbordet är inte en efterhandsfråga** (issue 68a och 68b gick igenom
 * hela frontenden). Roving tabindex: bara den aktiva fliken är tabbbar
 * (`tabindex="0"`), de andra är `-1`, och därför LÄMNAR `Tab` raden i stället
 * för att vandra genom varje flik. Piltangenterna flyttar fokus inom raden,
 * och `Home`/`End` går till första och sista — WAI-ARIA:s mönster för en
 * tablist, och samma prov som resten av frontenden möttes av.
 *
 * Fokus flyttas men fliken AKTIVERAS inte av piltangenterna: en flik är en
 * adress, och automatisk aktivering hade skickat en förfrågan per nedtryckning
 * — en hållen piltangent hade hamrat servern. `Enter` följer länken, som för
 * varje annan länk. Det är WAI-ARIA:s "manual activation", och skälet är
 * konkret här och inte principiellt.
 *
 * `aria-controls` sätts inte: den pekar ut en panel i SAMMA dokument, och en
 * flik här är en egen sida. `aria-selected` sätts däremot på varje flik — även
 * `false` — för det är så en skärmläsare vet vilken som är vald.
 *
 * **Fokusringen är `--color-focus` och får aldrig tas bort**
 * ([[ADR-0042 Designsystemet]] § Beslut): `outline-none` utan en ring som tar
 * över lämnar fokus osynligt för den som tabbar, och river arbetet i issue 68a
 * och 68b. Här är den `focus-visible:`, som i knappen och de fyra
 * kontrollerna: en flik man klickar på behöver ingen ring, en man tabbar till
 * behöver den.
 *
 * **Raden ritas som mappflikar** (issue 1310). Aktiv flik: `bg-surface`, ram
 * på ovansidan och sidorna men ingen nedtill, och en accentlist överst; övriga
 * ligger på `bg-surface-sunken`. Radens underkant är en bakgrundsgradient med
 * hårda stopp på `<ul>` och inte en `border-b` eller `shadow-[…]` (den senare
 * fäller YtornaTest): den aktiva fliken täcker linjen genom att nå radens
 * botten och behöver inte gå utanför raden med `-mb-px`, vilket hade klippts
 * av `overflow-x-auto` under `md:`. De inaktiva flikarna har en egen
 * nederkant (`border-b-border`), annars täcker deras bakgrund gradientens
 * linje och raden tappar sin baslinje under dem. `<li>` är `flex` så att fliken fyller hela
 * radhöjden. Det förutsätter att sidan under raden är `surface`.
 *
 * Träffytan är `min-h-11` — 44 px ur issue 68a § Beslut 3.
 *
 * **Raden skrollar i sidled på en telefon och bryter över `md:`** (issue 151).
 * Den bröt rader på båda sidor om brytpunkten förut, och på en telefon blev
 * itemets sju flikar tre rader ovanför innehållet — samma vägg som den fällda
 * menyn en gång var svaret på. Över `md:` finns bredden, och där bryter bandet
 * som förut; under den skrollar det, och etiketten står kvar på en rad
 * (`whitespace-nowrap`) i stället för att radbrytas inuti fliken.
 */
const props = defineProps({
    /*
     * Flikarna i ritad ordning: `{ key, label, href, count }`. `key` är
     * Vue-nyckeln och ingenting annat, `label` är färdig text ur `lang/`,
     * `href` en adress, och `count` ett tal eller `null`.
     */
    tabs: { type: Array, required: true },
    /* Tablistens tillgängliga namn, ur `lang/` hos anroparen. */
    label: { type: String, required: true },
    /*
     * Förhämtning redan när raden monteras, inte bara vid hovring — se issue
     * 277 § Beslut 3. Förvalet är av: en flikrad kan peka på tunga sidor, och
     * den som sätter proppen säger uttryckligen att förhämtningen är värd
     * förfrågningarna. Itemets flikrad sätter den därför aldrig — dess flikar
     * går alla till `ItemController::show()`, webbens tyngsta sida.
     */
    prefetchOnMount: { type: Boolean, default: false },
    /*
     * Behåll sidans skrollposition vid ett flikbyte — se [[M174 Flikraden på
     * itemets sida]] och [[ADR-0068 Itemets sida och skapandet]]
     * § Tillägg 2026-12-18. Förvalet är av: containerns flikrad leder till olika sidor
     * med egen hjälte och övriga anropare behåller sitt beteende (tilläggspunkt
     * 8). Itemets flikrad sätter den, eftersom ett flikbyte där är samma sida
     * och inte ska kasta läsaren upp till hjälten och bilden.
     */
    preserveScroll: { type: Boolean, default: false },
});

const page = usePage();

/* Den aktiva fliken, läst ur adressen — regeln bor i `activeTab.js`. */
const activeKey = computed(() => activeTabKey(props.tabs, page.url));

const activeIndex = computed(() => props.tabs.findIndex((tab) => tab.key === activeKey.value));

const isActive = (tab) => tab.key === activeKey.value;

/*
 * Räknaren har ett tak: 1–9 visas som de är, från 10 visas `9+`. Regeln bor
 * här och inte hos anroparen, så den gäller varje flikrad. Den synliga brickan
 * göms för skärmläsaren när talet är kapat, och det exakta talet står i en
 * `sr-only`-span bredvid.
 */
const COUNT_CAP = 9;

const isCapped = (tab) => tab.count > COUNT_CAP;

const countLabel = (tab) => (isCapped(tab) ? `${COUNT_CAP}+` : tab.count);

/*
 * Bara EN flik är tabbbar. Saknar adressen en träff — en sida under en flik
 * som ännu inte finns — är den första tabbbar i stället: annars hade hela
 * raden varit onåbar med tangentbord, och en navigation ingen når är samma
 * sak som ingen navigation.
 */
const isTabbable = (index) => index === (activeIndex.value === -1 ? 0 : activeIndex.value);

/*
 * DOM-noderna, inte valet. `tabElements` bär de renderade länkarna och
 * ingenting om vilken som gäller — den frågan besvaras av `activeKey` ovan.
 */
const tabElements = ref([]);

function setTabElement(element, index) {
    tabElements.value[index] = element;
}

function focusTab(index) {
    const element = tabElements.value[index];

    (element?.$el ?? element)?.focus();
}

/*
 * Piltangenterna flyttar fokus och snurrar vid ändarna: sista fliken följs av
 * den första, som i varje annan tablist. Allt annat — `Tab` inräknat — lämnas
 * till webbläsaren, och det är därför `Tab` lämnar raden.
 */
function onKeydown(event, index) {
    const last = props.tabs.length - 1;
    let target = null;

    if (event.key === 'ArrowRight') {
        target = index === last ? 0 : index + 1;
    } else if (event.key === 'ArrowLeft') {
        target = index === 0 ? last : index - 1;
    } else if (event.key === 'Home') {
        target = 0;
    } else if (event.key === 'End') {
        target = last;
    }

    if (target === null) {
        return;
    }

    event.preventDefault();
    focusTab(target);
}
</script>

<template>
    <ul
        role="tablist"
        :aria-label="label"
        class="flex flex-nowrap gap-x-1 overflow-x-auto bg-linear-to-t from-border from-[1px] to-transparent to-[1px] md:flex-wrap md:overflow-x-visible"
    >
        <li v-for="(tab, index) in tabs" :key="tab.key" class="flex" role="presentation">
            <Link
                :ref="(element) => setTabElement(element, index)"
                :href="tab.href"
                :preserve-scroll="preserveScroll"
                :prefetch="prefetchOnMount ? ['mount', 'hover'] : 'hover'"
                role="tab"
                :aria-selected="isActive(tab) ? 'true' : 'false'"
                :tabindex="isTabbable(index) ? 0 : -1"
                class="inline-flex min-h-11 items-center gap-2 whitespace-nowrap rounded-t-md border border-t-2 px-3 text-body outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                :class="
                    isActive(tab)
                        ? 'border-border border-b-0 border-t-accent bg-surface font-medium text-ink'
                        : 'border-transparent border-b-border bg-surface-sunken text-ink-muted hover:bg-surface-muted hover:text-ink'
                "
                @keydown="onKeydown($event, index)"
            >
                {{ tab.label }}

                <template v-if="tab.count !== null && tab.count !== undefined">
                    <UiBadge :aria-hidden="isCapped(tab) ? 'true' : null">{{ countLabel(tab) }}</UiBadge>
                    <span v-if="isCapped(tab)" class="sr-only">{{ tab.count }}</span>
                </template>
            </Link>
        </li>
    </ul>
</template>
