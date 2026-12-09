<script setup>
import { computed, nextTick, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import LinkedText from './LinkedText.vue';
import { financesTabUrl } from './attachmentPresentation.js';
import { formatDateOnly } from './itemPresentation.js';
import { useFormat } from '../composables/useFormat.js';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Bildvisaren och PDF-visaren (M57 · issue 372), utbruten ur
 * ItemAttachmentSection.vue så att bilagefliken och containerns Documents-flik
 * använder samma dialog.
 *
 * Ett enda `<dialog>` per sida och inte ett per rad: raden är en länk, dialogen
 * är en yta, och tio dolda dialoger hade varit tio element som ingen ser.
 *
 * `attachment` är raden som visas (`null` när visaren är stängd) och `preview`
 * är dess `attachmentPreview()`-objekt. Föräldern äger raden: `open()` ber den
 * sätta raden genom `update:attachment`, väntar på `nextTick` och kör
 * `showModal()`, och stängningen sätter den till `null` på samma väg.
 *
 * Fokus går tillbaka till `trigger` — <dialog> gör det av sig själv, men bara
 * till ett element som fortfarande finns, och det vet bara den här filen.
 * Därför sätts fokus uttryckligen i stället för att litas på.
 *
 * **Bilagans transaktioner står under filen** (issue 573 · [[ADR-0109 Bilagor
 * på transaktioner]] § Riktning 12): samma rader som bilagefliken ritar, med
 * beskrivning, datum och belopp, och de leder till itemets flik *Finances*.
 * Raderna kommer ur `attachment.transactions`, som AttachmentResource bär när
 * servern har eager-laddat relationen; saknas nyckeln ritas ingenting.
 *
 * Bilden ritas som förut — källan är `medium` och originalet när den varianten
 * saknas. En PDF ritas i SAMMA dialog, i en ram mot filoriginet, och ramen
 * skapas först när dialogen öppnas — ingen förfrågan mot filoriginet förrän
 * användaren ber om den.
 */
const props = defineProps({
    attachment: { type: Object, default: null },
    preview: { type: Object, default: null },
    /*
     * Var bilagan hör hemma, för raderna under filen (issue 573 ·
     * [[ADR-0109 Bilagor på transaktioner]] § Riktning 12). Bilagans
     * transaktioner leder till itemets flik *Finances*, och `container-ulid`
     * är containern adressen byggs i. `item-ulid` är reserven: en ättlings
     * rad bär sitt eget `item`, medan itemets egen bilaga inte gör det.
     */
    containerUlid: { type: String, default: null },
    itemUlid: { type: String, default: null },
});

const emit = defineEmits(['update:attachment']);

const { t } = useTranslations();
const { formatLocale, formatSignedAmount } = useFormat();

/*
 * Transaktionernas adress. Alla rader under samma bilaga hör till samma item
 * — en koppling kräver samma item (ADR-0109 § Riktning 2) — så adressen
 * räknas en gång och inte per rad.
 */
const transactionsHref = computed(() => {
    const itemUlid = props.attachment?.item?.ulid ?? props.itemUlid;

    return props.containerUlid && itemUlid ? financesTabUrl(props.containerUlid, itemUlid) : null;
});

const viewerTrigger = ref(null);
const viewerElement = ref(null);

async function open(attachment, trigger) {
    viewerTrigger.value = trigger ?? null;
    emit('update:attachment', attachment);

    // Innehållet är `v-if="attachment"` och finns alltså inte i DOM:en förrän
    // Vue har patchat. `autofocus` läses av `showModal()`, inte av webbläsaren
    // senare, så utan väntan landar första fokus på nedladdningslänken.
    await nextTick();

    viewerElement.value?.showModal();
}

/*
 * Stänger visaren. Anropas av stängknappen; Esc går samma väg genom dialogens
 * `close`-händelse, som webbläsaren fyrt av även då.
 */
function closeViewer() {
    viewerElement.value?.close();
}

function onViewerClosed() {
    emit('update:attachment', null);
    viewerTrigger.value?.focus();
    viewerTrigger.value = null;
}

defineExpose({ open });
</script>

<template>
    <dialog
        ref="viewerElement"
        class="m-auto max-h-[90vh] max-w-full overflow-auto rounded border border-border bg-surface p-4 backdrop:bg-shell/50"
        :class="attachment && preview?.frame ? 'w-[min(64rem,95vw)]' : ''"
        @close="onViewerClosed"
    >
        <div
            v-if="attachment && preview"
            class="flex flex-col gap-3"
            :class="preview.frame ? 'w-full' : 'max-w-3xl'"
        >
            <h3 class="text-lg font-semibold">
                {{ preview.frame ? t('item.attachment.pdf_viewer_heading') : t('item.attachment.viewer_heading') }}
            </h3>

            <!--
                Ramen bär ingen isolering: det är 61a:s CSP som stänger av
                skriptet i dokumentet, och en sådan hade slagit av
                webbläsarens egen läsare med. `title` är filnamnet ur datan.
            -->
            <iframe
                v-if="preview.frame"
                :src="preview.frame"
                :title="attachment.filename"
                class="h-[75vh] w-full rounded border border-border"
            ></iframe>

            <img
                v-else
                :src="preview.image"
                :alt="attachment.filename"
                class="max-h-[70vh] max-w-full object-contain"
            >

            <p v-if="preview.frame" class="text-sm text-ink-muted">{{ t('item.attachment.pdf_fallback') }}</p>

            <div class="flex flex-wrap items-center gap-3">
                <span class="font-medium text-ink">{{ attachment.filename }}</span>

                <a
                    :href="`/files/${attachment.ulid}?download=1`"
                    class="inline-flex min-h-11 items-center font-medium text-accent hover:underline"
                >
                    {{ t('item.attachment.download') }}
                </a>

                <!--
                    Stängningen är returvägen ut och det minst ingripande
                    elementet i ytan. Utan `autofocus` landar första fokus på
                    nedladdningslänken, och första Enter startar en
                    nedladdning användaren inte bad om.
                -->
                <button
                    type="button"
                    autofocus
                    class="ml-auto inline-flex min-h-11 items-center text-sm font-medium text-ink-muted hover:underline"
                    @click="closeViewer"
                >
                    {{ t('item.attachment.viewer_close') }}
                </button>
            </div>

            <!--
                Bilagans transaktioner (issue 573 · [[ADR-0109 Bilagor på
                transaktioner]] § Riktning 12): samma rader som bilagefliken
                och containerns *Documents* ritar, med beskrivning, datum och
                belopp, och varje rad leder till itemets flik *Finances*.
                Blocket ritas bara när bilagan är kopplad till något.
            -->
            <div v-if="(attachment.transactions ?? []).length > 0" class="border-t border-border pt-3">
                <p class="text-sm font-medium text-ink-subtle">
                    {{ t('item.attachment.transactions_heading') }}
                </p>

                <div class="mt-1 flex flex-col gap-1">
                    <!--
                        Beskrivningen bär itemlänkar och ritas med LinkedText
                        (M134 · issue 651 · [[ADR-0120 Länkar mellan items i
                        fler fält]] § 4). Raden är ingen länk runt hela texten:
                        en itemlänk inuti en yttre länk hade blivit två länkar
                        i varandra. Datum och belopp leder fortfarande till
                        itemets flik *Finances*. Beskrivningen är frivillig
                        (issue 606 · ADR-0114 § 8): utan den ritas ingenting i
                        dess ställe.
                    -->
                    <div
                        v-for="transaction in attachment.transactions"
                        :key="transaction.ulid"
                        class="flex min-h-11 flex-wrap items-center gap-x-2 text-sm"
                    >
                        <LinkedText
                            v-if="transaction.description"
                            :text="transaction.description"
                            :links="transaction.item_links ?? {}"
                            class="font-medium text-ink [&_a]:text-accent [&_a]:underline"
                        />
                        <Link
                            :href="transactionsHref"
                            class="inline-flex min-h-11 items-center gap-x-2 text-accent hover:underline"
                        >
                            <span class="text-ink-muted">{{ formatDateOnly(transaction.incurred_on, formatLocale) }}</span>
                            <span class="text-ink">{{ formatSignedAmount(transaction.amount, transaction.currency, transaction.kind) }}</span>
                        </Link>
                    </div>
                </div>
            </div>
        </div>
    </dialog>
</template>
