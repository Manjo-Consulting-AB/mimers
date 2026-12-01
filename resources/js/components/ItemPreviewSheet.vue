<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import ItemPreview from './ItemPreview.vue';
import UiIcon from './UiIcon.vue';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Bottenarket, se issue 577 · [[ADR-0110 Kartans förhandsvisning]] § 10.
 *
 * **Samma ruta, en annan plats.** Arket ritar samma `ItemPreview` som
 * hovringen, i läget `embedded`: innehållet fästs inte vid noden utan ligger i
 * panelen nederst i fönstret. Hämtningen, cachen och avbrotten ägs av kartan
 * genom `useItemPreview` — arket frågar ingenting själv (§ 8).
 *
 * **Pekaren avgör, inte bredden.** Arket öppnas bara av ett tryck med
 * `pointerType` `touch` eller `pen`; musens klick går till nodens länk som
 * förut (§ 10).
 *
 * **Två åtgärder.** *Open item* är itemets sida, huvudåtgärden, och *Centre
 * here* är nodens befintliga adress. Båda är länkar med 44 px träffyta.
 *
 * **Fyra vägar ut.** *Close*, ett tryck utanför panelen, ett drag nedåt och
 * Escape. Escape ägs av `useItemPreview`, som stänger det översta lagret och
 * stoppar händelsen (§ 12); de tre andra säger bara `close` till kartan, som
 * lämnar tillbaka fokus till noden.
 */

const props = defineProps({
    /* Noden ur kartans data, med `anchor`: `{ulid, name, icon, icon_color, status, href, anchor}`. */
    node: { type: Object, required: true },
    /* Svaret från issue 574, eller null medan det hämtas eller efter ett fel. */
    preview: { type: Object, default: null },
    loading: { type: Boolean, default: false },
    failed: { type: Boolean, default: false },
    containerUlid: { type: String, required: true },
    /* Nodens befintliga adress — *Centre here*. */
    centreHref: { type: String, default: null },
});

const emit = defineEmits(['close']);

const { t } = useTranslations();

const itemHref = computed(() => `/containers/${props.containerUlid}/items/${props.node.ulid}`);

/* Så långt ned panelen dras innan arket stänger. */
const CLOSE_DRAG = 80;

const dragFrom = ref(null);
const dragOffset = ref(0);

function dragStart(event) {
    dragFrom.value = event.clientY;
    dragOffset.value = 0;
}

function dragMove(event) {
    if (dragFrom.value === null) {
        return;
    }

    dragOffset.value = Math.max(0, event.clientY - dragFrom.value);
}

function dragEnd() {
    if (dragFrom.value === null) {
        return;
    }

    const close = dragOffset.value >= CLOSE_DRAG;

    dragFrom.value = null;
    dragOffset.value = 0;

    if (close) {
        emit('close');
    }
}
</script>

<template>
    <div data-item-preview-sheet class="fixed inset-0 z-50">
        <!--
            Tryck utanför panelen. Dialogen täcker hela skärmen, så ytan
            utanför är en knapp och inte en bakgrund utan mål (issue 68a
            § Beslut 1).
        -->
        <button
            type="button"
            class="absolute inset-0 min-h-11 bg-ink/50"
            :aria-label="t('item.preview.close')"
            @click="emit('close')"
        ></button>

        <!--
            Panelen. Draghandtaget är den smala raden överst; ett drag nedåt
            flyttar panelen och stänger arket när det passerat tröskeln.
        -->
        <section
            role="dialog"
            :aria-label="t('item.preview.sheet')"
            data-item-preview-sheet-panel
            class="absolute inset-x-0 bottom-0 flex max-h-[85vh] flex-col rounded-t-card border border-border bg-surface shadow-card"
            :style="{ transform: `translateY(${dragOffset}px)` }"
        >
            <div
                class="flex items-center justify-between gap-2 px-4 pb-1 pt-2"
                @pointerdown="dragStart"
                @pointermove="dragMove"
                @pointerup="dragEnd"
                @pointercancel="dragEnd"
            >
                <span aria-hidden="true" class="mx-auto h-1 w-10 rounded-pill bg-ink-subtle"></span>

                <button
                    type="button"
                    class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-control text-ink-muted outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                    :aria-label="t('item.preview.close')"
                    @click="emit('close')"
                >
                    <UiIcon name="close" :size="20" />
                </button>
            </div>

            <div class="overflow-y-auto px-4 pb-2">
                <ItemPreview
                    embedded
                    :node="node"
                    :preview="preview"
                    :loading="loading"
                    :failed="failed"
                    :container-ulid="containerUlid"
                />
            </div>

            <div
                data-item-preview-sheet-actions
                class="flex flex-wrap items-center gap-2 border-t border-border p-4"
            >
                <Link
                    :href="itemHref"
                    class="flex min-h-11 items-center rounded-control bg-accent px-3 text-meta font-medium text-surface"
                >{{ t('item.preview.open_item') }}</Link>

                <Link
                    v-if="centreHref !== null"
                    :href="centreHref"
                    class="flex min-h-11 items-center rounded-control border border-border px-3 text-meta font-medium text-ink"
                >{{ t('item.preview.centre_here') }}</Link>
            </div>
        </section>
    </div>
</template>
