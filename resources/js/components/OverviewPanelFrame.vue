<script setup>
import UiIcon from './UiIcon.vue';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Ramen kring en panel på containerns översikt, se
 * [[ADR-0126 Översiktens fria rutnät]] § 7.
 *
 * Utanför redigeringsläget ritar ramen bara innehållet. I läget har den en
 * streckad kant i `border-accent` och en rad överst med draghandtaget och
 * panelens namn. Handtaget är `.overview-tile-handle`: rutnätet börjar bara
 * dra härifrån (`dragAllowFrom`). Paketet ignorerar som förval drag från `a, button`, så sidan
 * undantar handtaget med `dragIgnoreFrom`. Handtaget är en knapp: piltangenterna säger
 * `move` och Skift med piltangenterna `resize`, med riktningen. Innehållet är `inert` i läget, så att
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

const { t } = useTranslations();

const emit = defineEmits(['move', 'resize', 'hide']);

const directions = {
    ArrowUp: 'up',
    ArrowDown: 'down',
    ArrowLeft: 'left',
    ArrowRight: 'right',
};

function onKeydown(event) {
    const direction = directions[event.key];

    if (!direction) {
        return;
    }

    event.preventDefault();
    emit(event.shiftKey ? 'resize' : 'move', direction);
}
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
            <button
                type="button"
                class="overview-tile-handle inline-flex min-h-11 min-w-11 cursor-grab items-center justify-center rounded-card focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent"
                :aria-label="t('container.overview.customize.handle', { panel: name })"
                aria-describedby="overview-customize-hint"
                :data-handle="panelKey"
                @keydown="onKeydown"
            >
                <UiIcon name="drag" />
            </button>
            <span class="font-medium">{{ name }}</span>
            <button
                type="button"
                class="ml-auto inline-flex min-h-11 min-w-11 items-center justify-center rounded-card focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent"
                :aria-label="t('container.overview.customize.hide', { panel: name })"
                @click="$emit('hide')"
            >
                <UiIcon name="close" />
            </button>
        </div>

        <div class="min-h-0 flex-1" :inert="editing">
            <slot />
        </div>
    </div>
</template>
