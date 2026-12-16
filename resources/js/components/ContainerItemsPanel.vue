<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import ItemRow from './ItemRow.vue';
import UiCard from './UiCard.vue';
import UiEmptyState from './UiEmptyState.vue';
import UiIcon from './UiIcon.vue';
import { useFitRows } from '../composables/useFitRows.js';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Itempanelen på containerns översikt (issue 172 ·
 * [[ADR-0126 Översiktens fria rutnät]] § 6).
 *
 * Panelen ställer ingen fråga: raderna och omslagen kommer färdiga från
 * servern. Raden är `ItemRow`, samma som itemlistans.
 *
 * Panelen är sin egen komponent för att `ref="box"` ska vara ett element: en
 * sträng-ref inne i sidans `v-for` blir en array i Vue 3.
 */
const props = defineProps({
    /* Kortet fyller panelens ruta i rutnätet (ADR-0126 § 6). */
    fill: { type: Boolean, default: false },
    /* Containerns items, i serverns ordning. */
    items: { type: Array, required: true },
    /* Item-ULID → `{ulid, hasThumb}` eller null: radens omslag. */
    covers: { type: Object, required: true },
    containerUlid: { type: String, required: true },
    /* Antalet rader under `lg:`, där panelen saknar fast höjd (ADR-0126 § 6). */
    stackLimit: { type: Number, default: null },
});

const { t } = useTranslations();

const box = ref(null);
const { shown } = useFitRows(box, computed(() => props.fill), computed(() => props.stackLimit));

const itemListUrl = computed(() => `/containers/${props.containerUlid}/items`);
</script>

<template>
    <UiCard :fill="props.fill">
        <template #heading>
            <UiIcon name="item" />
            {{ t('container.overview.items') }}
        </template>

        <template #action>
            <Link :href="itemListUrl" class="inline-flex min-h-11 items-center text-accent hover:underline">
                {{ t('container.overview.view_all') }}
            </Link>
        </template>

        <UiEmptyState v-if="props.items.length === 0">
            {{ t('item.index.empty') }}
        </UiEmptyState>

        <!--
            Listan är en <ul> och raderna är <li> — formen `ItemRow` ritar — så
            en skärmläsare hör hur många rader det finns innan den läser den
            första. Två kolumner när panelen är bred nog.
        -->
        <div v-else ref="box" class="@container min-h-0 flex-1 overflow-hidden">
            <ul class="@2xl:grid @2xl:grid-cols-2 @2xl:gap-x-8">
                <ItemRow
                    v-for="(item, index) in props.items"
                    v-show="shown === null || index < shown"
                    :key="item.ulid"
                    :item="item"
                    :cover="props.covers[item.ulid]"
                    :container-ulid="props.containerUlid"
                />
            </ul>
        </div>

        <Link
            v-if="shown !== null && props.items.length > shown"
            :href="itemListUrl"
            class="inline-flex min-h-11 shrink-0 items-center text-accent hover:underline"
        >
            {{ t('container.overview.more', { count: props.items.length - shown }) }}
        </Link>
    </UiCard>
</template>
