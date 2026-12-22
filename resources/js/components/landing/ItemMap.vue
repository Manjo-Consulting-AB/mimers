<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { useTranslations } from '../../composables/useTranslations.js';
import UiIcon from '../UiIcon.vue';
import ScreenCrop from './ScreenCrop.vue';

/*
 * Kartan i *Everything connected* — M183 · issue #2657 ·
 * [[ADR-0132 Startsidans nya uttryck]] § 5. Bilen står i mitten, sex delar runt
 * den öppnar sin skärmbild större, och fem relaterade saker hänger runt om.
 *
 * **Det är en karta på alla bredder**, aldrig en lista under bilen. Varje
 * etikett har två lägen i procent av ytan, ett under `lg:` (`small`) och ett
 * över (`at`), och läget gäller etikettens mittpunkt. Under `lg:` är ytan högst
 * 520 px bred och delarna bara sitt namn. Över `lg:` hålls ett kort inom ytan
 * även när procenten hade lagt det utanför (`--half` är halva kortets bredd).
 *
 * **Linjerna ligger bakom allt** och går till varje etiketts mitt: hela till
 * delarna, streckade till sakerna. De är böjda på en bred yta och raka på en
 * smal. Lägena läses ur DOM:en och räknas om när ytan byter storlek.
 *
 * **Varje del öppnas större i en dialog**, med samma utsnitt som skärmbilden
 * alltid haft (se `ScreenCrop.vue`), och en rad i dialogen byter del utan att
 * stänga. Det finns en enda `<dialog>`. Ett klick utanför stänger den bara där
 * webbläsaren stöder `closedby`, eftersom `GenomgangTest` inte tillåter
 * `@click` på dialogen själv. Esc och stängknappen fungerar överallt, och fokus
 * går tillbaka till knappen som öppnade dialogen.
 */
const PARTS = [
    { key: 'details', name: 'product-details', x: 100, y: 300, w: 940, h: 360, at: [14, 17], small: [17, 23] },
    { key: 'documents', name: 'product-documents', x: 100, y: 5, w: 940, h: 810, at: [86, 17], small: [82, 23] },
    { key: 'costs', name: 'product-costs', x: 100, y: 620, w: 940, h: 330, at: [10, 50], small: [11, 50] },
    { key: 'tasks', name: 'product-tasks', x: 100, y: 5, w: 940, h: 965, at: [90, 50], small: [89, 50] },
    { key: 'history', name: 'product-history', x: 100, y: 510, w: 940, h: 490, at: [14, 83], small: [17, 77] },
    { key: 'relations', name: 'product-relations-focus', x: 180, y: 150, w: 1240, h: 700, at: [86, 83], small: [82, 77] },
];

const THINGS = [
    { key: 'roof_box', at: [38, 7], small: [29, 5] },
    { key: 'winter_tyres', at: [62, 7], small: [71, 5] },
    { key: 'garage', at: [35, 93], small: [20, 96] },
    { key: 'ev_charger', at: [50, 97], small: [50, 87] },
    { key: 'boat_trailer', at: [65, 93], small: [79, 96] },
];

/* Under `lg:` är ytan högst så här bred, och linjerna är då raka. */
const NARROW_MAX = 520;

const place = ({ at, small }) => ({ '--x': `${at[0]}%`, '--y': `${at[1]}%`, '--mx': `${small[0]}%`, '--my': `${small[1]}%` });

const { t } = useTranslations();

const map = ref(null);
const car = ref(null);
const lines = ref([]);
const dialogElement = ref(null);
const shown = ref(null);
let trigger = null;
let size = null;

function draw() {
    if (!map.value) {
        return;
    }

    const area = map.value.getBoundingClientRect();
    const middle = (element) => {
        const box = element.getBoundingClientRect();

        return [box.left - area.left + box.width / 2, box.top - area.top + box.height / 2];
    };
    const [cx, cy] = middle(car.value);

    lines.value = [...map.value.querySelectorAll('[data-node]')].map((element) => {
        const [x, y] = middle(element);
        const bend = (cx + x) / 2;

        return {
            key: element.dataset.node,
            dashed: element.tagName !== 'BUTTON',
            d: area.width > NARROW_MAX ? `M${cx} ${cy}C${bend} ${cy} ${bend} ${y} ${x} ${y}` : `M${cx} ${cy}L${x} ${y}`,
        };
    });
}

/* På en smal skärm skrollar raden, och den valda delen ska synas. */
function reveal() {
    dialogElement.value?.querySelector('[aria-pressed="true"]')?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
}

async function show(part) {
    shown.value = part;
    await nextTick();
    reveal();
}

async function enlarge(part, event) {
    trigger = event.currentTarget;
    shown.value = part;
    await nextTick();
    dialogElement.value?.showModal();
    reveal();
}

function onClosed() {
    shown.value = null;
    trigger?.focus();
}

onMounted(() => {
    size = new ResizeObserver(draw);
    size.observe(map.value);
    // Typsnittet ändrar etiketternas mått utan att ytan byter storlek.
    document.fonts?.ready.then(draw);
});

onBeforeUnmount(() => {
    size?.disconnect();
});
</script>

<template>
    <div>
        <div ref="map" class="relative mx-auto h-[540px] max-w-[520px] lg:h-[690px] lg:max-w-none">
            <svg aria-hidden="true" fill="none" class="pointer-events-none absolute inset-0 h-full w-full stroke-ink">
                <path
                    v-for="line in lines"
                    :key="line.key"
                    :d="line.d"
                    :stroke-width="line.dashed ? 1.5 : 2.5"
                    :stroke-dasharray="line.dashed ? '3 6' : undefined"
                />
            </svg>

            <!-- Bilen och namnet. Att bilden är en annan bil är medvetet (§ 5). -->
            <div class="absolute left-1/2 top-1/2 flex -translate-x-1/2 -translate-y-1/2 flex-col items-center">
                <div ref="car" class="h-[154px] w-[154px] overflow-hidden rounded-full border-[5px] border-ink lg:h-[280px] lg:w-[280px] lg:border-[7px]">
                    <img
                        src="/images/landing/use-vehicles.webp"
                        :alt="t('landing.images.use-vehicles')"
                        loading="lazy"
                        decoding="async"
                        class="h-full w-full origin-[58%_50%] scale-125 object-cover object-[58%_50%]"
                    />
                </div>
                <span class="relative -mt-[18px] whitespace-nowrap rounded-pill bg-ink px-3.5 pb-[5px] pt-[7px] font-serif text-xl font-medium leading-tight text-surface lg:-mt-6 lg:px-5 lg:pb-[7px] lg:pt-[9px] lg:text-[28px]">
                    {{ t('landing.product.car') }}
                </span>
            </div>

            <button
                v-for="part in PARTS"
                :key="part.key"
                type="button"
                aria-haspopup="dialog"
                :data-node="part.key"
                :style="place(part)"
                class="absolute left-(--mx) top-(--my) flex min-h-11 min-w-11 -translate-x-1/2 -translate-y-1/2 cursor-zoom-in items-center justify-center whitespace-nowrap rounded-pill bg-surface px-[clamp(8px,calc(10vw_-_24px),14px)] text-[clamp(14px,4.4vw,16px)] font-semibold text-ink transition-[box-shadow,translate] duration-200 hover:ring-3 hover:ring-ink focus-visible:outline-3 focus-visible:outline-offset-3 focus-visible:outline-focus motion-reduce:transition-none lg:left-[clamp(var(--half),var(--x),calc(100%_-_var(--half)))] lg:top-(--y) lg:block lg:w-[clamp(200px,18.5vw,236px)] lg:whitespace-normal lg:rounded-card lg:px-[18px] lg:py-4 lg:text-left lg:text-[17px] lg:[--half:clamp(100px,9.25vw,118px)] lg:hover:-translate-y-[calc(50%+3px)]"
                @click="enlarge(part, $event)"
            >
                <span class="lg:flex lg:items-center lg:justify-between lg:gap-2">
                    {{ t(`landing.product.parts.${part.key}.label`) }}
                    <UiIcon name="fullscreen" :size="16" class="hidden shrink-0 lg:block" />
                </span>
                <span class="mt-[3px] hidden text-sm font-normal text-ink-muted lg:block">
                    {{ t(`landing.product.parts.${part.key}.line`) }}
                </span>
            </button>

            <span
                v-for="thing in THINGS"
                :key="thing.key"
                :data-node="thing.key"
                :style="place(thing)"
                class="absolute left-(--mx) top-(--my) -translate-x-1/2 -translate-y-1/2 whitespace-nowrap rounded-pill border-[1.5px] border-ink bg-landing-sun px-[11px] py-[5px] text-sm font-medium text-ink lg:left-(--x) lg:top-(--y) lg:px-3.5 lg:py-1.5"
            >
                {{ t(`landing.product.things.${thing.key}`) }}
            </span>
        </div>

        <p class="mt-6 text-center text-title font-normal text-ink">{{ t('landing.product.wink') }}</p>

        <dialog
            ref="dialogElement"
            closedby="any"
            aria-labelledby="item-map-title"
            class="m-auto max-h-[calc(100dvh-2rem)] w-[min(980px,calc(100vw-2rem))] max-w-[calc(100vw-2rem)] overflow-auto rounded-card bg-surface p-3 text-ink backdrop:bg-landing-deep/85"
            @close="onClosed"
        >
            <template v-if="shown">
                <div class="mb-2 flex items-center justify-between gap-3">
                    <h3 id="item-map-title" class="font-serif text-2xl font-medium tracking-tight">
                        {{ t(`landing.product.parts.${shown.key}.label`) }}
                    </h3>
                    <button
                        type="button"
                        autofocus
                        :aria-label="t('landing.product.parts.close')"
                        class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-control text-ink-muted hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
                        @click="dialogElement?.close()"
                    >
                        <UiIcon name="close" />
                    </button>
                </div>

                <div role="group" :aria-label="t('landing.product.parts.switch')" class="mb-2 flex gap-1.5 overflow-x-auto p-1">
                    <button
                        v-for="part in PARTS"
                        :key="part.key"
                        type="button"
                        :aria-pressed="part.key === shown.key ? 'true' : 'false'"
                        class="min-h-11 shrink-0 cursor-pointer rounded-pill px-4 text-title focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                        :class="part.key === shown.key ? 'bg-landing-sun font-semibold' : 'hover:bg-surface-muted'"
                        @click="show(part)"
                    >
                        {{ t(`landing.product.parts.${part.key}.label`) }}
                    </button>
                </div>

                <ScreenCrop
                    :key="shown.key"
                    :name="shown.name"
                    :x="shown.x"
                    :y="shown.y"
                    :w="shown.w"
                    :h="shown.h"
                    :alt="t(`landing.product.parts.${shown.key}.alt`)"
                    enlarged
                />
            </template>
        </dialog>
    </div>
</template>
