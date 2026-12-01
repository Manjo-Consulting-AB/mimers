<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import AttachmentUploadQueue from './AttachmentUploadQueue.vue';
import TransactionAttachmentPicker from './TransactionAttachmentPicker.vue';
import UiIcon from './UiIcon.vue';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Avsnittet *Documents* i transaktionsformuläret (issue 572 · [[ADR-0109
 * Bilagor på transaktioner]] § Riktning 4 och 12).
 *
 * **Uppladdningen och sparandet är två skilda operationer** (Riktning 4).
 * Filen laddas upp genom AttachmentUploadQueue.vue mot den vanliga
 * bilagerutten och blir en vanlig bilaga på itemet; först när servern svarat
 * läggs dess ULID bland formulärets val, och transaktionen sparas sedan med
 * `attachment_ids`. Ett avvisat sparande rör därför varken filen eller
 * valen — användaren kan rätta och spara igen. ULID:n kommer ur
 * `flash.attachment` som kön skickar vidare i `uploaded`.
 *
 * **De valda bilagorna är rader, inte en lista i en dialog.** Varje rad bär
 * filnamn och slag, och *Remove* tar bara bort kopplingen ur formuläret —
 * filen ligger kvar på itemet tills transaktionen sparas (Riktning 4 och 6).
 *
 * **Väljaren listar bara itemets egna bilagor**, eftersom `attachments` är
 * sidans lista utan ättlingarnas. Servern prövar samma regel på nytt i
 * App\Actions\Transaction\SyncTransactionAttachments.
 *
 * **Komponenten äger bara sitt utkast.** De valda ULID:n bor i förälderns
 * formulär genom `v-model`, så att en stängd dialog eller en misslyckad
 * sparning inte tappar dem.
 */
const props = defineProps({
    /* Itemets egna bilagor, ur sidans `attachments` — aldrig ättlingarnas. */
    attachments: { type: Array, required: true },
    /* De valda bilagornas ULID:n. */
    modelValue: { type: Array, default: () => [] },
    containerUlid: { type: String, required: true },
    itemUlid: { type: String, required: true },
    maxUploadBytes: { type: Number, required: true },
    containerAccount: { type: String, default: '' },
    containerIsInbox: { type: Boolean, default: false },
});

const emit = defineEmits(['update:modelValue', 'uploaded']);

const { t } = useTranslations();

const uploadButton = ref(null);
const pickerButton = ref(null);
const uploadDialog = ref(null);
const uploadOpen = ref(false);
const pickerOpen = ref(false);

/*
 * Raderna: de valda ULID:n slås upp i itemets bilagor. En ULID som inte
 * finns i listan ritas inte — servern är den som avgör om kopplingen är
 * giltig, och listan kommer ur samma sida som valet.
 */
const rows = computed(() => props.modelValue
    .map((ulid) => props.attachments.find((attachment) => attachment.ulid === ulid))
    .filter(Boolean));

function kindLabel(attachment) {
    return t(`item.attachment.kind.${attachment.kind}`);
}

function remove(ulid) {
    emit('update:modelValue', props.modelValue.filter((candidate) => candidate !== ulid));
}

/* En lyckad uppladdning är ett nytt val — filen ligger redan på itemet. */
function onUploaded(_name, ulid) {
    if (ulid !== null && ! props.modelValue.includes(ulid)) {
        emit('update:modelValue', [...props.modelValue, ulid]);
    }

    emit('uploaded', ulid);
}

function openUpload() {
    uploadOpen.value = true;
}

function openPicker() {
    pickerOpen.value = true;
}

/* Den tomma väljarens *Upload* lämnar över hit, efter att ha stängt sig. */
function uploadFromPicker() {
    pickerOpen.value = false;

    nextTick(() => {
        uploadOpen.value = true;
    });
}

function applySelection(selection) {
    emit('update:modelValue', selection);
}

watch(
    () => uploadOpen.value,
    async (open) => {
        if (open) {
            await nextTick();

            uploadDialog.value?.showModal();

            return;
        }

        uploadDialog.value?.close();
    },
);

/* Esc och stängningsknappen fyrar `close`: flaggan följer med, fokus går tillbaka. */
function onUploadClosed() {
    uploadOpen.value = false;
    uploadButton.value?.focus();
}

function closeUpload() {
    uploadDialog.value?.close();
}

/* Väljarens egen stängning; valet lämnas bara genom `done`. */
function onPickerClosed() {
    pickerOpen.value = false;
    pickerButton.value?.focus();
}
</script>

<template>
    <div class="flex flex-col gap-2">
        <p class="text-meta font-medium text-ink">{{ t('item.cost.documents_heading') }}</p>

        <p v-if="rows.length === 0" class="text-meta text-ink-muted">
            {{ t('item.cost.documents_none') }}
        </p>

        <ul v-else class="flex flex-col gap-1">
            <li
                v-for="row in rows"
                :key="row.ulid"
                class="flex flex-wrap items-center gap-3 rounded border border-border bg-surface px-3 py-2"
            >
                <span class="font-medium text-ink">{{ row.filename }}</span>
                <span class="text-meta text-ink-muted">{{ kindLabel(row) }}</span>

                <button
                    type="button"
                    class="ml-auto inline-flex min-h-11 items-center text-meta font-medium text-danger hover:underline focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                    @click="remove(row.ulid)"
                >
                    {{ t('item.cost.documents_remove') }}
                </button>
            </li>
        </ul>

        <div class="flex flex-wrap items-center gap-3">
            <button
                ref="uploadButton"
                type="button"
                class="inline-flex min-h-11 items-center justify-center rounded-control border border-border bg-surface px-3 text-meta font-medium text-ink outline-none hover:bg-surface-sunken focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                @click="openUpload"
            >
                {{ t('item.cost.documents_upload') }}
            </button>

            <button
                ref="pickerButton"
                type="button"
                class="inline-flex min-h-11 items-center justify-center rounded-control border border-border bg-surface px-3 text-meta font-medium text-ink outline-none hover:bg-surface-sunken focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                @click="openPicker"
            >
                {{ t('item.cost.documents_select') }}
            </button>
        </div>

        <!--
            Uppladdningsytan ligger i en dialog och flyttas till `<body>`:
            formuläret den ritas i är redan en `<form>`, och kön bär sin egen.
        -->
        <Teleport to="body">
            <dialog
                ref="uploadDialog"
                :aria-label="t('item.cost.documents_upload_heading')"
                class="m-0 h-full max-h-none w-full max-w-none bg-transparent p-0 backdrop:bg-ink/50"
                @close="onUploadClosed"
            >
                <div class="flex h-full w-full flex-col justify-end md:items-center md:justify-center">
                    <button
                        type="button"
                        class="absolute inset-0 min-h-11"
                        :aria-label="t('item.form.parent_cancel')"
                        @click="closeUpload"
                    ></button>

                    <div
                        class="relative flex max-h-full w-full flex-col gap-3 overflow-y-auto rounded-t-card bg-surface p-4 md:max-w-lg md:rounded-card md:border md:border-border"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <h2 class="text-title font-semibold text-ink">
                                {{ t('item.cost.documents_upload_heading') }}
                            </h2>

                            <button
                                type="button"
                                class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-control border border-border text-ink-muted"
                                :aria-label="t('item.form.parent_cancel')"
                                @click="closeUpload"
                            >
                                <UiIcon name="close" :size="20" class="h-5 w-5" />
                            </button>
                        </div>

                        <AttachmentUploadQueue
                            :container-ulid="containerUlid"
                            :item-ulid="itemUlid"
                            :max-upload-bytes="maxUploadBytes"
                            :container-account="containerAccount"
                            :container-is-inbox="containerIsInbox"
                            @uploaded="onUploaded"
                        />
                    </div>
                </div>
            </dialog>
        </Teleport>

        <TransactionAttachmentPicker
            :open="pickerOpen"
            :trigger="pickerButton"
            :attachments="attachments"
            :selected="modelValue"
            @done="applySelection"
            @upload="uploadFromPicker"
            @close="onPickerClosed"
        />
    </div>
</template>
