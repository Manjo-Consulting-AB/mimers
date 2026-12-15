<script setup>
import UiIcon from './UiIcon.vue';

/*
 * Ramen kring en panel på containerns översikt, se
 * [[ADR-0126 Översiktens fria rutnät]] § 7.
 *
 * Utanför redigeringsläget ritar ramen bara innehållet. I läget har den en
 * streckad kant i `border-accent` och en rad överst med draghandtaget och
 * panelens namn. Handtaget är `.overview-tile-handle`: rutnätet börjar bara
 * dra härifrån (`dragAllowFrom`), och det är `aria-hidden` eftersom
 * tangentbordet kommer i issue 736. Innehållet är `inert` i läget, så att
 * panelens länkar och knappar inte går att använda och ett drag aldrig blir
 * ett klick.
 *
 * Ramen flyttar ingenting själv: rutnätet äger platsen och sidan äger listan.
 * Namnet kommer färdigt som propp, och ingen sträng står här.
 */
defineProps({
    panelKey: { type: String, required: true },
    /* Panelens rubrik, översatt av sidan. */
    name: { type: String, required: true },
    editing: { type: Boolean, default: false },
});
</script>

<template>
    <div
        class="flex h-full min-h-0 flex-col"
        :class="editing ? 'rounded-card border border-dashed border-accent' : ''"
        :data-panel="panelKey"
    >
        <div
            v-if="editing"
            class="flex items-center gap-2 rounded-t-card bg-surface-sunken px-3 py-2"
        >
            <span class="overview-tile-handle cursor-grab" aria-hidden="true"><UiIcon name="drag" /></span>
            <span class="font-medium">{{ name }}</span>
        </div>

        <div class="min-h-0 flex-1" :inert="editing">
            <slot />
        </div>
    </div>
</template>
