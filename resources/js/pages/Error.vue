<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import EmptyMap from '../components/landing/EmptyMap.vue';
import AppLayout from '../layouts/AppLayout.vue';
import PublicLayout from '../layouts/PublicLayout.vue';
import { useTranslations } from '../composables/useTranslations.js';

defineOptions({ layout: (props) => (props.status === 404 && !props.auth?.user ? PublicLayout : AppLayout) });

/*
 * Felsidan, se issue 51 § Beslut 6. Den renderas ur bootstrap/app.php:s
 * respond() — aldrig ur en controller — och får statuskoden som enda egen prop.
 * Texten kommer ur `error` i lang/{locale}/ui.php sedan issue 52, med
 * statuskoden som nyckel (`error.403`) och `:status` i rubriken.
 *
 * Statuskoden visas också, i klartext, så en användare som rapporterar
 * problemet kan säga vilken den var.
 *
 * 404 har egna texter under `error.not_found` (issue 2884 ·
 * [[ADR-0136 De öppna sidornas uttryck]] § Tillägg 2026-12-27): en gäst får en
 * säljande sida i startsidans skal, en inloggad en kort sida i appens. Texten
 * är densamma vad som än saknas.
 *
 * Ingen reservmening: `respond()` renderar bara 403, 404, 429 och 500. Skulle
 * en annan status nå hit ändå visar t() den råa nyckeln, vilket är precis vad
 * som ska hända med en saknad översättning.
 */
const props = defineProps({
    status: { type: Number, required: true },
});

const { t } = useTranslations();
const page = usePage();

const notFound = computed(() => props.status === 404);
const guest = computed(() => !page.props.auth?.user);
const landingEnabled = computed(() => Boolean(page.props.landingEnabled));
const home = computed(() => page.props.publicPaths?.home ?? '/');
const pricing = computed(() => page.props.publicPaths?.pricing ?? '/pricing');

const title = computed(() => (notFound.value ? t('error.not_found.heading') : t('error.title', { status: props.status })));
const text = computed(() => t(`error.${props.status}`));

const linkClass = 'inline-flex min-h-11 items-center text-ink underline';
const appLinkClass = 'inline-flex min-h-11 items-center text-blue-700 hover:underline';
</script>

<template>
    <Head :title="title" />

    <div v-if="notFound && guest" class="landing-dark landing-hero text-ink lg:flex lg:min-h-[calc(100vh-10.25rem)] lg:flex-col lg:justify-center">
        <div class="mx-auto w-full max-w-7xl px-4 py-12 md:py-16 lg:grid lg:grid-cols-2 lg:items-center lg:gap-12">
            <div>
                <p class="font-mono text-sm">{{ status }}</p>
                <h1 class="mt-2 font-serif text-4xl md:text-5xl">{{ t('error.not_found.heading') }}</h1>
                <p class="mt-4 max-w-[68ch]">{{ t('error.not_found.guest_body') }}</p>

                <Link
                    href="/register"
                    class="mt-8 inline-flex min-h-11 items-center justify-center whitespace-nowrap rounded-pill bg-landing-sun px-4 font-semibold text-landing-deep focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2 focus-visible:ring-offset-landing-deep"
                >
                    {{ t('error.not_found.cta') }}
                </Link>

                <div class="mt-6 flex flex-wrap items-center gap-x-6 gap-y-2">
                    <Link v-if="landingEnabled" :href="home" :class="linkClass">{{ t('error.not_found.home') }}</Link>
                    <Link v-if="landingEnabled" :href="pricing" :class="linkClass">{{ t('error.not_found.pricing') }}</Link>
                    <Link href="/help" :class="linkClass">{{ t('error.not_found.help') }}</Link>
                </div>
            </div>

            <div class="mx-auto mt-10 w-full max-w-[280px] lg:mt-0 lg:max-w-none">
                <EmptyMap />
            </div>
        </div>
    </div>

    <div v-else-if="notFound" class="py-12 text-center">
        <p class="font-mono text-sm text-slate-600">{{ status }}</p>
        <h1 class="mt-2 text-2xl font-semibold">{{ t('error.not_found.heading') }}</h1>
        <p class="mt-2">{{ t('error.not_found.body') }}</p>

        <div class="mt-6 flex flex-wrap items-center justify-center gap-x-6">
            <Link href="/" :class="appLinkClass">{{ t('common.home') }}</Link>
            <Link href="/help" :class="appLinkClass">{{ t('error.not_found.help') }}</Link>
        </div>
    </div>

    <div v-else class="py-12 text-center">
        <p class="font-mono text-sm text-slate-600">{{ status }}</p>
        <h1 class="mt-2 text-2xl font-semibold">{{ text }}</h1>

        <Link href="/" class="mt-6 inline-flex min-h-11 items-center text-blue-700 hover:underline">{{ t('common.home') }}</Link>
    </div>
</template>
