<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { publicLayout } from '../../layouts/publicLayout.js';
import { useTranslations } from '../../composables/useTranslations.js';

defineOptions({ layout: publicLayout });

/*
 * M119 · kvittot efter att länken i mejlet skrev en invändning, se
 * App\Http\Controllers\EstateObjectionController och [[ADR-0112 Konto efter
 * dödsfall]] § 9.
 *
 * Sidan ritas utan inloggning och säger bara vad som hände: invändningen är
 * registrerad och personalen prövar den. Kontot är kvar i låst läge tills
 * någon har prövat — länken häver ingenting själv.
 */
const { t } = useTranslations();
</script>

<template>
    <Head :title="t('estate.objection_recorded.title')" />

    <div class="mx-auto max-w-lg py-12 text-center">
        <h1 class="text-2xl font-semibold">{{ t('estate.objection_recorded.heading') }}</h1>

        <p class="mt-3 text-slate-700">{{ t('estate.objection_recorded.body') }}</p>

        <Link href="/" class="mt-6 inline-flex min-h-11 items-center text-accent hover:underline">{{ t('common.home') }}</Link>
    </div>
</template>
