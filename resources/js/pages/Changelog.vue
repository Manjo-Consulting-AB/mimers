<script setup>
import { Head } from '@inertiajs/vue3';
import { publicLayout } from '../layouts/publicLayout.js';
import { formatDateOnly } from '../components/itemPresentation.js';
import { useFormat } from '../composables/useFormat.js';
import { useTranslations } from '../composables/useTranslations.js';

defineOptions({ layout: publicLayout });

/*
 * Ändringsloggen, /changelog — M105, [[ADR-0106 Ändringsloggen]].
 *
 * En <section> per release med versionen som `id`, så att
 * /changelog#v0.49.0 hoppar dit. Sidans egna strängar ligger under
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

    <div class="py-12">
        <h1 class="text-center text-3xl font-semibold">{{ t('changelog.title') }}</h1>

        <p v-if="entries.length === 0" class="mt-6 text-center text-slate-600">
            {{ t('changelog.empty') }}
        </p>

        <section
            v-for="entry in entries"
            :id="entry.version"
            :key="entry.version"
            class="mx-auto mt-10 max-w-prose"
        >
            <h2 class="text-xl font-semibold">
                {{ entry.version }}
                <span class="ml-2 text-sm font-normal text-slate-600">{{ formatDateOnly(entry.date, formatLocale) ?? '' }}</span>
            </h2>
            <div class="help-content mt-3 text-left" v-html="entry.html" />
        </section>
    </div>
</template>
