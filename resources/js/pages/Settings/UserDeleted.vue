<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import UiButton from '../../components/UiButton.vue';
import UiIcon from '../../components/UiIcon.vue';
import { useTranslations } from '../../composables/useTranslations.js';

defineOptions({ layout: AppLayout });

/*
 * Sidan efter en genomförd radering (issue 2837), ritad av
 * App\Http\Controllers\Settings\UserDeletionController::deleted().
 *
 * **Allt är redan gjort.** Raderingen sker i en transaktion och är klar innan
 * sidan ritas, så raderna står i avslutad form. Animationen är bara CSS och
 * låtsas inte att något pågår: hela listan finns i sidan från början, så en
 * skärmläsare får allt på en gång, och knappen går att använda hela tiden.
 *
 * **Ingen automatisk vidarekoppling.** Personen klickar själv.
 */
const props = defineProps({
    // Bara ja och nej, se App\Support\User\DeletionReceipt.
    receipt: { type: Object, required: true },
});

const { t } = useTranslations();

const ROWS = ['attachments', 'items', 'containers', 'account', 'subscription'];

const rows = computed(() => ROWS.filter((row) => props.receipt[row]));
</script>

<template>
    <Head :title="t('settings.security.deleted.heading')" />

    <div class="mx-auto max-w-lg py-12 text-center">
        <h1 class="text-2xl font-semibold">{{ t('settings.security.deleted.heading') }}</h1>

        <ul class="mt-6 space-y-2 text-left">
            <li
                v-for="(row, index) in rows"
                :key="row"
                class="receipt-row flex items-start gap-3"
                :style="{ animationDelay: `${index * 500}ms` }"
                :data-test="`receipt-${row}`"
            >
                <UiIcon name="check" :size="20" class="mt-0.5 size-5 shrink-0 text-success" />
                <span>{{ t(`settings.security.deleted.${row}`) }}</span>
            </li>
        </ul>

        <p v-if="props.receipt.left_accounts" class="mt-6 text-slate-700" data-test="receipt-left-accounts">
            {{ t('settings.security.deleted.left_accounts') }}
        </p>
        <p class="mt-4 text-slate-700">{{ t('settings.security.deleted.shared_content') }}</p>
        <p class="mt-6 font-medium">{{ t('settings.security.deleted.thanks') }}</p>

        <UiButton href="/" class="mt-6">{{ t('settings.security.deleted.home') }}</UiButton>
    </div>
</template>

<style scoped>
.receipt-row {
    animation: receipt-in 300ms ease-out both;
}

@keyframes receipt-in {
    from {
        opacity: 0;
    }

    to {
        opacity: 1;
    }
}

@media (prefers-reduced-motion: reduce) {
    .receipt-row {
        animation: none;
    }
}
</style>
