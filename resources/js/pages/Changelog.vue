<script setup>
import { Head } from '@inertiajs/vue3';
import PublicPage from '../components/PublicPage.vue';
import { publicPageLayout } from '../layouts/publicLayout.js';
import { formatDateOnly } from '../components/itemPresentation.js';
import { useFormat } from '../composables/useFormat.js';
import { useTranslations } from '../composables/useTranslations.js';

defineOptions({ layout: publicPageLayout });

/*
 * Ändringsloggen, /changelog — M105, [[ADR-0106 Ändringsloggen]].
 *
 * En <section> per release med versionen som `id`, så att
 * /changelog#v0.49.0 hoppar dit. Rubriken är postens `title`, med version och
 * datum på en mindre rad under; en post i det gamla formatet saknar `title` och
 * har versionen som rubrik (Tillägg 2026-12-26). Sidans egna strängar ligger under
 * `changelog.*`; posternas text är engelsk och översätts aldrig.
 *
 * **`v-html` på samma villkor som Info.vue**: HTML:en är ritad på servern ur
 * en fil i repot med `html_input: strip`, aldrig något användaren skickat.
 */
defineProps({
    entries: { type: Array, default: () => [] },
});

const { t } = useTranslations();
// Sidan är publik: utan valt format gäller webbläsarens förval (ADR-0114 § 2).
const { formatLocale } = useFormat();
</script>

<template>
    <Head :title="t('changelog.title')">
        <meta
            name="description"
            :content="t('changelog.description')"
            head-key="description"
        >
    </Head>

    <PublicPage :title="t('changelog.title')">
        <p v-if="entries.length === 0" class="text-ink-muted">
            {{ t('changelog.empty') }}
        </p>

        <section
            v-for="entry in entries"
            :id="entry.version"
            :key="entry.version"
            class="mt-10 max-w-prose first:mt-0"
        >
            <template v-if="entry.title">
                <h2 class="text-xl font-semibold">{{ entry.title }}</h2>
                <p class="mt-1 text-sm text-ink-muted">
                    {{ entry.version }} · {{ formatDateOnly(entry.date, formatLocale) ?? '' }}
                </p>
            </template>
            <h2 v-else class="text-xl font-semibold">
                {{ entry.version }}
                <span class="ml-2 text-sm font-normal text-ink-muted">{{ formatDateOnly(entry.date, formatLocale) ?? '' }}</span>
            </h2>
            <div class="help-content mt-3 text-left" v-html="entry.html" />
        </section>
    </PublicPage>
</template>
