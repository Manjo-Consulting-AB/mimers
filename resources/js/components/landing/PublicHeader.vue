<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import BrandMark from '../BrandMark.vue';
import { useTranslations } from '../../composables/useTranslations.js';

/*
 * Menyn på startsidan och de öppna sidorna — M189 · issue #2770,
 * [[ADR-0136 De öppna sidornas uttryck]] § 1 och 4. Flyttad ur Welcome.vue
 * utan ändrade länkar, klasser eller nycklar.
 *
 * Med `overlay` ligger menyn ovanpå hjälten, och *Use cases* och *Product*
 * rullar till ankare på samma sida. Utan `overlay` ligger den i flödet på
 * skogsgrönt, och de två är länkar till startsidans avsnitt.
 *
 * Är startsidan avstängd (`landingEnabled`) finns varken startsidans avsnitt
 * eller prissidan, så de tre länkarna ritas inte.
 *
 * Språklänken är en vanlig `<a>`: en full sidladdning tar med `<html lang>`.
 */
defineProps({
    overlay: { type: Boolean, default: false },
});

const { t } = useTranslations();
const page = usePage();
const landingEnabled = computed(() => Boolean(page.props.landingEnabled));
const home = computed(() => page.props.publicPaths?.home ?? '/');
const pricing = computed(() => page.props.publicPaths?.pricing ?? '/pricing');
/* Samma sida på det andra språket, eller null. */
const alternate = computed(() => page.props.publicPaths?.alternate ?? null);

const linkClass = 'inline-flex min-h-11 items-center text-title text-ink hover:underline';
</script>

<template>
    <header
        class="landing-dark z-30 text-ink print:hidden"
        :class="overlay ? 'absolute inset-x-0 top-0' : 'bg-landing-pine'"
    >
        <div class="mx-auto flex min-h-19 w-full max-w-7xl flex-wrap items-center gap-x-3 gap-y-2 px-4 md:gap-x-4 lg:gap-x-6">
            <Link :href="home" class="inline-flex min-h-11 items-center text-lg font-semibold text-ink md:text-xl">
                <BrandMark tone="light" />
            </Link>

            <nav :aria-label="t('landing.nav.label')" class="hidden items-center gap-x-6 md:flex md:gap-x-4 lg:gap-x-6">
                <template v-if="landingEnabled">
                    <a v-if="overlay" href="#use-cases" :class="linkClass">
                        {{ t('landing.nav.use_cases') }}
                    </a>
                    <Link v-else :href="`${home}#use-cases`" :class="linkClass">
                        {{ t('landing.nav.use_cases') }}
                    </Link>
                    <a v-if="overlay" href="#product" :class="linkClass">
                        {{ t('landing.nav.product') }}
                    </a>
                    <Link v-else :href="`${home}#product`" :class="linkClass">
                        {{ t('landing.nav.product') }}
                    </Link>
                </template>
                <Link href="/security" :class="linkClass">
                    {{ t('landing.nav.security') }}
                </Link>
                <Link v-if="landingEnabled" :href="pricing" :class="linkClass">
                    {{ t('landing.nav.pricing') }}
                </Link>
            </nav>

            <div class="ml-auto flex items-center gap-x-3 md:gap-x-4 lg:gap-x-6">
                <a
                    v-if="alternate"
                    :href="alternate.url"
                    :lang="alternate.locale"
                    :hreflang="alternate.locale"
                    :class="linkClass"
                    class="whitespace-nowrap max-md:hidden"
                >
                    {{ alternate.label }}
                </a>
                <Link href="/login" class="inline-flex min-h-11 items-center whitespace-nowrap text-title text-ink hover:underline">
                    {{ t('landing.nav.login') }}
                </Link>
                <Link
                    href="/register"
                    :class="overlay ? 'bg-landing-sun text-landing-deep' : 'bg-cta text-ink-on-cta'"
                    class="inline-flex min-h-11 items-center justify-center whitespace-nowrap rounded-pill px-4 font-semibold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2 focus-visible:ring-offset-landing-deep"
                >
                    {{ t('landing.nav.get_started') }}
                </Link>
            </div>
        </div>
    </header>
</template>
