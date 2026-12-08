<script setup>
import { ref } from 'vue';
import LandingImage from './LandingImage.vue';
import { useTranslations } from '../../composables/useTranslations.js';

/*
 * Användningsområdena, se docs/Design/Landningssida.md § 2 och
 * [[ADR-0119 Startsidan och prissidan]] § 2 och § 8.
 *
 * **Ett område i taget, och ett klick på det valda stänger det.** `open` är
 * nyckeln eller `null`; knapparna är riktiga `<button>`-element med
 * `aria-expanded` och `aria-controls`, så tangentbordet (Enter och blanksteg)
 * och skärmläsaren når dem utan en egen hanterare.
 *
 * **Mobilen visar dem som ett band som skrollar i sidled.** Bandet är samma
 * mönster som flikraden i `UiTabs` (issue 151): under `md:` skrollar det i
 * sidled, över `md:` bryter det rader. Undantaget från GenomgangTest är
 * namngivet där, med den här filen och det här skälet.
 *
 * **Länken *Discover Mimers for your …* ritas inte.** Sidorna den pekar på
 * finns inte än (issuen § 2), och en länk till en 404 är sämre än ingen länk.
 *
 * **Bilden är ett område per kort.** *Projects* och *Something else* delar
 * bild enligt briefen § 6; filnamnen följer listan i issuen § 7.
 */
const { t } = useTranslations();

const open = ref(null);

const USE_CASES = [
    { key: 'home', image: 'use-home' },
    { key: 'vehicles', image: 'use-vehicles' },
    { key: 'boat', image: 'use-boat' },
    { key: 'summer_house', image: 'use-summer-house' },
    { key: 'projects', image: 'use-projects' },
    { key: 'something_else', image: 'use-projects', alt: 'use-something-else' },
];

function toggle(key) {
    open.value = open.value === key ? null : key;
}
</script>

<template>
    <div>
        <h2 class="font-serif text-3xl text-ink md:text-4xl">{{ t('landing.use_cases.heading') }}</h2>
        <p class="mt-3 text-ink-muted">{{ t('landing.use_cases.intro') }}</p>

        <!--
            Bandet: horisontellt under `md:` och radbrytande över det. Klassen
            `overflow-x-auto` är undantagen i GenomgangTest med den här filen
            och det här skälet — se provet *skrollar ingen sida i sidled*.
        -->
        <div class="mt-6 flex gap-2 overflow-x-auto pb-1 md:flex-wrap md:overflow-x-visible">
            <button
                v-for="useCase in USE_CASES"
                :key="useCase.key"
                type="button"
                :aria-expanded="open === useCase.key"
                :aria-controls="`use-case-panel-${useCase.key}`"
                class="inline-flex min-h-11 shrink-0 items-center rounded-pill border px-4 text-body font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2 motion-reduce:transition-none"
                :class="open === useCase.key ? 'border-success bg-success-soft text-success' : 'border-border bg-surface text-ink hover:bg-surface-sunken'"
                @click="toggle(useCase.key)"
            >
                {{ t(`landing.use_cases.items.${useCase.key}.label`) }}
            </button>
        </div>

        <!--
            Panelen ligger direkt under bandet. `v-show` och inte `v-if`: målet
            i `aria-controls` ska finnas också när panelen är stängd.
        -->
        <div
            v-for="useCase in USE_CASES"
            v-show="open === useCase.key"
            :id="`use-case-panel-${useCase.key}`"
            :key="useCase.key"
            class="mt-6 grid gap-6 rounded-card border border-border bg-surface p-6 md:grid-cols-2 md:items-center"
        >
            <div>
                <h3 class="font-serif text-2xl text-ink">{{ t(`landing.use_cases.items.${useCase.key}.heading`) }}</h3>
                <p class="mt-3 text-ink-muted">{{ t('landing.use_cases.panel_body') }}</p>
            </div>

            <LandingImage
                :name="useCase.image"
                :alt="t(`landing.images.${useCase.alt ?? useCase.image}`)"
                :width="1200"
                :height="900"
            />
        </div>
    </div>
</template>
