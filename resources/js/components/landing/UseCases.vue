<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import LandingImage from './LandingImage.vue';
import BoatProof from './proofs/BoatProof.vue';
import BusinessProof from './proofs/BusinessProof.vue';
import HomeProof from './proofs/HomeProof.vue';
import ProjectsProof from './proofs/ProjectsProof.vue';
import SomethingElseProof from './proofs/SomethingElseProof.vue';
import VehiclesProof from './proofs/VehiclesProof.vue';
import { useTranslations } from '../../composables/useTranslations.js';

/*
 * *What matters to you?* som fotoband, se [[ADR-0132 Startsidans nya uttryck]]
 * § 3 och förlagan `docs/Design/startsida-skiss.html`.
 *
 * **Vehicles är förvalt, och ett område är alltid valt.** `?use=` i adressen
 * väljer ett annat, med bindestreck i stället för understreck
 * (`?use=something-else`); ett okänt eller tomt värde ger Vehicles. Sidan
 * skrollar inte dit, och ett klick ändrar inte adressen. Knapparna är riktiga
 * `<button>`-element med `aria-expanded` och `aria-controls`, så
 * tangentbordet och skärmläsaren når dem utan en egen hanterare.
 *
 * **Över `md:` står fotona i en rad** och det valda är 5,2 gånger så brett.
 * Det valda visar liten rubrik, rubrik och krok, de andra bara etiketten.
 * Texten har en fast bredd, så att den inte bryts om medan fotot breder ut sig.
 *
 * **Under `md:` sveps bandet i sidled** och varje foto visar sin text. Det foto
 * som stannar i mitten blir valt, och ett tryck väljer och centrerar.
 * Centreringen skrollar bara bandet (`scrollTo` på det, aldrig
 * `scrollIntoView`), så sidan flyttar sig inte i höjdled. Undantaget från
 * GenomgangTest är namngivet där, med den här filen och det här skälet.
 *
 * **Texten ligger på en egen toning**, som når full täckning före första
 * raden. Fotots höjd och textens längd kan då inte flytta texten upp på en
 * ljus yta: vit text har minst 4,5:1 också på ritningsfotot.
 *
 * **Bevisen står under bandet, i samma rutnätscell.** De som inte är valda är
 * `invisible`: ytan blir den högsta panelens, och sidan nedanför hoppar inte.
 * `invisible` tar dem ur tillgänglighetsträdet och fokusordningen men lämnar
 * målet för `aria-controls` kvar.
 *
 * **Länken *Discover Mimers for your …* ritas inte.** Sidorna den pekar på
 * finns inte än, och en länk till en 404 är sämre än ingen länk.
 */
const { t } = useTranslations();

const USE_CASES = [
    { key: 'home', image: 'use-home' },
    { key: 'vehicles', image: 'use-vehicles' },
    { key: 'boat', image: 'use-boat' },
    { key: 'business', image: 'use-business' },
    { key: 'projects', image: 'use-projects' },
    { key: 'something_else', image: 'use-something-else' },
];

const PROOFS = {
    home: HomeProof,
    vehicles: VehiclesProof,
    boat: BoatProof,
    business: BusinessProof,
    projects: ProjectsProof,
    something_else: SomethingElseProof,
};

/* Hur länge bandet ska ha stått stilla innan det mittersta fotot väljs. */
const SETTLE_MS = 120;

/* `?use=something-else` för nyckeln `something_else`. */
function initialUseCase() {
    const value = new URLSearchParams(window.location.search).get('use');
    const match = USE_CASES.find((useCase) => useCase.key.replace('_', '-') === value);

    return match ? match.key : 'vehicles';
}

const open = ref(initialUseCase());
const fan = ref(null);

let settle = null;
let size = null;

/* Bandet sveps bara när det är bredare än sin ruta, alltså under `md:`. */
function slides() {
    return fan.value.scrollWidth > fan.value.clientWidth + 2;
}

function centre(key) {
    const button = fan.value.querySelector(`[data-use="${key}"]`);

    fan.value.scrollTo({ left: button.offsetLeft - (fan.value.clientWidth - button.offsetWidth) / 2, behavior: 'auto' });
}

function select(key) {
    open.value = key;

    if (slides()) {
        centre(key);
    }
}

function pickCentred() {
    if (!slides()) {
        return;
    }

    const middle = fan.value.getBoundingClientRect().left + fan.value.clientWidth / 2;
    const distance = (button) => {
        const box = button.getBoundingClientRect();

        return Math.abs(box.left + box.width / 2 - middle);
    };
    const nearest = [...fan.value.querySelectorAll('[data-use]')].reduce((best, button) => (distance(button) < distance(best) ? button : best));

    open.value = nearest.dataset.use;
}

function onScroll() {
    clearTimeout(settle);
    settle = setTimeout(pickCentred, SETTLE_MS);
}

/*
 * Observern anropas också en första gång, så det valda fotot centreras vid
 * start och igen när bredden ändras (vriden telefon).
 */
onMounted(() => {
    size = new ResizeObserver(() => {
        if (slides()) {
            centre(open.value);
        }
    });
    size.observe(fan.value);
});

onBeforeUnmount(() => {
    clearTimeout(settle);
    size?.disconnect();
});
</script>

<template>
    <div>
        <h2 class="font-serif text-4xl leading-tight tracking-tight text-ink md:text-5xl font-medium text-balance">{{ t('landing.use_cases.heading') }}</h2>

        <!--
            Bandet: en svepbar rad under `md:` och en rad utan skroll över det.
            Klassen `overflow-x-auto` är undantagen i GenomgangTest med den här
            filen och det här skälet.
        -->
        <div
            ref="fan"
            class="relative -mx-4 mt-11 flex h-[460px] snap-x snap-mandatory gap-2.5 overflow-x-auto px-4 md:mx-0 md:h-[560px] md:snap-none md:overflow-x-visible md:px-0"
            @scroll.passive="onScroll"
        >
            <button
                v-for="useCase in USE_CASES"
                :key="useCase.key"
                type="button"
                :data-use="useCase.key"
                :aria-expanded="open === useCase.key"
                :aria-controls="`use-case-panel-${useCase.key}`"
                class="group relative min-w-0 shrink-0 basis-4/5 snap-center overflow-hidden rounded-[18px] bg-landing-pine text-left text-white transition-[flex-grow] duration-[600ms] ease-[cubic-bezier(.3,.8,.3,1)] focus-visible:outline-none motion-reduce:transition-none md:shrink md:basis-0"
                :class="open === useCase.key ? 'md:grow-[5.2]' : 'md:grow'"
                @click="select(useCase.key)"
            >
                <span aria-hidden="true" class="absolute inset-0">
                    <LandingImage :name="useCase.image" alt="" extension="webp" :width="1500" :height="1000" fill />
                </span>
                <span aria-hidden="true" class="absolute inset-0 bg-[linear-gradient(transparent_20%,rgb(8_28_23/0.72)_62%,rgb(8_28_23/0.95))]"></span>

                <!--
                    Etiketten på ett smalt foto. Mellan `md:` och `lg:` står den
                    på höjden, eftersom fotot då är smalare än ordet.
                -->
                <span
                    class="absolute bottom-5 left-3 text-[17px] font-semibold opacity-0 md:max-lg:left-1/2 md:max-lg:-translate-x-1/2 md:max-lg:rotate-180 md:max-lg:whitespace-nowrap md:max-lg:[writing-mode:vertical-rl] lg:left-[clamp(12px,1.4vw,20px)] lg:text-[clamp(13px,1.25vw,17px)]"
                    :class="open === useCase.key ? '' : 'md:opacity-100'"
                >
                    {{ t(`landing.use_cases.items.${useCase.key}.label`) }}
                </span>

                <span
                    class="absolute inset-x-0 bottom-0 block bg-[linear-gradient(transparent,rgb(8_28_23/0.7)_6rem)] pt-24 pr-6 pb-7 pl-[22px] md:pl-7"
                    :class="
                        open === useCase.key
                            ? 'md:motion-safe:transition-opacity md:motion-safe:delay-300 md:motion-safe:duration-[400ms]'
                            : 'md:invisible md:opacity-0'
                    "
                >
                    <span class="block text-base md:w-[min(500px,40vw)]">
                        <span class="block">{{ t(`landing.use_cases.items.${useCase.key}.eyebrow`) }}</span>
                        <span class="mt-1 mb-3 block font-serif text-[clamp(28px,3vw,42px)] font-medium leading-[1.08] tracking-[-0.02em] text-balance">
                            {{ t(`landing.use_cases.items.${useCase.key}.heading`) }}
                        </span>
                        <span class="block">{{ t(`landing.use_cases.items.${useCase.key}.hook`) }}</span>
                    </span>
                </span>

                <!-- Fokusringen ligger överst och inuti, så att bandet inte klipper den. -->
                <span
                    aria-hidden="true"
                    class="pointer-events-none absolute inset-0 rounded-[18px] group-focus-visible:ring-4 group-focus-visible:ring-inset group-focus-visible:ring-landing-sun"
                ></span>
            </button>
        </div>

        <div class="mt-7 grid grid-cols-1">
            <div
                v-for="useCase in USE_CASES"
                :id="`use-case-panel-${useCase.key}`"
                :key="useCase.key"
                class="col-start-1 row-start-1 min-w-0"
                :class="open === useCase.key ? 'transition-opacity duration-[400ms] motion-reduce:transition-none' : 'invisible opacity-0'"
            >
                <component :is="PROOFS[useCase.key]" />
            </div>
        </div>
    </div>
</template>
