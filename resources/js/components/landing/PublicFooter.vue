<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { useTranslations } from '../../composables/useTranslations.js';

/*
 * Sidfoten på startsidan och de öppna sidorna — M189 · issue #2770,
 * [[ADR-0136 De öppna sidornas uttryck]] § 1 och 4. Flyttad ur Welcome.vue,
 * med *Help* och *What's new* sist. Syns på alla skärmbredder.
 *
 * Prissidan finns bara när startsidan är på (`landingEnabled`).
 */
const { t } = useTranslations();
const page = usePage();
const landingEnabled = computed(() => Boolean(page.props.landingEnabled));
const pricing = computed(() => page.props.publicPaths?.pricing ?? '/pricing');
/* Samma sida på det andra språket, eller null. Vanlig `<a>`, se PublicHeader. */
const alternate = computed(() => page.props.publicPaths?.alternate ?? null);

const linkClass = 'inline-flex min-h-11 items-center text-ink-muted hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus';
</script>

<template>
    <footer class="landing-dark bg-landing-deep text-ink print:hidden">
        <nav
            :aria-label="t('landing.footer.label')"
            class="mx-auto flex w-full max-w-7xl flex-wrap items-center justify-center gap-x-[22px] gap-y-1 px-4 py-[22px] text-[15px]"
        >
            <Link href="/about" :class="linkClass">
                {{ t('landing.footer.about') }}
            </Link>
            <Link href="/security" :class="linkClass">
                {{ t('landing.footer.security') }}
            </Link>
            <Link href="/privacy" :class="linkClass">
                {{ t('landing.footer.privacy') }}
            </Link>
            <Link href="/terms" :class="linkClass">
                {{ t('landing.footer.terms') }}
            </Link>
            <Link href="/refund-policy" :class="linkClass">
                {{ t('landing.footer.refund') }}
            </Link>
            <Link href="/subprocessors" :class="linkClass">
                {{ t('landing.footer.subprocessors') }}
            </Link>
            <Link href="/contact" :class="linkClass">
                {{ t('landing.footer.contact') }}
            </Link>
            <Link v-if="landingEnabled" :href="pricing" :class="linkClass">
                {{ t('landing.footer.pricing') }}
            </Link>
            <Link href="/help" :class="linkClass">
                {{ t('landing.footer.help') }}
            </Link>
            <Link href="/changelog" :class="linkClass">
                {{ t('landing.footer.changelog') }}
            </Link>
            <a
                v-if="alternate"
                :href="alternate.url"
                :lang="alternate.locale"
                :hreflang="alternate.locale"
                :class="linkClass"
            >
                {{ alternate.label }}
            </a>
        </nav>
    </footer>
</template>
