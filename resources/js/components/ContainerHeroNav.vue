<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import UiIcon from './UiIcon.vue';
import { activeTabKey } from './activeTab.js';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Containerns meny i hjälten, se M142 · issue #2243 ·
 * [[ADR-0050 Desktopdesignen]] § Uppföljning 2026-12-09 § 1–4.
 *
 * **Menyn är navigering och inte flikar.** Användare klickade i containerns
 * flikrad när de menade itemets egen meny, och på itemvyn stod två likadana
 * rader direkt efter varandra utan att någon sade vilken som hörde till
 * containern. I hjälten hör menyn synligt till containern, och flikraden under
 * hjälten ritas inte över `md:` (se `ContainerLayout.vue`).
 *
 * **Länkarna är `<nav>`-länkar, inte en tablist.** Den aktiva bär
 * `aria-current="page"` i stället för `role="tab"`, och det finns ingen
 * `tablist`, ingen `aria-selected` och ingen piltangentnavigering: en
 * `tablist` får bara innehålla flikar, och förstoringsglaset leder bort från
 * containern. `Tab` går genom länkarna i ordning, som genom varje annan
 * navigering.
 *
 * **Den aktiva fliken läses ur adressen med samma regel som `UiTabs`.** Regeln
 * bor i `activeTab.js` och ingenstans annars; en kopia här hade glidit isär
 * från flikraden under `md:`.
 *
 * **Varje länk har en ikon över etiketten.** Ikonnamnet kommer ur flikens
 * `icon`, som `ContainerLayout` slår upp ur sin tabell, och etiketten ur
 * `container.nav.<key>` via anroparen — ingen sträng i filen ([[ADR-0013
 * Språk och i18n]]).
 *
 * **Förstoringsglaset står sist och ersätter länken *Search in this
 * container*.** Det har ingen synlig text; `container.search_in_container` är
 * ikonens tillgängliga namn och tooltip. Det är ingen flik, markeras aldrig
 * som aktiv och förhämtas inte — `/search` är en tung sida och ett mål vid
 * sidan av containern.
 *
 * **Ytan är hjältens glas** i formen `on-image` ([[ADR-0057 Ikoner och
 * typsnitt]] § 6), som brickorna, `HeroCosts` och `HeroStorage`: ramen hämtas
 * ur `HeroStorage`s `on-image`-ton (`border-glass-border bg-glass`). Raden
 * skrollar i sidled när hjälten är smal och menyn inte får plats på en egen
 * rad; 44 px träffyta gäller varje länk (issue 68a § Beslut 3).
 *
 * **Länkarna fyller glasets höjd och har samma bredd**, eftersom `<nav>` är en
 * flexbehållare: `<ul>`, varje `<li>` och varje `<Link>` sträcks genom raden,
 * så över- och underkanten möter brickornas och lagringskortets, och pillen
 * byter inte storlek när man byter flik.
 */
const props = defineProps({
    /*
     * Flikarna i ritad ordning, i samma form som `UiTabs` får dem:
     * `{ key, label, href, icon }`. `icon` är ett rollnamn ur
     * `resources/js/icons/index.js`.
     */
    tabs: { type: Array, required: true },
    /* Menyns tillgängliga namn — containerns namn, ur anroparen. */
    label: { type: String, required: true },
    /* Adressen till sökningen i containern, byggd av anroparen. */
    searchHref: { type: String, required: true },
});

const page = usePage();

const { t } = useTranslations();

/* Samma regel som flikraden — se `activeTab.js`. */
const activeKey = computed(() => activeTabKey(props.tabs, page.url));

const isActive = (tab) => tab.key === activeKey.value;
</script>

<template>
    <nav
        :aria-label="label"
        class="flex max-w-full rounded-card border border-glass-border bg-glass p-2"
    >
        <ul class="flex min-w-0 flex-1 flex-nowrap gap-1 overflow-x-auto">
            <li v-for="tab in tabs" :key="tab.key" class="flex">
                <Link
                    :href="tab.href"
                    :prefetch="['mount', 'hover']"
                    :aria-current="isActive(tab) ? 'page' : null"
                    class="flex flex-1 min-h-11 min-w-24 flex-col items-center justify-center gap-2 whitespace-nowrap rounded-control px-4 py-2 text-body font-medium outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-inset"
                    :class="
                        isActive(tab)
                            ? 'bg-surface text-accent shadow-card'
                            : 'text-ink-on-accent hover:bg-ink-on-accent/10'
                    "
                >
                    <UiIcon :name="tab.icon" :size="24" />
                    {{ tab.label }}
                </Link>
            </li>

            <!--
                Förstoringsglaset, sist i menyn. Ingen synlig text:
                `container.search_in_container` är ikonens tillgängliga namn
                och tooltip. Länken är ingen flik, bär aldrig `aria-current`
                och förhämtas inte.
            -->
            <li class="flex">
                <Link
                    :href="searchHref"
                    class="flex flex-1 min-h-11 min-w-24 flex-col items-center justify-center gap-2 whitespace-nowrap rounded-control px-4 py-2 text-body font-medium text-ink-on-accent outline-none hover:bg-ink-on-accent/10 focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-inset"
                    :aria-label="t('container.search_in_container')"
                    :title="t('container.search_in_container')"
                >
                    <UiIcon name="search" :size="24" />
                </Link>
            </li>
        </ul>
    </nav>
</template>
