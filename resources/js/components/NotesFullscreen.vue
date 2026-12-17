<script setup>
import { onBeforeUnmount, ref, watch } from 'vue';
import UiIcon from './UiIcon.vue';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Anteckningen i helskärm — M167 · issue 2484 ·
 * [[ADR-0127 Anteckningens verktyg]] § 3, efter mönstret i
 * ItemMapFullscreen.vue och [[ADR-0111 Kartan i helskärm]] § 6.
 *
 * **Samma DOM-träd, flyttat.** Slotten ligger i en `Teleport` till `body` och
 * `disabled` stänger av flytten när läget är av. Här finns varken `v-if` eller
 * en `key` som byts runt innehållet: utkastet, markören och autosparningen
 * följer med eftersom inget monteras om.
 *
 * **Lagret är en region och ingen dialog.** `#app` får `inert` och sidan bakom
 * scrollar inte; båda släpps när läget stängs och när komponenten avmonteras.
 * Till skillnad från kartan finns läget på alla bredder.
 *
 * **Escape lyssnas på lagret.** `[[`-listan stoppar tangenten själv när den är
 * öppen, så Escape som når hit är redan fri att stänga helskärmen. Komponenten
 * stänger inget själv: den säger till, och anroparen äger läget och fokus.
 */
const props = defineProps({
    /* Läget är på. */
    fullscreen: { type: Boolean, default: false },
});

const emit = defineEmits(['close']);

const { t } = useTranslations();

const closeButton = ref(null);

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

watch(() => props.fullscreen, lock, { immediate: true, flush: 'post' });

onBeforeUnmount(() => lock(false));

function onKeydown(event) {
    if (event.key !== 'Escape' || ! props.fullscreen) {
        return;
    }

    // Ett inre lager går före: en öppen dialog, eller en tangent som redan är hanterad.
    if (event.defaultPrevented || event.target?.closest?.('dialog[open]')) {
        return;
    }

    emit('close');
}

defineExpose({ focusClose: () => closeButton.value?.focus() });
</script>

<template>
    <Teleport to="body" :disabled="! fullscreen">
        <div
            :role="fullscreen ? 'region' : null"
            :aria-label="fullscreen ? t('item.notes.fullscreen_region') : null"
            :class="fullscreen ? 'fixed inset-0 z-50 flex flex-col bg-surface' : ''"
            @keydown="onKeydown"
        >
            <div
                v-if="fullscreen"
                data-notes-fullscreen-bar
                class="flex shrink-0 flex-wrap items-center justify-between gap-x-3 gap-y-1 border-b border-border px-4 py-2"
            >
                <h2 class="text-title font-semibold text-ink"><slot name="heading" /></h2>

                <div class="flex items-center gap-3 text-meta">
                    <slot name="status" />

                    <button
                        ref="closeButton"
                        type="button"
                        class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-control text-ink-muted outline-none hover:text-ink focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                        :title="t('item.notes.exit_fullscreen')"
                        :aria-label="t('item.notes.exit_fullscreen')"
                        @click="emit('close')"
                    >
                        <UiIcon name="fullscreen-exit" :size="20" />
                    </button>
                </div>
            </div>

            <div :class="fullscreen ? 'flex min-h-0 w-full flex-1 flex-col overflow-y-auto px-4 py-4' : ''">
                <div :class="fullscreen ? 'mx-auto flex min-h-0 w-full max-w-3xl flex-1 flex-col' : ''">
                    <slot />
                </div>
            </div>
        </div>
    </Teleport>
</template>
