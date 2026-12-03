<script setup>
import { computed, ref, useId } from 'vue';
import UiCard from './UiCard.vue';
import UiIcon from './UiIcon.vue';
import ItemStructureTree from './ItemStructureTree.vue';
import { useTranslations } from '../composables/useTranslations.js';
import { filterTree } from '../support/structureTree.js';

/*
 * Strukturen, vänsterpanelen i trepanelslayouten — se
 * resources/js/pages/Containers/Items/Show.vue, issue 103 ·
 * [[M17 Designsystemet]] § 103 och [[ADR-0041 Itemets vy]] § Beslut.
 *
 * **Panelen ställer ingen fråga.** Trädet kommer färdigt i `nodes`, ur
 * App\Actions\Item\ResolveItemTree (issue 94), och den här filen vandrar inte
 * i grafen, sorterar inte om en nivå och räknar ingenting: en panel som
 * byggde en egen upplösning vore den andra regeln [[ADR-0041 Itemets vy]]
 * byggde en gemensam rotregel för att slippa.
 *
 * **Ramen är `UiCard`** (issue 99), som varje annan panel på ytan: rubriken är
 * kortets rubrikrad, och panelen bär ingen egen markup för kant, yta eller
 * radie.
 *
 * **Ytan fälls ihop med `<details>` och inte med en `v-if`** — samma val och
 * samma skäl som AccessLevelField: en utfällbar yta är en yta man kan fälla
 * upp med tangentbordet, och `<summary>` är tabbbar av sig själv. På en smal
 * skärm staplas panelerna, och då går trädet att fälla undan i stället för att
 * stå i vägen för itemet; över `md:` står panelerna sida vid sida och ytan är
 * öppen som förut. Den är öppen i källan (`open`) med flit: en panel som
 * startade fälld hade gömt trädet på den breda skärmen, där bilden visar det.
 * Under `md:` har trädet ett höjdtak och skrollar i stället för att skjuta
 * itemet nedanför sig — en öppen `<details>` utan tak är i praktiken den egna
 * sida staplingen inte får vara, eftersom hela containerns träd då står mellan
 * användaren och itemet vid varje sidladdning. `overflow-x` rörs inte;
 * `md:` är fortfarande enda brytpunkten.
 *
 * **Sedan issue 335 ([[ADR-0068 Itemets sida och skapandet]] § 2) har panelen
 * två skepnader.** Under `lg:` är den en utfällbar rad ovanför itemet, hopfälld
 * från början (`<details>` utan `open`). Från `lg:` är den en sidopanel som
 * fälls ihop till en smal list med en knapp, och listen fäller ut den igen.
 * Valet ägs av sidan (`collapsed`, `toggle`): rutnätets spår beror på det,
 * och sidan sparar det i `localStorage`. Panelen läser och skriver ingen
 * lagring själv. Skepnaderna ritas båda och väljs med klasser, samma sätt som
 * förekomstpanelen; den som inte syns är `display: none` och därmed ur
 * tabbordningen.
 *
 * **Växeln *Expand all*** (issue 592 · [[ADR-0068 Itemets sida och
 * skapandet]] § Tillägg 2026-12-02) står i rubrikraden i båda skepnaderna:
 * i sidopanelens `#action` före knappen som fäller ihop panelen, och i raden
 * under `lg:` utanför `<details>`. Den är en `<button>` med `aria-pressed` —
 * läget är en växling och inte en utfällning — och ikonen `expand-all`.
 * Panelen ritar trädet med `collapsible` och skickar växeln vidare. **Sidan
 * äger valet**, som panelens hopfällning: panelen läser och skriver ingen
 * lagring själv. En ny `:key` per läge ritar om trädet när växeln byts, så
 * användarens egna fällningar nollställs mot det nya utgångsläget.
 *
 * **Ingen egen tom-text.** Ett tomt träd ritar ingenting — se
 * ItemStructureTree.vue — och panelen säger varken att containern är tom eller
 * att något dolts.
 *
 * **Filtret** (issue 593 · [[ADR-0068 Itemets sida och skapandet]] § Tillägg
 * 2026-12-02) går bara över trädet som redan kom i `nodes`: ingen fråga till
 * servern och ingen ny rutt. `filterTree` i support/structureTree.js lämnar
 * kvar träffarna och deras förfäder, och så länge fältet har text ritas trädet
 * med `expandAll` sann och en egen nyckel, så grenarna med träffar är
 * utfällda oavsett växeln. Ett tomt resultat får en rad om att inget matchar —
 * den avslöjar ingenting, eftersom filtret bara går över det användaren redan
 * får se (issue 73 § Beslut 6 gäller serverns svar). Escape tömmer fältet,
 * och filtret sparas inte.
 */
const props = defineProps({
    /* Trädet ur `structure`-proppen: `{ulid, name, children}` per nod. */
    nodes: { type: Array, required: true },
    containerUlid: { type: String, required: true },
    /* ULID:na längs den aktuella vägen, ur `paths` (issue 95). */
    activeTrail: { type: Array, required: true },
    /* Från `lg:`: panelen är hopfälld till en smal list. Sidan äger valet. */
    collapsed: { type: Boolean, default: false },
    /*
     * Växeln *Expand all*: sant fäller ut hela trädet, falskt visar rötterna
     * och vägen fram till det aktuella itemet. Sidan äger valet och sparar
     * det, så panelen får det färdigt.
     */
    expandAll: { type: Boolean, required: true },
});

defineEmits(['toggle', 'toggle-expand-all']);

const { t } = useTranslations();

/*
 * Filtrets tillstånd bor i panelen och sparas aldrig: det är en tillfällig vy
 * över det trädet som redan är hämtat, inte ett val som hör till containern
 * eller webbläsaren. `filterQuery` trimmas en gång, så att ett fält med bara
 * blanksteg beter sig som ett tomt.
 */
const filterText = ref('');
const filterQuery = computed(() => filterText.value.trim());
const filterActive = computed(() => filterQuery.value !== '');
const visibleNodes = computed(() => filterTree(props.nodes, filterQuery.value));
const noMatches = computed(() => filterActive.value && visibleNodes.value.length === 0);

/*
 * Två fält i DOM:en — raden under `lg:` och sidopanelen från `lg:` — och ett
 * delat id hade varit två element med samma. `useId()` ger panelens instans
 * sitt eget, och suffixet håller de två skepnaderna åtskilda.
 */
const uid = useId();
const mobileFilterId = `structure-filter-mobile-${uid}`;
const desktopFilterId = `structure-filter-desktop-${uid}`;

function clearFilterOnEscape(event) {
    if (event.key === 'Escape') {
        filterText.value = '';
    }
}
</script>

<template>
    <div class="min-w-0">
        <UiCard class="lg:hidden">
            <template #heading>{{ t('item.structure.heading') }}</template>

            <!--
                Växeln i raden under `lg:`, i kortets `#action` och utanför
                `<details>`, så att den går att trycka på även när raden är
                hopfälld.
            -->
            <template #action>
                <button
                    type="button"
                    :aria-pressed="expandAll ? 'true' : 'false'"
                    :aria-label="t('item.structure.expand_all')"
                    :title="t('item.structure.expand_all')"
                    class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-control text-ink-muted outline-none hover:bg-surface-sunken focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                    @click="$emit('toggle-expand-all')"
                >
                    <UiIcon name="expand-all" :size="16" class="h-4 w-4" />
                </button>
            </template>

            <details>
                <summary class="flex min-h-11 cursor-pointer items-center text-body text-ink-muted">
                    {{ t('item.structure.tree') }}
                </summary>

                <!--
                    Fältet står inuti den utfällbara ytan och före trädet, så
                    att det söker i det som står under det (issue 593).
                -->
                <input
                    :id="mobileFilterId"
                    v-model="filterText"
                    type="search"
                    :aria-label="t('item.structure.filter')"
                    :placeholder="t('item.structure.filter')"
                    class="mt-2 min-h-11 w-full rounded-control border border-border bg-surface px-3 text-body text-ink outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                    @keydown="clearFilterOnEscape"
                >

                <p v-if="noMatches" role="status" class="mt-2 text-body text-ink-muted">
                    {{ t('item.structure.no_matches') }}
                </p>

                <ItemStructureTree
                    class="mt-2 max-h-80 overflow-y-auto"
                    collapsible
                    :expand-all="filterActive ? true : expandAll"
                    :key="filterActive ? 'filter-' + filterQuery : (expandAll ? 'all' : 'trail')"
                    :nodes="visibleNodes"
                    :highlight="filterQuery"
                    :container-ulid="containerUlid"
                    :trail="[]"
                    :active-trail="activeTrail"
                />
            </details>
        </UiCard>

        <div class="hidden lg:block">
            <button
                v-if="collapsed"
                type="button"
                :aria-expanded="'false'"
                :aria-label="t('item.structure.panel_expand')"
                :title="t('item.structure.panel_expand')"
                class="flex min-h-11 w-full items-start justify-center rounded-card border border-border bg-surface py-3 text-ink-muted shadow-card outline-none hover:bg-surface-sunken focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                @click="$emit('toggle')"
            >
                <UiIcon name="chevron-right" :size="16" class="h-4 w-4" />
            </button>

            <UiCard v-else>
                <template #heading>{{ t('item.structure.heading') }}</template>
                <template #action>
                    <button
                        type="button"
                        :aria-pressed="expandAll ? 'true' : 'false'"
                        :aria-label="t('item.structure.expand_all')"
                        :title="t('item.structure.expand_all')"
                        class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-control text-ink-muted outline-none hover:bg-surface-sunken focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                        @click="$emit('toggle-expand-all')"
                    >
                        <UiIcon name="expand-all" :size="16" class="h-4 w-4" />
                    </button>

                    <button
                        type="button"
                        :aria-expanded="'true'"
                        :aria-label="t('item.structure.panel_collapse')"
                        :title="t('item.structure.panel_collapse')"
                        class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-control text-ink-muted outline-none hover:bg-surface-sunken focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                        @click="$emit('toggle')"
                    >
                        <UiIcon name="chevron-left" :size="16" class="h-4 w-4" />
                    </button>
                </template>

                <!-- Fältet står överst i kortet, före trädet (issue 593). -->
                <input
                    :id="desktopFilterId"
                    v-model="filterText"
                    type="search"
                    :aria-label="t('item.structure.filter')"
                    :placeholder="t('item.structure.filter')"
                    class="mb-3 min-h-11 w-full rounded-control border border-border bg-surface px-3 text-body text-ink outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                    @keydown="clearFilterOnEscape"
                >

                <p v-if="noMatches" role="status" class="mb-3 text-body text-ink-muted">
                    {{ t('item.structure.no_matches') }}
                </p>

                <ItemStructureTree
                    collapsible
                    :expand-all="filterActive ? true : expandAll"
                    :key="filterActive ? 'filter-' + filterQuery : (expandAll ? 'all' : 'trail')"
                    :nodes="visibleNodes"
                    :highlight="filterQuery"
                    :container-ulid="containerUlid"
                    :trail="[]"
                    :active-trail="activeTrail"
                />
            </UiCard>
        </div>
    </div>
</template>
