<script setup>
import { Link } from '@inertiajs/vue3';
import UiCard from './UiCard.vue';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Itemen som länkar hit — M167 · issue 2486 · [[ADR-0127 Anteckningens
 * verktyg]] § 5. Listan är redan avgränsad till det läsaren når; kortet ritar
 * bara. Inget antal visas, bara en rad när fler finns.
 */
const props = defineProps({
    backlinks: { type: Object, required: true },
    containerUlid: { type: String, required: true },
});

const { t } = useTranslations();
</script>

<template>
    <UiCard v-if="props.backlinks.items.length > 0">
        <template #heading>{{ t('item.backlinks.heading') }}</template>

        <ul class="space-y-1">
            <li v-for="row in props.backlinks.items" :key="row.ulid">
                <Link
                    :href="`/containers/${row.container.ulid}/items/${row.ulid}`"
                    class="inline-flex min-h-11 items-center font-medium text-accent hover:underline"
                >
                    {{ row.name }}
                </Link>
                <span
                    v-if="row.container.ulid !== props.containerUlid"
                    class="ml-2 text-meta text-ink-muted"
                >
                    {{ t('item.backlinks.in_container', { container: row.container.name }) }}
                </span>
            </li>
        </ul>

        <p v-if="props.backlinks.more" class="mt-2 text-meta text-ink-muted">
            {{ t('item.backlinks.more') }}
        </p>
    </UiCard>
</template>
