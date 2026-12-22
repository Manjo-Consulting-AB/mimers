<script setup>
import { ref } from 'vue';
import UiIcon from '../UiIcon.vue';
import IdeaVideo from './IdeaVideo.vue';
import LandingImage from './LandingImage.vue';
import BoatProof from './proofs/BoatProof.vue';
import BusinessProof from './proofs/BusinessProof.vue';
import HomeProof from './proofs/HomeProof.vue';
import ProjectsProof from './proofs/ProjectsProof.vue';
import SomethingElseProof from './proofs/SomethingElseProof.vue';
import VehiclesProof from './proofs/VehiclesProof.vue';
import { useTranslations } from '../../composables/useTranslations.js';

/*
 * Användningsområdena, se docs/Design/Landningssida.md § 2 och
 * [[ADR-0119 Startsidan och prissidan]] § 2 och § 8 samt
 * § Tillägg 2026-12-11.
 *
 * **Home är förvald, och ett område är alltid valt.** Ett klick på det valda
 * kortet gör ingenting. `?use=` i adressen väljer ett annat område, med
 * bindestreck i stället för understreck (`?use=something-else`); ett okänt
 * eller tomt värde ger Home. Sidan skrollar inte dit, och ett klick ändrar
 * inte adressen ([[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-17 punkt 1–2). Knapparna är riktiga `<button>`-element med
 * `aria-expanded` och `aria-controls`, så tangentbordet (Enter och blanksteg)
 * och skärmläsaren når dem utan en egen hanterare.
 *
 * **Korten bär en dekorativ miniatyr ovanför ikon och etikett**, efter förlagan
 * `docs/Design/what-matters.png` och [[ADR-0057 Ikoner och typsnitt]] § 1.
 * Miniatyren är `use-{område}-thumb.webp` och är dekorativ med `alt=""` och
 * `aria-hidden="true"`, eftersom etiketten står bredvid och knappen redan har
 * sitt namn. Under bilden står ikonen och etiketten på en rad; varje kort bär
 * sin roll i `icon`, och `UiIcon` ritar den högst tillåtna storleken, 24 px,
 * eftersom komponenten bara har 16, 20 och 24. Det valda kortet har samma
 * `border-success` och `bg-success-soft` som pillret hade förut, men texten
 * står kvar i `text-ink`. Pilen under det valda kortet är en roterad kvadrat
 * med kortets fyllning och kant, `aria-hidden` och bara dekoration — den ritas
 * i CSS och inte som `<svg>`, som `IkonerTest` fäller. Kortet har ingen
 * `overflow-hidden`: pilen sticker ut under det och skulle klippas.
 *
 * **Mobilen visar dem som ett band som skrollar i sidled.** Bandet är samma
 * mönster som flikraden i `UiTabs` (issue 151): under `md:` skrollar det i
 * sidled, över `md:` bryter det rader. Undantaget från GenomgangTest är
 * namngivet där, med den här filen och det här skälet.
 *
 * **Panelen bär liten rubrik, rubrik, krok och ett bevis ur `PROOFS`.** Bevisen
 * ritas av komponenterna under `components/landing/proofs/` och varierar per
 * område. Panelerna står i samma rutnätscell, och de som inte är valda är
 * `invisible`: ytan blir den högsta panelens, och sidan nedanför hoppar inte
 * vid flikbyte. `invisible` tar dem ur tillgänglighetsträdet och fokusordningen
 * men lämnar målet för `aria-controls` kvar. *Something else* bär sex förslag
 * vars kort visar en film i bildrutan, och bilden kommer tillbaka när ett annat
 * område väljs (ADR-0119 § Tillägg 2026-12-18).
 *
 * **Business ersätter Summer house** och står på samma plats, fjärde.
 * *Something else* har en egen bild sedan M152: en skål spaghetti med
 * köttbullar ([[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11 (4)
 * punkt 6).
 *
 * **Länken *Discover Mimers for your …* ritas inte.** Sidorna den pekar på
 * finns inte än (issuen § 2), och en länk till en 404 är sämre än ingen länk.
 */
defineProps({
    ideaVideos: { type: Array, default: () => [] },
});

const { t } = useTranslations();

const USE_CASES = [
    { key: 'home', icon: 'landing-home', image: 'use-home', eyebrow: true },
    { key: 'vehicles', icon: 'landing-vehicles', image: 'use-vehicles', eyebrow: true },
    { key: 'boat', icon: 'landing-boat', image: 'use-boat', eyebrow: true },
    { key: 'business', icon: 'landing-business', image: 'use-business', eyebrow: true },
    { key: 'projects', icon: 'landing-projects', image: 'use-projects', eyebrow: true },
    { key: 'something_else', icon: 'landing-something-else', image: 'use-something-else', eyebrow: true },
];

const PROOFS = {
    home: HomeProof,
    vehicles: VehiclesProof,
    boat: BoatProof,
    business: BusinessProof,
    projects: ProjectsProof,
};

/* `?use=something-else` för nyckeln `something_else`. */
function initialUseCase() {
    const value = new URLSearchParams(window.location.search).get('use');
    const match = USE_CASES.find((useCase) => useCase.key.replace('_', '-') === value);

    return match ? match.key : 'home';
}

const open = ref(initialUseCase());
const idea = ref(null);

function select(key) {
    if (key !== open.value) {
        idea.value = null;
    }

    open.value = key;
}
</script>

<template>
    <div>
        <h2 class="font-serif text-4xl leading-tight tracking-tight text-ink md:text-5xl font-medium text-balance">{{ t('landing.use_cases.heading') }}</h2>
        <p class="mt-3 text-ink-muted">{{ t('landing.use_cases.intro') }}</p>

        <!--
            Bandet: horisontellt under `md:` och radbrytande över det. Klassen
            `overflow-x-auto` är undantagen i GenomgangTest med den här filen
            och det här skälet — se provet *skrollar ingen sida i sidled*.
            `pb-4` ger pilen under det valda kortet luft nog att inte klippas
            av bandets `overflow-x-auto`.
        -->
        <div class="mt-6 flex gap-2 overflow-x-auto px-1 pt-1 pb-4 md:flex-wrap md:overflow-x-visible">
            <button
                v-for="useCase in USE_CASES"
                :key="useCase.key"
                type="button"
                :aria-expanded="open === useCase.key"
                :aria-controls="`use-case-panel-${useCase.key}`"
                class="relative flex min-h-11 w-40 shrink-0 flex-col items-stretch gap-2 rounded-card border p-2 text-body text-ink transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2 motion-reduce:transition-none md:grow md:basis-0"
                :class="open === useCase.key ? 'border-success bg-success-soft' : 'border-border bg-surface hover:bg-surface-sunken'"
                @click="select(useCase.key)"
            >
                <img
                    :src="`/images/landing/${useCase.image}-thumb.webp`"
                    alt=""
                    aria-hidden="true"
                    width="480"
                    height="300"
                    loading="lazy"
                    decoding="async"
                    class="aspect-[16/10] w-full rounded-control object-cover"
                />
                <span class="flex items-center gap-2 py-1">
                    <UiIcon :name="useCase.icon" :size="24" />
                    <span class="font-semibold">{{ t(`landing.use_cases.items.${useCase.key}.label`) }}</span>
                </span>

                <!--
                    Pilen: en roterad kvadrat vars mitt ligger på kortets
                    underkant. De två nedre kanterna bär kantfärgen och
                    fyllningen är kortets, så den ser ut som en del av det.
                    Bara det valda kortet ritar den.
                -->
                <span
                    v-if="open === useCase.key"
                    aria-hidden="true"
                    class="pointer-events-none absolute top-full left-1/2 h-3 w-3 -translate-x-1/2 -translate-y-1/2 rotate-45 border-r border-b border-success bg-success-soft"
                ></span>
            </button>
        </div>

        <!--
            Panelerna ligger direkt under bandet, staplade i samma rutnätscell.
            De som inte är valda är `invisible` i stället för `v-show`, så att
            ytan blir den högsta panelens: målet i `aria-controls` finns kvar
            också när panelen inte syns.
        -->
        <div class="mt-6 grid">
            <div
                v-for="useCase in USE_CASES"
                :id="`use-case-panel-${useCase.key}`"
                :key="useCase.key"
                class="col-start-1 row-start-1 grid overflow-hidden rounded-card border border-border bg-surface content-start md:grid-cols-12 md:content-stretch"
                :class="open === useCase.key ? '' : 'invisible'"
            >
                <!--
                    Fotot går ut till panelens kant; panelens hörn klipper det.
                    `content-start` under `md:`: utsträckta rader skulle annars
                    låta `aspect-[3/2]` räkna bredden ur höjden.
                -->
                <div class="aspect-[3/2] md:col-span-7 md:aspect-auto md:min-h-96">
                    <IdeaVideo v-if="useCase.key === 'something_else' && idea" :key="idea" :idea="idea" />
                    <LandingImage
                        v-else
                        :name="useCase.image"
                        :alt="t(`landing.images.${useCase.alt ?? useCase.image}`)"
                        extension="webp"
                        :width="1500"
                        :height="1000"
                        fill
                    />
                </div>

                <div class="p-6 md:col-span-5 md:self-center md:p-8">
                    <p v-if="useCase.eyebrow" class="text-meta font-semibold uppercase tracking-widest text-success">
                        {{ t(`landing.use_cases.items.${useCase.key}.eyebrow`) }}
                    </p>
                    <h3 class="mt-2 font-serif text-2xl text-ink">{{ t(`landing.use_cases.items.${useCase.key}.heading`) }}</h3>
                    <p class="mt-3 text-ink-muted">{{ t(`landing.use_cases.items.${useCase.key}.hook`) }}</p>
                    <SomethingElseProof
                        v-if="useCase.key === 'something_else'"
                        :videos="ideaVideos"
                        :selected="idea"
                        class="mt-6"
                        @select="idea = $event"
                    />
                    <component :is="PROOFS[useCase.key]" v-else-if="PROOFS[useCase.key]" class="mt-6" />
                </div>
            </div>
        </div>
    </div>
</template>
