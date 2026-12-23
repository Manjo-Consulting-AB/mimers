<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { publicLayout } from '../../layouts/publicLayout.js';
import { useTranslations } from '../../composables/useTranslations.js';

defineOptions({ layout: publicLayout });

/*
 * M119 · bekräftelsen innan länken i mejlet skriver en invändning, se
 * App\Http\Controllers\EstateObjectionController och [[ADR-0112 Konto efter
 * dödsfall]] § 9.
 *
 * **Länken skriver ingenting när den hämtas.** Mejlskannrar och
 * länkförhandsvisningar hämtar länkar automatiskt; utan den här sidan hade de
 * kunnat invända åt personen. Knappen postar till samma adress som sidan kom
 * in på.
 *
 * Sidan ritas utan inloggning. Texten kommer ur `lang/en/ui.php` under
 * `estate.objection` ([[ADR-0021 Frontendteknik]] § Beslut).
 */
const props = defineProps({
    actionUrl: { type: String, required: true },
});

const { t } = useTranslations();
const form = useForm({});

function object() {
    form.post(props.actionUrl);
}
</script>

<template>
    <Head :title="t('estate.objection.title')" />

    <div class="mx-auto max-w-lg">
        <h1 class="text-2xl font-semibold">{{ t('estate.objection.heading') }}</h1>

        <p class="mt-4 text-slate-700">{{ t('estate.objection.body') }}</p>

        <div class="mt-6 flex flex-wrap items-center gap-3">
            <button
                type="button"
                :disabled="form.processing"
                class="inline-flex min-h-11 items-center justify-center rounded bg-accent px-4 font-medium text-ink-on-accent disabled:opacity-50"
                @click="object"
            >
                {{ form.processing ? t('common.pending.default') : t('estate.objection.confirm') }}
            </button>

            <Link href="/" class="inline-flex min-h-11 items-center text-accent hover:underline">
                {{ t('estate.objection.cancel') }}
            </Link>
        </div>
    </div>
</template>
