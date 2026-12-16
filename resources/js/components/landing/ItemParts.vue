<script setup>
import { useTranslations } from '../../composables/useTranslations.js';
import ScreenCrop from './ScreenCrop.vue';

/*
 * Delarna i *Everything connected*, se [[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-16 (2) punkt 6 och Tillägg 2026-12-16 (3).
 *
 * **Delarna står samtidigt.** Avsnittet säger att allt hör ihop med saken det
 * gäller, och det syns bara när itemets huvud och dess delar går att se på en
 * gång. En rundtur visade en del i taget, i en storlek där texten inte gick att
 * läsa. Alla utsnitt visar samma item, och inget rör sig av sig självt.
 *
 * **Kolumnerna får sluta på olika höjd** (punkt 1). Ett rutnät med delarna i
 * par gjorde varje rad lika hög som sin högsta del, och listorna i *Documents*
 * och *Tasks* fick klippas. Avsnittet slutar med kolumnerna, så skillnaden i
 * höjd blir inget hål.
 *
 * **Ett kort tar 85 % av bredden på mobil** (punkt 4), så att kanten på nästa
 * kort syns och visar att det finns fler. Inte mindre: med 2,5 kort hade texten
 * i utsnitten krympt till cirka 5 px.
 *
 * **`contents` och `order`.** Under `md:` upplöses kolumnerna, så att korten
 * blir delar av själva raden, och `order` sätter läsordningen. Från `md:` är
 * kolumnerna egna staplar.
 *
 * **Relationskartan kommer sist**, och visar fokusnivån: efter sakens egna
 * delar går blicken vidare till hur den hänger ihop med det närmaste runt den.
 */
const PARTS = [
    { key: 'item', name: 'product-details', x: 100, y: 80, w: 940, h: 200 },
    { key: 'details', name: 'product-details', x: 100, y: 300, w: 940, h: 360, column: 'left', order: 'order-1' },
    { key: 'documents', name: 'product-documents', x: 100, y: 5, w: 940, h: 810, column: 'right', order: 'order-2' },
    { key: 'costs', name: 'product-costs', x: 100, y: 620, w: 940, h: 330, column: 'left', order: 'order-3' },
    { key: 'tasks', name: 'product-tasks', x: 100, y: 5, w: 940, h: 965, column: 'right', order: 'order-4' },
    { key: 'history', name: 'product-history', x: 100, y: 510, w: 940, h: 490, column: 'left', order: 'order-5' },
    { key: 'relations', name: 'product-relations-focus', x: 180, y: 150, w: 1240, h: 700, column: 'left', order: 'order-6' },
];

/* Huvudet står för sig, utan etikett. */
const [ITEM, ...SECTIONS] = PARTS;

const COLUMNS = ['left', 'right'].map((column) => ({
    column,
    parts: SECTIONS.filter((part) => part.column === column),
}));

const { t } = useTranslations();
</script>

<template>
    <div>
        <div class="rounded-card bg-surface p-3">
            <ScreenCrop
                :name="ITEM.name"
                :x="ITEM.x"
                :y="ITEM.y"
                :w="ITEM.w"
                :h="ITEM.h"
                :alt="t(`landing.product.parts.${ITEM.key}.alt`)"
            />
        </div>

        <div
            role="region"
            :aria-label="t('landing.product.parts.region')"
            tabindex="0"
            class="mt-6 -mx-4 flex snap-x snap-mandatory scroll-px-4 items-start gap-4 overflow-x-auto px-4 pb-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2 md:mx-0 md:grid md:grid-cols-2 md:items-start md:gap-6 md:overflow-x-visible md:px-0 md:pb-0"
        >
            <div v-for="{ column, parts } in COLUMNS" :key="column" class="contents md:flex md:flex-col md:gap-6">
                <figure
                    v-for="part in parts"
                    :key="part.key"
                    class="w-[85%] shrink-0 snap-start md:order-none md:w-auto"
                    :class="part.order"
                >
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
        </div>
    </div>
</template>
