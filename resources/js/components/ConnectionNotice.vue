<script setup>
import { onBeforeUnmount, onMounted } from 'vue';
import UiIcon from './UiIcon.vue';
import { useConnectionNotice } from '../composables/useConnectionNotice.js';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Raden om att anslutningen föll — se issue 2232 och [[ADR-0079 Övervakning]]
 * § Tillägg 2026-12-09.
 *
 * `app.js` visar raden ur lyssnaren på `inertia:networkError`; här ritas den
 * och försvinner vid nästa lyckade besök eller när användaren stänger den.
 * Komponenten renderas bredvid App, utanför layouterna, så att den också syns
 * på en sida utan AppLayout, till exempel /login. Ytan är informationsrutan ur
 * [[ADR-0042 Designsystemet]] § Beslut: `--color-accent-soft` mot
 * `--color-border`, samma som FlashMessage.vue.
 *
 * `role="status"` låter skärmläsaren annonsera raden när den dyker upp.
 * Stängknappens etikett kommer ur `connection.dismiss`.
 */
const { visible, hide } = useConnectionNotice();
const { t } = useTranslations();

function onSuccess() {
    hide();
}

onMounted(() => document.addEventListener('inertia:success', onSuccess));
onBeforeUnmount(() => document.removeEventListener('inertia:success', onSuccess));
</script>

<template>
    <div
        v-if="visible"
        role="status"
        class="fixed inset-x-0 bottom-14 z-30 border-t border-border bg-accent-soft px-4 py-3 text-body text-ink md:bottom-0"
    >
        <div class="mx-auto flex max-w-3xl items-center justify-center gap-2">
            <p>{{ t('connection.lost') }}</p>

            <button
                type="button"
                class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-control text-ink outline-none hover:bg-surface-sunken focus-visible:ring-2 focus-visible:ring-focus"
                :aria-label="t('connection.dismiss')"
                @click="hide"
            >
                <UiIcon name="close" :size="20" />
            </button>
        </div>
    </div>
</template>
