<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { publicLayout } from '../../layouts/publicLayout.js';
import { useTranslations } from '../../composables/useTranslations.js';

defineOptions({ layout: publicLayout });

/*
 * M119 · kvittot efter att länken i mejlet avbröt en anmälan om dödsfall, se
 * App\Http\Controllers\EstateReportCancelController och [[ADR-0112 Konto
 * efter dödsfall]] § 9.
 *
 * Sidan ritas utan inloggning och säger bara vad som hände: anmälan är
 * avbruten, kontot fungerar som vanligt och ingenting har raderats.
 */
const { t } = useTranslations();
</script>

<template>
    <Head :title="t('estate.report_cancelled.title')" />

    <div class="mx-auto max-w-lg py-12 text-center">
        <h1 class="text-2xl font-semibold">{{ t('estate.report_cancelled.heading') }}</h1>

        <p class="mt-3 text-slate-700">{{ t('estate.report_cancelled.body') }}</p>

        <Link href="/" class="mt-6 inline-flex min-h-11 items-center text-accent hover:underline">{{ t('common.home') }}</Link>
    </div>
</template>
