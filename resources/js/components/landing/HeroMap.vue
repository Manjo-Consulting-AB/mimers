<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import UiIcon from '../UiIcon.vue';
import { useTranslations } from '../../composables/useTranslations.js';

/*
 * Hjältens karta — M183 · issue #2654 · [[ADR-0132 Startsidans nya uttryck]]
 * § 2. Förlagan är docs/Design/startsida-skiss.html.
 *
 * Det man klickar på flyttar in i mitten, och det som hör till det läggs runt
 * om. En sak har egna grannar och är en knapp; en uppgift eller ett dokument är
 * ett löv och är en `<span>`. Dolda noder är `invisible`, så att varken
 * tangentbordet eller skärmläsaren når dem.
 *
 * Platserna skrivs direkt i DOM:en och går inte genom Vues reaktivitet: de
 * ändras i varje bildruta. Ritningen står still när kartan är utanför skärmen
 * och när fliken är dold, och görs bara en gång per klick när besökaren bett om
 * mindre rörelse.
 */
const NODES = {
    me: { drop: true, neighbours: ['home', 'volvo', 'freya', 'bathroom', 'pumps', 'recipes', 'moon'] },

    home: { image: 'use-home-thumb', neighbours: ['me', 'heat_pump', 'dishwasher', 'volvo', 'home_insurance', 'bathroom'] },
    volvo: { image: 'use-vehicles-thumb', neighbours: ['me', 'brake_discs', 'winter_tyres', 'renew_insurance', 'home', 'running_costs'] },
    freya: { image: 'use-boat-thumb', neighbours: ['me', 'launch', 'engine', 'winter_storage', 'service_yard'] },
    bathroom: { image: 'use-projects-thumb', neighbours: ['me', 'plumber', 'bathroom_drawings', 'home', 'tiles'] },
    pumps: { image: 'use-business-thumb', neighbours: ['me', 'supplier', 'pump_drawings', 'stock_count'] },
    recipes: { image: 'use-something-else-thumb', neighbours: ['me', 'meatballs', 'margin_notes', 'photos'] },
    moon: { image: 'moon-thumb', neighbours: ['me', 'vaccination', 'vet_visits', 'pet_passport'] },
    heat_pump: { icon: 'container', neighbours: ['home', 'heat_service', 'heat_manual', 'installer'] },
    dishwasher: { icon: 'container', neighbours: ['home', 'dishwasher_receipt', 'dishwasher_warranty', 'dishwasher_manual'] },
    winter_tyres: { icon: 'container', neighbours: ['volvo', 'tyre_change', 'tyre_receipt'] },
    engine: { icon: 'container', neighbours: ['freya', 'impeller', 'service_record', 'spare_parts'] },

    home_insurance: { icon: 'document' },
    brake_discs: { icon: 'document' },
    renew_insurance: { icon: 'calendar' },
    running_costs: { icon: 'cost' },
    launch: { icon: 'calendar' },
    winter_storage: { icon: 'cost' },
    service_yard: { icon: 'share' },
    plumber: { icon: 'cost' },
    bathroom_drawings: { icon: 'document' },
    tiles: { icon: 'cost' },
    supplier: { icon: 'share' },
    pump_drawings: { icon: 'document' },
    stock_count: { icon: 'calendar' },
    meatballs: { icon: 'document' },
    margin_notes: { icon: 'document' },
    photos: { icon: 'document' },
    vaccination: { icon: 'calendar' },
    vet_visits: { icon: 'cost' },
    pet_passport: { icon: 'document' },
    heat_service: { icon: 'calendar' },
    heat_manual: { icon: 'document' },
    installer: { icon: 'share' },
    dishwasher_receipt: { icon: 'document' },
    dishwasher_warranty: { icon: 'calendar' },
    dishwasher_manual: { icon: 'document' },
    tyre_change: { icon: 'calendar' },
    tyre_receipt: { icon: 'document' },
    impeller: { icon: 'calendar' },
    service_record: { icon: 'document' },
    spare_parts: { icon: 'cost' },
};

/* Turen går bara mellan grannar; skissens ordning. */
const TOUR = ['volvo', 'home', 'heat_pump', 'home', 'me', 'freya', 'engine', 'freya', 'me', 'moon', 'me', 'bathroom', 'me'];
const TOUR_STEP_MS = 4000;

/* Mitten ligger lite över kartans mitt, och grannarna på en ellips runt den. */
const CENTRE = { x: 0.5, y: 0.47 };
const RADIUS = { x: 0.38, y: 0.37 };

/* Linjen går till cirkelns mitt, som ligger så här långt över nodens. */
const CIRCLE_OFFSET = 12;

const { t } = useTranslations();

const current = ref('me');
// Startläget finns från första bildrutan, så att linjerna aldrig syns genom
// noder som ännu tonar in.
const shown = ref(new Set(['me', ...NODES.me.neighbours]));
const playing = ref(true);
const still = ref(false);
const map = ref(null);
const lines = ref(null);

const things = computed(() => Object.keys(NODES).filter((key) => NODES[key].neighbours));

const elements = {};
const labels = {};
const holes = {};
const places = Object.fromEntries(
    Object.keys(NODES).map((key, index) => [key, { ...CENTRE, targetX: 0.5, targetY: 0.5, angle: 0, phase: index * 2.4 }]),
);

let frame = 0;
let timer = 0;
let step = 0;
let onScreen = true;
let visibility = null;
let size = null;

function go(key) {
    const previous = current.value;
    const neighbours = NODES[key].neighbours;
    const origin = places[key];
    let back = neighbours.indexOf(previous);
    // Den förra mitten hamnar på motsatt sida mot där den klickade noden stod.
    const start = back >= 0 ? origin.angle + Math.PI : -Math.PI / 2;
    back = Math.max(back, 0);

    neighbours.forEach((neighbour, index) => {
        const place = places[neighbour];

        place.angle = start + ((index - back) * 2 * Math.PI) / neighbours.length;
        place.targetX = CENTRE.x + RADIUS.x * Math.cos(place.angle);
        place.targetY = CENTRE.y + RADIUS.y * Math.sin(place.angle);

        if (!shown.value.has(neighbour)) {
            place.x = origin.x;
            place.y = origin.y;
        }
    });

    origin.targetX = CENTRE.x;
    origin.targetY = CENTRE.y;

    current.value = key;
    shown.value = new Set([key, ...neighbours]);

    if (still.value) {
        nextTick(() => draw(0));
    }
}

const clamp = (value, half, size) => Math.max(half + 6, Math.min(size - half - 6, value));

/*
 * Dit noden ska. På en smal skärm räcker ellipsen inte alltid till: en granne
 * som annars hade hamnat under mitten, eller under en annan granne, flyttas
 * längre upp eller ned. `taken` är de rutor som redan fått sin plats.
 */
function aim(key, width, height, taken) {
    const place = places[key];
    const halfWidth = elements[key].offsetWidth / 2;
    const halfHeight = elements[key].offsetHeight / 2;
    const x = clamp(place.targetX * width, halfWidth, width);
    let y = clamp(place.targetY * height, halfHeight, height);
    // Mitten står först i listan; riktningen är bort från den.
    const away = taken.length && y < taken[0].y ? -1 : 1;

    taken.forEach((other) => {
        const clearY = halfHeight + other.halfHeight + 3;

        if (Math.abs(x - other.x) < halfWidth + other.halfWidth + 3 && Math.abs(y - other.y) < clearY) {
            y = clamp(other.y + away * clearY, halfHeight, height);
        }
    });

    taken.push({ x, y, halfWidth, halfHeight });

    return { x: x / width, y: y / height };
}

/* `ease` 1 ställer noden direkt på sin plats; annars glider den dit. */
function draw(time, ease = still.value ? 1 : 0.07) {
    if (!map.value) {
        return;
    }

    const width = map.value.clientWidth;
    const height = map.value.clientHeight;
    const points = {};
    const taken = [];

    shown.value.forEach((key) => {
        const place = places[key];
        const element = elements[key];

        const target = aim(key, width, height, taken);

        place.x += (target.x - place.x) * ease;
        place.y += (target.y - place.y) * ease;

        const halfWidth = element.offsetWidth / 2;
        const halfHeight = element.offsetHeight / 2;
        const floatX = still.value ? 0 : Math.sin(time / 1700 + place.phase) * 5;
        const floatY = still.value ? 0 : Math.cos(time / 2100 + place.phase) * 5;
        const x = clamp(place.x * width + floatX, halfWidth, width);
        const y = clamp(place.y * height + floatY, halfHeight, height);

        points[key] = { x, y, left: x - halfWidth, top: y - halfHeight };
        element.style.transform = `translate(${x - halfWidth}px, ${y - halfHeight}px)`;
    });

    const centre = points[current.value];
    let path = '';

    shown.value.forEach((key) => {
        if (key === current.value) {
            return;
        }

        const { x, y } = points[key];
        const end = NODES[key].neighbours ? y - CIRCLE_OFFSET : y;

        path += `M${centre.x} ${centre.y - CIRCLE_OFFSET}Q${(centre.x + x) / 2} ${centre.y} ${x} ${end}`;
    });

    lines.value.setAttribute('d', path);

    // Etiketterna klipps ur linjerna, så att ingen linje går genom en text.
    things.value.forEach((key) => {
        const hole = holes[key];
        const label = labels[key];
        const point = points[key];

        hole.setAttribute('x', point ? point.left + label.offsetLeft - 4 : 0);
        hole.setAttribute('y', point ? point.top + label.offsetTop - 1 : 0);
        hole.setAttribute('width', point ? label.offsetWidth + 8 : 0);
        hole.setAttribute('height', point ? label.offsetHeight + 2 : 0);
    });
}

function animate(time) {
    frame = 0;
    draw(time);
    start();
}

function start() {
    if (!frame && !still.value && onScreen && !document.hidden) {
        frame = requestAnimationFrame(animate);
    }
}

function halt() {
    cancelAnimationFrame(frame);
    frame = 0;
}

function onVisibilityChange() {
    if (document.hidden) {
        halt();
    } else {
        start();
    }
}

function tour() {
    if (!playing.value || !onScreen || document.hidden) {
        return;
    }

    let next = TOUR[step++ % TOUR.length];

    if (!NODES[current.value].neighbours.includes(next)) {
        next = current.value === 'me' ? 'volvo' : 'me';
        step = 0;
    }

    go(next);
}

// Ett klick tar över: turen startar inte av sig själv igen.
function pick(key) {
    playing.value = false;
    go(key);
}

onMounted(() => {
    still.value = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    go('me');

    nextTick(() => {
        draw(0, 1);
        start();
    });

    // Storleken och typsnittet flyttar noderna även när ritningen står still.
    size = new ResizeObserver(() => draw(0));
    size.observe(map.value);
    document.fonts?.ready.then(() => draw(0));

    if (still.value) {
        return;
    }

    visibility = new IntersectionObserver((entries) => {
        onScreen = entries[entries.length - 1].isIntersecting;

        if (onScreen) {
            start();
        } else {
            halt();
        }
    });
    visibility.observe(map.value);

    document.addEventListener('visibilitychange', onVisibilityChange);
    timer = window.setInterval(tour, TOUR_STEP_MS);
});

onBeforeUnmount(() => {
    halt();
    window.clearInterval(timer);
    visibility?.disconnect();
    size?.disconnect();
    document.removeEventListener('visibilitychange', onVisibilityChange);
});
</script>

<template>
    <div>
        <div ref="map" role="group" :aria-label="t('landing.hero.map.label')" class="relative h-[520px] lg:h-[640px]">
            <svg aria-hidden="true" class="pointer-events-none absolute inset-0 h-full w-full">
                <mask id="hero-map-labels" maskUnits="userSpaceOnUse" x="0" y="0" width="100%" height="100%">
                    <rect width="100%" height="100%" fill="white" />
                    <rect v-for="key in things" :key="key" :ref="(element) => (holes[key] = element)" fill="black" />
                </mask>
                <path ref="lines" mask="url(#hero-map-labels)" fill="none" stroke-width="1.5" class="stroke-landing-mist/70" />
            </svg>

            <template v-for="(node, key) in NODES" :key="key">
                <button
                    v-if="node.neighbours"
                    :ref="(element) => (elements[key] = element)"
                    type="button"
                    :aria-current="key === current ? 'true' : undefined"
                    class="group absolute left-0 top-0 grid min-h-11 cursor-pointer justify-items-center gap-[7px] whitespace-nowrap rounded-card font-medium leading-tight text-ink transition-opacity duration-500 will-change-transform focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-focus motion-reduce:transition-none"
                    :class="[
                        shown.has(key) ? 'visible opacity-100' : 'invisible opacity-0',
                        key === current ? 'z-20 text-lg sm:text-xl' : 'z-10 text-body',
                    ]"
                    @click="pick(key)"
                >
                    <span
                        class="grid place-items-center overflow-hidden rounded-full bg-landing-moss transition-[width,height,box-shadow] duration-700 motion-reduce:transition-none"
                        :class="[
                            key === current
                                ? 'h-28 w-28 shadow-[0_0_0_4px_var(--color-landing-deep),0_0_0_7px_var(--color-landing-sun)] sm:h-[148px] sm:w-[148px]'
                                : 'h-[54px] w-[54px] shadow-[0_0_0_3px_var(--color-landing-deep),0_0_0_4.5px_var(--color-landing-mist)] group-hover:shadow-[0_0_0_3px_var(--color-landing-deep),0_0_0_6px_var(--color-landing-sun)] sm:h-[66px] sm:w-[66px]',
                            node.drop ? 'bg-surface' : '',
                        ]"
                    >
                        <img v-if="node.image" :src="`/images/landing/${node.image}.webp`" alt="" class="h-full w-full object-cover" />
                        <!-- Droppen ur varumärkets symbol, på vit botten. -->
                        <svg v-else-if="node.drop" viewBox="50 92 54 76" aria-hidden="true" class="h-[42%]">
                            <path d="M77 98C72 108 56 127 56 140 56 153 65 163 77 163S98 153 98 140C98 127 82 108 77 98Z" fill="#368FD8" />
                        </svg>
                        <UiIcon v-else :name="node.icon" :size="24" />
                    </span>
                    <span :ref="(element) => (labels[key] = element)">{{ t(`landing.hero.map.nodes.${key}`) }}</span>
                </button>

                <span
                    v-else
                    :ref="(element) => (elements[key] = element)"
                    class="absolute left-0 top-0 z-10 flex items-center gap-[7px] whitespace-nowrap rounded-pill bg-surface px-3 py-2 text-meta font-medium leading-tight text-landing-deep transition-opacity duration-500 will-change-transform motion-reduce:transition-none sm:text-[13px]"
                    :class="shown.has(key) ? 'visible opacity-100' : 'invisible opacity-0'"
                >
                    <UiIcon :name="node.icon" :size="16" class="text-landing-moss" />
                    {{ t(`landing.hero.map.nodes.${key}`) }}
                </span>
            </template>
        </div>

        <div class="flex items-center justify-end gap-2 text-body text-ink-muted lg:pr-6">
            <span>{{ t('landing.hero.map.hint') }}</span>
            <button
                v-if="!still"
                type="button"
                class="min-h-11 cursor-pointer rounded-control px-3 text-ink underline underline-offset-4 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
                @click="playing = !playing"
            >
                {{ playing ? t('landing.hero.map.pause') : t('landing.hero.map.play') }}
            </button>
        </div>
    </div>
</template>
