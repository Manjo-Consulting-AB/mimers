<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

/*
 * Sidhuvudet på de öppna sidorna — M189 · issue #2771,
 * [[ADR-0136 De öppna sidornas uttryck]] § 2.
 *
 * En gäst får ett band i full bredd i startsidans skogsgrönt med rubriken i
 * serif, vänsterställd; en inloggad får rubriken som förut, centrerad och utan
 * band. Sidorna som använder komponenten väljer skal med `publicPageLayout`,
 * som inte lägger någon behållare runt innehållet.
 */
defineProps({
    title: { type: String, required: true },
    intro: { type: String, default: null },
});

const isSignedIn = computed(() => Boolean(usePage().props.auth?.user));
</script>

<template>
    <header :class="isSignedIn ? 'mx-auto max-w-5xl pt-12 text-center' : 'landing-dark bg-landing-pine text-ink'">
        <div :class="isSignedIn ? '' : 'mx-auto w-full max-w-7xl px-4 py-12 md:py-16'">
            <h1 :class="isSignedIn ? 'text-3xl font-semibold' : 'font-serif text-4xl md:text-5xl'">{{ title }}</h1>
            <p
                v-if="intro"
                :class="isSignedIn ? 'mt-3 text-ink-muted' : 'mt-4 max-w-[68ch] text-lg text-ink-muted'"
            >{{ intro }}</p>
        </div>
    </header>
    <div :class="isSignedIn ? 'mx-auto max-w-5xl pb-12 pt-6' : 'mx-auto w-full max-w-7xl px-4 py-12 md:py-16'">
        <slot />
    </div>
</template>
