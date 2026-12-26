<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import BrandMark from './BrandMark.vue';
import FlashMessage from './FlashMessage.vue';
import EmptyMap from './landing/EmptyMap.vue';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Tvåkolumnsskalet för gästsidorna, issue 1671, i startsidans uttryck sedan
 * M190 · [[ADR-0137 Vägen in]] § 5. `/login` och `/register` ritar samma
 * helsida: till vänster startsidans mörka yta med den tomma kartan och två
 * rader text, till höger formuläret utan kortram.
 *
 * **Utan AppLayout** (issue 203 § Beslut 1): skalet är hela sidan.
 * Flashmeddelandet ritas ändå — `<FlashMessage />` överst i högerkolumnen — så
 * att ett "status" ur sessionen inte tappas på vägen in.
 *
 * **Roller.** `landing-page public-page` på roten binder om rollerna som på
 * startsidan ([[ADR-0136 De öppna sidornas uttryck]] § 2); vänsterhalvan är
 * `landing-dark`. Länkarna till startsidan ritas bara när `landingEnabled` är
 * sann. På en smal skärm ersätts vänsterhalvan av en rad överst.
 *
 * **Slotten är högerhalvans innehåll.** Rubriken, formuläret och länkarna är
 * sidans. Texten kommer ur språkkatalogen under `auth`.
 */
defineProps({
    heading: { type: String, default: '' },
    subheading: { type: String, default: '' },
    showLinks: { type: Boolean, default: true },
    // Falsk på sidor för en inloggad: länken tillbaka till startsidan döljs.
    showBack: { type: Boolean, default: true },
});

const { t } = useTranslations();
const page = usePage();
const landingEnabled = computed(() => Boolean(page.props.landingEnabled));
const home = computed(() => page.props.publicPaths?.home ?? '/');
</script>

<template>
    <div class="landing-page public-page flex min-h-screen flex-col lg:flex-row">
        <!-- Smal skärm: en rad överst i stället för vänsterhalvan. -->
        <div class="landing-dark flex items-center justify-between bg-landing-pine px-4 py-3 text-ink lg:hidden">
            <Link :href="home" class="inline-flex min-h-11 items-center text-lg font-semibold"><BrandMark tone="light" /></Link>
            <Link v-if="landingEnabled && showBack" :href="home" class="inline-flex min-h-11 items-center text-body underline">{{ t('auth.shell.back_short') }}</Link>
        </div>

        <div class="landing-dark landing-hero hidden lg:flex lg:w-1/2 flex-col justify-between gap-8 p-12 text-ink">
            <div class="flex items-center justify-between gap-4">
                <Link :href="home" class="inline-flex text-lg font-semibold"><BrandMark tone="light" /></Link>
                <Link v-if="landingEnabled && showBack" :href="home" class="text-body underline">{{ t('auth.shell.back') }}</Link>
            </div>

            <EmptyMap>
                <template v-if="$slots.first" #first><slot name="first" /></template>
            </EmptyMap>

            <div>
                <p class="font-serif text-[56px] leading-[1.05]">{{ heading }}</p>
                <p class="mt-3 font-serif text-[26px] leading-tight text-landing-sun">{{ subheading }}</p>
            </div>
        </div>

        <div class="flex w-full flex-1 flex-col justify-center bg-surface-muted px-6 py-12 lg:w-1/2 lg:px-16">
            <FlashMessage />

            <div class="w-full max-w-[460px]">
                <slot />

                <nav v-if="showLinks" class="mt-10 flex flex-wrap items-center gap-x-6 gap-y-2">
                    <Link href="/about" class="text-meta text-ink-muted hover:underline">{{ t('auth.landing.links.about') }}</Link>
                    <Link href="/privacy" class="text-meta text-ink-muted hover:underline">{{ t('auth.landing.links.privacy') }}</Link>
                    <Link href="/terms" class="text-meta text-ink-muted hover:underline">{{ t('auth.landing.links.terms') }}</Link>
                    <Link href="/security" class="text-meta text-ink-muted hover:underline">{{ t('auth.landing.links.security') }}</Link>
                    <Link href="/refund-policy" class="text-meta text-ink-muted hover:underline">{{ t('auth.landing.links.refund_policy') }}</Link>
                    <Link href="/contact" class="text-meta text-ink-muted hover:underline">{{ t('auth.landing.links.contact') }}</Link>
                    <Link href="/help" class="text-meta text-ink-muted hover:underline">{{ t('auth.landing.links.help') }}</Link>
                    <Link href="/changelog" class="text-meta text-ink-muted hover:underline">{{ t('auth.landing.links.changelog') }}</Link>
                </nav>
            </div>
        </div>
    </div>
</template>
