<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Helskärmen, se issue 575 · [[ADR-0111 Kartan i helskärm]] § 1, 4, 6 och 7.
 *
 * **Samma kartinstans, flyttad.** Slotten läggs i en `Teleport` till `body`,
 * och `disabled` stänger av flytten när läget inte är på. Vue flyttar samma
 * DOM-träd i stället för att montera om det, så zoom, position och fokus
 * finns kvar utan att någon kod sparar dem. Därför finns här varken `v-if`
 * eller en `key` som byts: båda hade rivit slotten och byggt den på nytt.
 *
 * **Bara från `md:`.** Lagret är appinternt och finns bara där kartan har
 * något att vinna på det: på mobilen använder kartan redan hela bredden.
 * `matchMedia` följer storleksändringar, så ett fönster som blir smalare
 * lämnar läget — adressen står kvar och `full=1` läses på nytt när fönstret
 * blir brett igen.
 *
 * **Lagret är en region och ingen dialog.** Skälen står i § 6: helskärmen är
 * samma sida i ett annat läge och inte en tillfällig uppgift ovanpå den.
 * Därför `role="region"` med ett namn, aldrig `role="dialog"` eller
 * `aria-modal`. Resten av appen hålls borta med `inert` på `#app`, som ligger
 * utanför lagret, och sidan bakom scrollar inte. Båda släpps i alla vägar ut:
 * när läget stängs, när komponenten avmonteras och när fönstret blir smalare
 * än `md:` — det sista följer av att `active` blir falskt.
 *
 * **Escape lyssnas på lagret.** Lyssnaren sitter här och inte på `window`, så
 * ett inre lager — förhandsvisningen — hinner hantera tangenten först (§ 7).
 * En öppen `<dialog>` inne i lagret stoppar inte tangenten själv, så
 * lyssnaren hoppar också över Escape när målet ligger i en öppen dialog.
 * Komponenten stänger ingenting själv: den säger till, och anroparen äger
 * adressen och fokus.
 */
const props = defineProps({
    /* Läget är på: adressen bär `full=1` och ytan är kartan. */
    fullscreen: { type: Boolean, default: false },
});

const emit = defineEmits(['close']);

const { t } = useTranslations();

/* Samma 768 px som Tailwinds `md:` — brytpunkten står på ett ställe. */
const MD = '(min-width: 768px)';

const wide = ref(false);

const active = computed(() => props.fullscreen && wide.value);

let media = null;

function follow(event) {
    wide.value = event.matches;
}

onMounted(() => {
    media = window.matchMedia(MD);
    wide.value = media.matches;
    media.addEventListener('change', follow);
});

/*
 * Inert och scroll låses medan lagret visas. `#app` ligger utanför lagret, så
 * tabbordningen och skärmläsaren når inte sidan bakom; det är webbläsarens
 * fokusfälla och ingen egen.
 */
function lock(on) {
    if (typeof document === 'undefined') {
        return;
    }

    const app = document.getElementById('app');

    if (app) {
        if (on) {
            app.setAttribute('inert', '');
        } else {
            app.removeAttribute('inert');
        }
    }

    document.documentElement.style.overflow = on ? 'hidden' : '';
}

watch(active, lock, { immediate: true, flush: 'post' });

onBeforeUnmount(() => {
    media?.removeEventListener('change', follow);
    media = null;

    lock(false);
});

function onKeydown(event) {
    /*
     * Under `md:` finns inget läge att lämna, och adressen ska stå kvar
     * (§ 5). Utan vakten skulle en Escape där ändå ta bort `full=1` ur
     * adressen genom anroparens `close`.
     */
    if (event.key !== 'Escape' || ! active.value) {
        return;
    }

    /*
     * Ett inre lager går före (§ 7). Escape som stänger en öppen `<dialog>` —
     * bekräftelserutan eller relationsformuläret — bubblar hit, och
     * helskärmen ska stanna när dialogen stängs. Samma sak om tangenten redan
     * är hanterad.
     */
    if (event.defaultPrevented || event.target?.closest?.('dialog[open]')) {
        return;
    }

    emit('close');
}
</script>

<template>
    <Teleport to="body" :disabled="!active">
        <div
            :role="active ? 'region' : null"
            :aria-label="active ? t('item.map.fullscreen_region') : null"
            :class="active ? 'fixed inset-0 z-50 flex flex-col overflow-y-auto bg-surface p-4' : ''"
            @keydown="onKeydown"
        >
            <slot />
        </div>
    </Teleport>
</template>
