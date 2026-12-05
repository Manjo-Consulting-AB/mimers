<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import FormField from '../FormField.vue';
import UiButton from '../UiButton.vue';
import UiInput from '../UiInput.vue';
import {
    dateTimeInputValue,
    sameSeriesPointTime,
} from './fieldPresentation.js';
import { fetchSeriesPoints } from './seriesClient.js';
import { useTranslations } from '../../composables/useTranslations.js';

/*
 * Dialogen för ett värde i en serie: lägg till eller ändra, se
 * [[ADR-0115 Seriefält]] § 11 och issue 620.
 *
 * **Tidpunkten är nu förvald, i användarens tidszon.** Fältet är en
 * `datetime-local` och bär en NAIV lokal tid; servern tolkar den i
 * användarens tidszon (App\Actions\Field\FieldPointTime). Därför räknas
 * förvalet med `dateTimeInputValue()` ur samma zon och inte ur webbläsarens
 * klocka.
 *
 * **Sparas med *Save*, inte direkt.** Dialogen tar text — en anteckning — och
 * då gäller regeln att text sparas med en knapp (Tonys UI-regel 2026-11-14).
 *
 * **Dialogen säger till innan en tidpunkt ersätts.** Finns exakt den
 * tidpunkten redan i serien visas `replace_warning` medan användaren skriver;
 * servern ersätter värdet, och det ska inte vara en överraskning. Listan
 * hämtas när dialogen öppnas, samma JSON-väg som panelen använder.
 *
 * **Felen är formulärfel.** Fälten heter `at`, `value` och `note`, och
 * servern lägger både valideringsfel och seriens domänfel där, så de ritas på
 * rätt fält som i varje annat formulär.
 */
const props = defineProps({
    open: { type: Boolean, default: false },
    containerUlid: { type: String, required: true },
    itemUlid: { type: String, required: true },
    /* Fältet: `{id, label}`. */
    field: { type: Object, default: null },
    /* Värdet som ändras, eller null när ett nytt läggs till. */
    point: { type: Object, default: null },
    timezone: { type: String, default: null },
    trigger: { type: Object, default: null },
});

const emit = defineEmits(['close', 'saved']);

const { t } = useTranslations();

const dialogElement = ref(null);

const form = useForm({
    at: '',
    value: '',
    note: '',
});

/* Seriens värden, för ersättningsvarningen. */
const existing = ref([]);

const heading = computed(() => (props.point === null
    ? t('item.series.add_heading')
    : t('item.series.edit_heading')));

const url = computed(() => `/containers/${props.containerUlid}/items/${props.itemUlid}/fields/${props.field?.id}/points`);

/*
 * Finns den valda tidpunkten redan? Värdet som ändras jämförs inte med sig
 * självt — servern flyttar raden och ersätter ingen annan.
 */
const willReplace = computed(() => {
    if (!form.at) {
        return false;
    }

    return existing.value.some((point) => point.id !== (props.point?.id ?? null)
        && sameSeriesPointTime(point.at, form.at, props.timezone));
});

async function loadExisting() {
    if (props.field === null) {
        return;
    }

    try {
        // Hela serien, så varningen ser varje tidpunkt och inte bara den
        // första sidan.
        existing.value = await fetchSeriesPoints(url.value);
    } catch {
        // Utan listan kan dialogen inte varna i förväg; servern prövar
        // fortfarande regeln när den sparar.
        existing.value = [];
    }
}

watch(
    () => props.open,
    async (open) => {
        if (open) {
            form.clearErrors();
            form.at = props.point === null
                ? dateTimeInputValue(new Date(), props.timezone)
                : dateTimeInputValue(props.point.at, props.timezone);
            form.value = props.point?.value ?? '';
            form.note = props.point?.note ?? '';

            await nextTick();
            dialogElement.value?.showModal();
            await loadExisting();

            return;
        }

        if (dialogElement.value?.open) {
            dialogElement.value.close();
        }
    },
);

function save() {
    const options = {
        preserveScroll: true,
        // Stängningen är serverns svar och inte ett avbrott: `processing` är
        // fortfarande sant här, så den skyddade `close()` får inte användas.
        onSuccess: () => {
            emit('close');
            emit('saved');
        },
    };

    const body = {
        at: form.at,
        value: form.value,
        note: form.note.trim() === '' ? null : form.note.trim(),
    };

    if (props.point === null) {
        form.transform(() => body).post(url.value, options);

        return;
    }

    form.transform(() => body).patch(`${url.value}/${props.point.id}`, options);
}

function close() {
    if (form.processing) {
        return;
    }

    emit('close');
}

function onEscape(event) {
    event.preventDefault();

    close();
}

function onClosed() {
    props.trigger?.focus?.();
}
</script>

<template>
    <dialog
        ref="dialogElement"
        :aria-label="heading"
        class="m-0 h-full max-h-none w-full max-w-none bg-transparent p-0 backdrop:bg-ink/50"
        @cancel="onEscape"
        @close="onClosed"
    >
        <div class="flex h-full w-full items-center justify-center p-4">
            <button
                type="button"
                tabindex="-1"
                class="absolute inset-0 cursor-default"
                :aria-label="t('item.series.cancel')"
                @click="close"
            ></button>

            <form
                class="relative flex max-h-full w-full max-w-md flex-col gap-4 overflow-y-auto rounded-card border border-border bg-surface p-4"
                @submit.prevent="save"
            >
                <h2 class="min-w-0 break-words text-title font-semibold text-ink">{{ heading }}</h2>

                <FormField v-slot="{ describedBy }" :label="t('item.series.at')" id="series-value-at" :error="form.errors.at">
                    <input
                        id="series-value-at"
                        v-model="form.at"
                        type="datetime-local"
                        step="60"
                        required
                        :aria-describedby="describedBy"
                        class="min-h-11 w-full rounded-control border border-border bg-surface px-3 py-2 text-body text-ink outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                    >
                </FormField>

                <FormField v-slot="{ describedBy }" :label="t('item.series.value')" id="series-value-number" :error="form.errors.value">
                    <input
                        id="series-value-number"
                        v-model="form.value"
                        type="number"
                        step="any"
                        required
                        :aria-describedby="describedBy"
                        class="min-h-11 w-full rounded-control border border-border bg-surface px-3 py-2 text-body text-ink outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                    >
                </FormField>

                <FormField v-slot="{ describedBy }" :label="t('item.series.note')" id="series-value-note" :error="form.errors.note">
                    <UiInput
                        id="series-value-note"
                        v-model="form.note"
                        :described-by="describedBy"
                        name="series-value-note"
                        maxlength="255"
                    />
                </FormField>

                <!-- Varningen står före knapparna: den som läser dialogen ser
                     att sparningen ersätter ett värde innan hon trycker. -->
                <p v-if="willReplace" class="text-body text-warning">{{ t('item.series.replace_warning') }}</p>

                <div class="flex flex-wrap justify-end gap-2">
                    <UiButton variant="secondary" :disabled="form.processing" @click="close">
                        {{ t('item.series.cancel') }}
                    </UiButton>

                    <UiButton type="submit" :pending="form.processing">
                        {{ form.processing ? t('common.pending.default') : t('item.series.save') }}
                    </UiButton>
                </div>
            </form>
        </div>
    </dialog>
</template>
