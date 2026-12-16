<script setup>
import { useTranslations } from '../../composables/useTranslations.js';
import ScreenCrop from './ScreenCrop.vue';

/*
 * Delarna i *Everything connected*, se [[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-16 (2) punkt 6.
 *
 * **Delarna står samtidigt.** Avsnittet säger att allt hör ihop med saken det
 * gäller, och det syns bara när itemets huvud och dess delar går att se på en
 * gång. En rundtur visade en del i taget, i en storlek där texten inte gick att
 * läsa. Alla utsnitt visar samma item, och inget rör sig.
 *
 * **Relationskartan kommer sist**, och visar hela containern: efter sakens egna
 * delar går blicken vidare till hur den hänger ihop med allt annat.
 */
const PARTS = [
    { key: 'item', name: 'product-details', x: 100, y: 80, w: 940, h: 200 },
    { key: 'details', name: 'product-details', x: 100, y: 300, w: 940, h: 360 },
    { key: 'documents', name: 'product-documents', x: 100, y: 730, w: 940, h: 270 },
    { key: 'costs', name: 'product-costs', x: 100, y: 620, w: 940, h: 330 },
    { key: 'tasks', name: 'product-tasks', x: 100, y: 700, w: 940, h: 300 },
    { key: 'history', name: 'product-history', x: 100, y: 510, w: 940, h: 490 },
    { key: 'relations', name: 'product-relations-whole', x: 520, y: 80, w: 960, h: 720 },
];

/* Huvudet står för sig, utan etikett. */
const [ITEM, ...SECTIONS] = PARTS;

const { t } = useTranslations();
</script>

<template>
    <div class="grid gap-6 md:grid-cols-2 md:items-start">
        <div class="rounded-card bg-surface p-3 md:col-span-2">
            <ScreenCrop
                :name="ITEM.name"
                :x="ITEM.x"
                :y="ITEM.y"
                :w="ITEM.w"
                :h="ITEM.h"
                :alt="t(`landing.product.parts.${ITEM.key}.alt`)"
            />
        </div>

        <figure v-for="part in SECTIONS" :key="part.key">
            <figcaption class="mb-2 text-meta font-semibold uppercase tracking-widest text-ink-muted">
                {{ t(`landing.product.parts.${part.key}.label`) }}
            </figcaption>

            <div class="rounded-card bg-surface p-3">
                <ScreenCrop
                    :name="part.name"
                    :x="part.x"
                    :y="part.y"
                    :w="part.w"
                    :h="part.h"
                    :alt="t(`landing.product.parts.${part.key}.alt`)"
                />
            </div>
        </figure>
    </div>
</template>
