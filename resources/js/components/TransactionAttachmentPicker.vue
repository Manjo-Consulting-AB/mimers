<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import FormField from './FormField.vue';
import UiButton from './UiButton.vue';
import UiIcon from './UiIcon.vue';
import UiInput from './UiInput.vue';
import { formatDateOnly } from './itemPresentation.js';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Väljaren för transaktionens dokument (issue 572 · [[ADR-0109 Bilagor på
 * transaktioner]] § Riktning 4 och 12).
 *
 * **Den väljer bland itemets egna, levande bilagor.** Listan kommer som en
 * prop från föräldern — samma `attachments` som formuläret fick ur sidans
 * props — och väljaren frågar aldrig servern. Ättlingarnas bilagor finns
 * aldrig här: en transaktion kan bara kopplas till en bilaga på sitt eget
 * item (Riktning 2), och servern prövar samma regel på nytt.
 *
 * **Sökningen filtrerar på filnamn i klienten.** Listan är redan hämtad, och
 * en fråga per tangenttryck hade varit en andra väg till samma lista (samma
 * linje som ItemTargetPicker och ParentPicker).
 *
 * **Valet är flera.** Varje rad har en kryssruta, och *Done* lämnar hela
 * mängden till föräldern. En stängning utan *Done* kastar ändringen —
 * väljaren äger bara sitt utkast, och förälderns val står kvar orört.
 *
 * **Ett item utan bilagor erbjuder uppladdningen i stället.** Den tomma
 * texten säger varför listan är tom, och *Upload* lämnar över till
 * förälderns uppladdningsyta (Riktning 4: filen blir en vanlig bilaga på
 * itemet, och först därefter kan den väljas).
 *
 * Mönstret är ItemTargetPicker: `Teleport` till `<body>`, `showModal()` som
 * webbläsarens fokusfälla, Esc som stänger genom `close`, och tokens i
 * stället för råa färger. Rubriken och de övriga orden står i
 * `lang/en/ui.php`; väljaren bär ingen egen mening.
 */
const props = defineProps({
    /* Sant medan dialogen är öppen. Anroparen äger tillståndet. */
    open: { type: Boolean, default: false },
    /* Elementet som öppnade dialogen: fokus tillbaka dit när den stängs. */
    trigger: { type: Object, default: null },
    /* Itemets egna bilagor, nyast först enligt serverns sortering. */
    attachments: { type: Array, required: true },
    /* De ULID:n som redan är valda i formuläret. */
    selected: { type: Array, default: () => [] },
});

const emit = defineEmits(['close', 'done', 'upload']);

const { t } = useTranslations();
const page = usePage();

const dialogElement = ref(null);
const query = ref('');
const chosen = ref([]);

const locale = computed(() => page.props.locale);

/* Sökningen jämför filnamnet, skiftlägesoberoende, och ingenting annat. */
const filtered = computed(() => {
    const needle = query.value.trim().toLowerCase();

    if (needle === '') {
        return props.attachments;
    }

    return props.attachments.filter((attachment) => String(attachment.filename).toLowerCase().includes(needle));
});

function isChosen(ulid) {
    return chosen.value.includes(ulid);
}

function toggle(ulid) {
    chosen.value = isChosen(ulid)
        ? chosen.value.filter((candidate) => candidate !== ulid)
        : [...chosen.value, ulid];
}

/* Uppladdningsdatumet är en tidsstämpel; bara datumdelen ritas här. */
function uploadedOn(attachment) {
    return formatDateOnly(String(attachment.created_at ?? '').slice(0, 10), locale.value);
}

function kindLabel(attachment) {
    return t(`item.attachment.kind.${attachment.kind}`);
}

/*
 * Varje öppning börjar från förälderns val, med tomt sökord — ett kvarglömt
 * filter hade gömt rader användaren inte bett om att gömma.
 */
watch(
    () => props.open,
    async (open) => {
        if (open) {
            query.value = '';
            chosen.value = [...props.selected];

            await nextTick();

            dialogElement.value?.showModal();

            return;
        }

        dialogElement.value?.close();
    },
);

function done() {
    emit('done', [...chosen.value]);

    dialogElement.value?.close();
}

function close() {
    dialogElement.value?.close();
}

/* Utan bilagor är uppladdningen vägen vidare, och väljaren stänger först. */
function upload() {
    emit('upload');

    dialogElement.value?.close();
}

function onClosed() {
    emit('close');

    props.trigger?.focus();
}
</script>

<template>
    <!--
        Dialogen flyttas till `<body>`: den står inte inne i den form som
        öppnade den, och en modal hör högst upp i dokumentet.
    -->
    <Teleport to="body">
        <dialog
            ref="dialogElement"
            :aria-label="t('item.cost.documents_picker_heading')"
            class="m-0 h-full max-h-none w-full max-w-none bg-transparent p-0 backdrop:bg-ink/50"
            @close="onClosed"
        >
            <div class="flex h-full w-full flex-col justify-end md:items-center md:justify-center">
                <!-- Ytan utanför panelen: dialogen täcker hela skärmen. -->
                <button
                    type="button"
                    class="absolute inset-0 min-h-11"
                    :aria-label="t('item.form.parent_cancel')"
                    @click="close"
                ></button>

                <div
                    class="relative flex max-h-full w-full flex-col gap-3 overflow-y-auto rounded-t-card bg-surface p-4 md:max-w-md md:rounded-card md:border md:border-border"
                >
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-title font-semibold text-ink">
                            {{ t('item.cost.documents_picker_heading') }}
                        </h2>

                        <button
                            type="button"
                            class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-control border border-border text-ink-muted"
                            :aria-label="t('item.form.parent_cancel')"
                            @click="close"
                        >
                            <UiIcon name="close" :size="20" class="h-5 w-5" />
                        </button>
                    </div>

                    <FormField
                        v-slot="{ describedBy }"
                        :label="t('item.cost.documents_search')"
                        id="transaction-document-search"
                    >
                        <UiInput
                            id="transaction-document-search"
                            v-model="query"
                            type="search"
                            :described-by="describedBy"
                            autofocus
                        />
                    </FormField>

                    <div class="flex max-h-80 flex-col gap-1 overflow-y-auto">
                        <template v-if="attachments.length > 0">
                            <label
                                v-for="attachment in filtered"
                                :key="attachment.ulid"
                                :for="`transaction-document-${attachment.ulid}-checkbox`"
                                class="flex min-h-11 cursor-pointer items-center gap-3 rounded-control px-2 py-1 text-left text-body text-ink outline-none focus-within:ring-2 focus-within:ring-focus focus-within:ring-offset-2 hover:bg-surface-sunken"
                            >
                                <input
                                    :id="`transaction-document-${attachment.ulid}-checkbox`"
                                    type="checkbox"
                                    class="h-4 w-4"
                                    :checked="isChosen(attachment.ulid)"
                                    @change="toggle(attachment.ulid)"
                                />

                                <span class="flex min-w-0 flex-col">
                                    <span class="truncate font-medium">{{ attachment.filename }}</span>
                                    <span class="text-meta text-ink-muted">
                                        {{ kindLabel(attachment) }} · {{ uploadedOn(attachment) }}
                                    </span>
                                </span>
                            </label>

                            <p v-if="filtered.length === 0" class="px-2 text-body text-ink-muted">
                                {{ t('item.cost.documents_no_match') }}
                            </p>
                        </template>

                        <!-- Utan bilagor erbjuds uppladdningen i stället. -->
                        <div v-else class="flex flex-col gap-2 px-2">
                            <p class="text-body text-ink-muted">{{ t('item.cost.documents_picker_empty') }}</p>

                            <UiButton type="button" @click="upload">
                                {{ t('item.cost.documents_upload') }}
                            </UiButton>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-meta text-ink-muted">
                            {{ t('item.cost.documents_selected', { count: chosen.length }) }}
                        </p>

                        <UiButton type="button" @click="done">
                            {{ t('item.cost.documents_done') }}
                        </UiButton>
                    </div>
                </div>
            </div>
        </dialog>
    </Teleport>
</template>
