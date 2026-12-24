<script setup>
import FlashMessage from '../components/FlashMessage.vue';
import PublicFooter from '../components/landing/PublicFooter.vue';
import PublicHeader from '../components/landing/PublicHeader.vue';

/*
 * De öppna sidornas skal för en gäst — M189 · issue #2770,
 * [[ADR-0136 De öppna sidornas uttryck]] § 1 och 2. Valet mellan det här och
 * AppLayout görs i publicLayout.js. `.public-page` binder om färgerna.
 *
 * Med `contained` får innehållet en behållare; sidor som ritar eget sidhuvud
 * lämnar den av.
 */
defineProps({
    contained: { type: Boolean, default: false },
});
</script>

<template>
    <div class="landing-page public-page flex min-h-screen flex-col bg-surface-muted text-ink">
        <PublicHeader />
        <FlashMessage />
        <main class="flex-1">
            <div v-if="contained" class="mx-auto w-full max-w-5xl px-4 py-12">
                <slot />
            </div>
            <slot v-else />
        </main>
        <PublicFooter />
    </div>
</template>
