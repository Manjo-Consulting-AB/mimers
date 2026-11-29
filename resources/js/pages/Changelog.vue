<script setup>
import { Head } from '@inertiajs/vue3';
import AppLayout from '../layouts/AppLayout.vue';
import { useTranslations } from '../composables/useTranslations.js';

defineOptions({ layout: AppLayout });

/*
 * Ändringsloggen, /changelog — M105, [[ADR-0106 Ändringsloggen]].
 *
 * Servern läser resources/changelog/*.md och skickar `entries` med `version`,
 * `date` och `html`. Posternas text är engelska och översätts aldrig; sidans
 * egna strängar ligger under `changelog.*` i lang/en/ui.php. Varje post är en
 * <section> med versionen som `id`, så /changelog#v0.49.0 hoppar dit.
 *
 * `v-html` på samma villkor som Info.vue: HTML som servern har ritat med
 * HelpMarkdown (`html_input: strip`), aldrig något användaren skickat.
 */
defineProps({
    entries: { type: Array, default: () => [] },
});

const { t } = useTranslations();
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

        <p v-if="entries.length === 0" class="mt-3 text-center text-slate-600">
            {{ t('changelog.empty') }}
        </p>

        <div v-else class="mx-auto mt-6 max-w-3xl text-left">
            <section
                v-for="entry in entries"
                :id="entry.version"
                :key="entry.version"
                class="mb-10"
            >
                <h2 class="text-xl font-semibold">
                    {{ entry.version }}
                    <span class="ml-2 text-sm font-normal text-slate-600">{{ entry.date }}</span>
                </h2>

                <div class="help-content mt-3" v-html="entry.html" />
            </section>
        </div>
    </div>
</template>
