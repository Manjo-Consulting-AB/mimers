<script setup>
import { computed, onMounted, watch } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import CurrencyField from './CurrencyField.vue';
import FormField from './FormField.vue';
import TaxonomyPicker from './TaxonomyPicker.vue';
import TransactionDocuments from './TransactionDocuments.vue';
import UiButton from './UiButton.vue';
import UiInput from './UiInput.vue';
import { useTranslations } from '../composables/useTranslations.js';
import { useFormat } from '../composables/useFormat.js';
import { useErrorFocus } from '../pages/Auth/useErrorFocus.js';

/*
 * Formuläret för en ny kostnadsrad — utbrutet ur ItemCostSection.vue (issue
 * 369 · M56) så att containerns *Costs*-flik kan rita samma formulär. Reglerna
 * är oförändrade: de bor i App\Actions\Transaction och prövas på servern, och ett
 * domänfel kommer tillbaka som ett fältfel.
 *
 * **`itemUlid` är `null` när ytan inte vet vilket item raden hör till.** Då är
 * *Save* avstängd och en mening vid knappen säger varför; formuläret postar
 * aldrig mot en adress utan item.
 *
 * **`returnTo` är returadressen.** Sätts den skickas den som `return`, och
 * servern (App\Http\Controllers\ItemTransactionController::store) låter svaret landa
 * där om adressen godkänns av TaskCreateController::safeReturn().
 *
 * **Datumet kan förifyllas ur adressen**: kostnadskroken
 * ([[ADR-0016 Kostnadsregistrering]]) leder hit med `?incurred_on=YYYY-MM-DD`.
 * En sträng som inte är ett datum ignoreras, och fältet står tomt.
 *
 * **Datumet och beskrivningen är frivilliga** (issue 606 · [[ADR-0114 Format
 * för tal och datum]] § 8). Ett tomt datum skickas inte, och servern daterar
 * raden idag i användarens tidszon; hjälptexten under fältet säger det.
 * Beskrivningen skickas som `null` när den är tom.
 *
 * **Leverantörerna är en OPTIONAL prop** (`costSuppliers`), hämtad med en
 * partiell omladdning när formuläret ritas och om efter varje skrivning — en
 * skrivning är en vanlig besökning och bär inte en optional prop.
 *
 * **Dokumenten är en OPTIONAL prop** (`attachments`, issue 572 ·
 * [[ADR-0109 Bilagor på transaktioner]] § Riktning 4 och 12). Skickas den
 * ritar formuläret avsnittet *Documents* och skickar `attachment_ids`;
 * containerns kostnadsflik skickar ingen, och då ritas inget avsnitt och
 * `attachment_ids` lämnar aldrig formuläret — kopplingarna står kvar
 * (Riktning 10). Uppladdningen sker före sparandet, genom
 * AttachmentUploadQueue.vue, så en misslyckad sparning lämnar filen på
 * itemet och valet i formuläret.
 *
 * **Taggarna** (issue 2368 · [[ADR-0124 Taggar på transaktioner]] § 9) väljs
 * ur containerns levande taggar, och formuläret skapar inga nya (§ 2). Har
 * containern inga ritas inget fält, och `tags` lämnar aldrig formuläret.
 */
const props = defineProps({
    containerUlid: { type: String, required: true },
    itemUlid: { type: String, default: null },
    /* Formulärets förval: `{currency}` ur containerns arv ([[ADR-0037 Valutans arv]]). */
    costDefaults: { type: Object, required: true },
    returnTo: { type: String, default: null },
    /* Itemets egna bilagor, eller `null` där formuläret inte ska ha *Documents*. */
    attachments: { type: Array, default: null },
    /* Containerns levande taggar, `{ulid, name, color}`. */
    transactionTags: { type: Array, default: () => [] },
});

const emit = defineEmits(['created', 'dirty']);

const { t } = useTranslations();
const { parseAmount, formatAmountExample } = useFormat();
const { focusFirstError } = useErrorFocus();
const page = usePage();

const suppliers = computed(() => page.props.costSuppliers ?? []);

/* Dokumentavsnittet ritas bara där föräldern skickar itemets bilagor. */
const hasDocuments = computed(() => props.attachments !== null);

/* Utan taggar att välja på finns inget fält. */
const hasTags = computed(() => props.transactionTags.length > 0);

/* Uppladdningsytans och kvotens värden, samma delade proppar som bilagefliken. */
const maxUploadBytes = computed(() => page.props.maxUploadBytes ?? 0);
const containerAccount = computed(() => page.props.container?.account ?? '');
const containerIsInbox = computed(() => page.props.containerIsInbox ?? false);

/*
 * Containerns urval av valutor för kostnader — issue 1254 · [[ADR-0078
 * Valutor ur ISO 4217]] § 4 och 5.
 *
 * **En tom lista betyder alla valutor**, och då är fältet den vanliga
 * sökrutan. **Högst sex markerade valutor ger en enkel väljare**; fler ger
 * sökrutan igen, begränsad till urvalet. Tröskeln räknas på det MARKERADE
 * urvalet, inte på valen i väljaren — standardvalutan läggs till i listan
 * nedanför utan att räknas in, eftersom den alltid är tillåten utan att stå
 * i urvalet.
 */
const allowedCodes = computed(() => props.costDefaults.allowed_currencies ?? []);

const simpleCurrencySelect = computed(
    () => allowedCodes.value.length > 0 && allowedCodes.value.length <= 6,
);

/* Namnen ur den delade, LATA `currencies`-proppen. Saknas den blir koden
   etiketten — fältet fungerar utan namn och hämtar dem inte i onödan. */
const currencyNames = computed(() => Object.fromEntries(
    (page.props.currencies ?? []).map((option) => [option.code, option.name]),
));

function currencyLabel(code) {
    const name = currencyNames.value[code];

    return name && name !== code ? `${code} · ${name}` : code;
}

/* Väljarens val: standardvalutan PLUS urvalet, utan dubbletter — standard-
   valutan är förvald genom formulärets värde och får aldrig saknas i listan. */
const currencyChoices = computed(() => [
    ...new Set([props.costDefaults.currency, ...allowedCodes.value]),
].sort());

/* CurrencyField vill ha `{code, name}`; namnet faller tillbaka på koden. */
const currencyChoicesWithNames = computed(() => currencyChoices.value.map((code) => ({
    code,
    name: currencyNames.value[code] ?? code,
})));

function loadSuppliers() {
    // Motparterna hämtas för formulärets riktning (`kind`, ADR-0102 § Riktning
    // 6): en intäkts motparter är inte en utgifts leverantörer.
    // Namnen på valutorna behövs bara när containern har ett urval; utan
    // urval visar CurrencyField hela listan och hämtar den själv vid fokus.
    router.reload({
        data: { kind: form.kind },
        only: allowedCodes.value.length > 0
            ? ['costSuppliers', 'currencies']
            : ['costSuppliers'],
    });
}

onMounted(loadSuppliers);

function focusForm() {
    document.getElementById('cost-incurred-on')?.focus();
}

defineExpose({ focusForm });

function hookedDate() {
    const varde = new URLSearchParams(page.url.split('?')[1] ?? '').get('incurred_on');

    return varde !== null && /^\d{4}-\d{2}-\d{2}$/.test(varde) ? varde : '';
}

const form = useForm({
    incurred_on: hookedDate(),
    amount: '',
    currency: props.costDefaults.currency,
    description: '',
    quantity: '',
    kind: 'expense',
    counterparty: '',
    attachment_ids: [],
    tags: [],
});

/* Felet ligger på `tags` eller `tags.N`, som i ItemForm. */
const tagError = computed(() => {
    const key = Object.keys(form.errors).find((name) => name === 'tags' || name.startsWith('tags.'));

    return key === undefined ? undefined : form.errors[key];
});

/* Motpartens etikett följer riktningen, och förslagen hämtas om när den byts. */
const counterpartyLabel = computed(() => t(
    form.kind === 'income' ? 'item.cost.form_received_from' : 'item.cost.form_paid_to',
));

watch(() => form.kind, loadSuppliers);

watch(() => form.isDirty, (dirty) => emit('dirty', dirty), { immediate: true });

function submit() {
    if (props.itemUlid === null) {
        return;
    }

    // Webben avvisar ett ogiltigt belopp själv: står formatets
    // tusentalsavgränsare någon annanstans än före exakt tre siffror, eller
    // är texten inte ett tal alls (`abc`, `12,,5`, `1.200,50` i ett format
    // där kommat är decimaltecken), ger parseAmount() `null`
    // ([[ADR-0114 Format för tal och datum]] § 6). Då lämnar formuläret
    // aldrig webbläsaren och fältet visar exemplet i användarens format
    // (issue 615). Servern kan inte göra den bedömningen åt oss, eftersom
    // `MinorUnits` godtar komma som decimaltecken och skulle spara texten.
    form.clearErrors('amount', 'quantity');

    if (parseAmount(form.amount) === null) {
        form.setError('amount', t('error.cost.amount_format_invalid', { example: formatAmountExample() }));
    }

    if (parseAmount(form.quantity) === null) {
        form.setError('quantity', t('error.cost.amount_format_invalid', { example: formatAmountExample() }));
    }

    if (form.errors.amount || form.errors.quantity) {
        focusFirstError();
        return;
    }

    form
        .transform((data) => {
            // Beloppet och antalet tolkas ur användarens format först
            // ([[ADR-0114 Format för tal och datum]] § 6), så att `33 100,00`
            // och `33,100.00` når servern som `33100.00`. Fältet behåller det
            // användaren skrev; bara kroppen som skickas är omräknad.
            const body = props.returnTo === null
                ? { ...data }
                : { ...data, return: props.returnTo };

            body.amount = parseAmount(data.amount);
            body.quantity = parseAmount(data.quantity);

            // Ett tomt datum skickas inte alls ([[ADR-0114 Format för tal och
            // datum]] § 8): servern sätter dagens datum i användarens tidszon.
            if (body.incurred_on === '') {
                delete body.incurred_on;
            }

            // En tom beskrivning lagras som `NULL` (ADR-0114 § 8).
            if (typeof body.description === 'string' && body.description.trim() === '') {
                body.description = null;
            }

            // Utan itemets bilagor — containerns kostnadsflik — skickas ingen
            // lista alls, och då rör servern inte kopplingarna (ADR-0109
            // § Riktning 10).
            if (! hasDocuments.value) {
                delete body.attachment_ids;
            }

            // Utan fältet skickas ingen lista (ADR-0124 § 3).
            if (! hasTags.value) {
                delete body.tags;
            }

            return body;
        })
        .post(`/containers/${props.containerUlid}/items/${props.itemUlid}/costs`, {
            // Sidan är lång, och ett hopp till toppen efter en skriven rad tappar
            // läsarens plats.
            preserveScroll: true,
            // Datumet och valutan står kvar: de är förval man sällan byter mellan
            // två rader, och att nollställa dem hade gjort varje ny rad till en
            // ny fråga om samma sak. Förvalet flyttas till det som står kvar
            // (form.defaults()), så nästa rad mäts mot det och isDirty blir falsk.
            onSuccess: () => {
                // Dokumentvalen hör till raden som sparades; nästa rad börjar
                // tom. Sätts före reset() så att defaults() mäter mot det nya
                // förvalet och isDirty blir falsk.
                form.attachment_ids = [];
                form.tags = [];
                form.reset('amount', 'description', 'counterparty', 'quantity');
                form.defaults();
                loadSuppliers();
                emit('created');
            },
            // Också ett avvisat formulär svarar med en besökning, så proppen
            // töms även här — se loadSuppliers().
            onError: () => {
                focusFirstError();
                loadSuppliers();
            },
        });
}
</script>

<template>
    <form class="flex flex-col gap-4" @submit.prevent="submit">
        <!--
            Riktningen (issue 1781 · ADR-0102 § Riktning 6): ett segmentval av
            två radioknappar, *Expense* förvald. Etiketten är hela träffytan
            (minst 44 px) och valet markeras med kantlinje och text, inte bara
            färg.
        -->
        <fieldset class="flex flex-col gap-1">
            <legend class="text-meta font-medium text-ink">{{ t('item.cost.form_kind') }}</legend>

            <div class="mt-1 grid grid-cols-2 gap-2" role="radiogroup">
                <label
                    v-for="option in ['expense', 'income']"
                    :key="option"
                    :for="`cost-kind-${option}`"
                    class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-control border px-3 text-body font-medium text-ink focus-within:ring-2 focus-within:ring-focus focus-within:ring-offset-2"
                    :class="form.kind === option ? 'border-accent bg-accent-soft' : 'border-border bg-surface'"
                >
                    <input
                        :id="`cost-kind-${option}`"
                        v-model="form.kind"
                        type="radio"
                        name="cost-kind"
                        :value="option"
                        class="sr-only"
                    />
                    {{ t(`item.cost.kind_${option}`) }}
                </label>
            </div>
        </fieldset>

        <FormField
            v-slot="{ describedBy }"
            :label="t('item.cost.form_incurred_on')"
            id="cost-incurred-on"
            :error="form.errors.incurred_on"
        >
            <UiInput
                id="cost-incurred-on"
                v-model="form.incurred_on"
                :described-by="[describedBy, 'cost-incurred-on-hint'].filter(Boolean).join(' ')"
                type="date"
            />

            <!--
                Hjälptexten säger vad ett tomt datum blir (issue 606 ·
                [[ADR-0114 Format för tal och datum]] § 8). Den binds in i
                `aria-describedby`, så skärmläsaren läser den med fältet.
            -->
            <p id="cost-incurred-on-hint" class="text-meta text-ink-muted">
                {{ t('item.cost.form_incurred_on_hint') }}
            </p>
        </FormField>

        <FormField
            v-slot="{ describedBy }"
            :label="t('item.cost.form_amount')"
            id="cost-amount"
            :error="form.errors.amount"
        >
            <UiInput
                id="cost-amount"
                v-model="form.amount"
                :described-by="describedBy"
                inputmode="decimal"
            />
        </FormField>

        <FormField
            v-slot="{ describedBy }"
            :label="t('item.cost.form_quantity')"
            id="cost-quantity"
            :error="form.errors.quantity"
        >
            <UiInput
                id="cost-quantity"
                v-model="form.quantity"
                :described-by="describedBy"
                inputmode="decimal"
            />
        </FormField>

        <!--
            Valutan är förifylld ur containerns arv
            ([[ADR-0037 Valutans arv]]) och går att ändra: arvet är ett
            förslag, aldrig ett tvång.

            Med ett urval på högst sex valutor är fältet en ENKEL VÄLJARE
            (issue 1254 · [[ADR-0078 Valutor ur ISO 4217]] § 5) med urvalet
            och standardvalutan; annars är det sökrutan över samma mängd.
            Sökrutan är synlig och inte dold — ett värde som ändå står i
            datan ska stå framme för den som skriver raden.
        -->
        <FormField
            v-slot="{ describedBy }"
            :label="t('item.cost.form_currency')"
            id="cost-currency"
            :error="form.errors.currency"
        >
            <select
                v-if="simpleCurrencySelect"
                id="cost-currency"
                v-model="form.currency"
                :aria-describedby="describedBy"
                class="min-h-11 w-full rounded-control border border-border bg-surface px-3 py-2 text-body text-ink outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
            >
                <option v-for="code in currencyChoices" :key="code" :value="code">
                    {{ currencyLabel(code) }}
                </option>
            </select>

            <CurrencyField
                v-else
                id="cost-currency"
                v-model="form.currency"
                :described-by="describedBy"
                :options="allowedCodes.length === 0 ? null : currencyChoicesWithNames"
            />
        </FormField>

        <!--
            Beskrivningen öppnar `[[`-listan (M134 · issue 651 ·
            [[ADR-0120 Länkar mellan items i fler fält]] § 3). Fältet är
            vanlig text; listan, sökordet och infogningen ägs av
            `useItemLinkInput`, som UiInput bär.
        -->
        <FormField
            v-slot="{ describedBy }"
            :label="t('item.cost.form_description')"
            id="cost-description"
            :error="form.errors.description"
        >
            <UiInput
                id="cost-description"
                v-model="form.description"
                :described-by="describedBy"
                item-links
            />
        </FormField>

        <!-- Taggarna (ADR-0124 § 9): itemformulärets väljare, utan att skapa. -->
        <FormField
            v-if="hasTags"
            v-slot="{ describedBy }"
            :label="t('item.form.tags')"
            id="cost-tags"
            :error="tagError"
        >
            <TaxonomyPicker
                id="cost-tags"
                v-model="form.tags"
                :options="transactionTags"
                mode="multiple"
                :described-by="describedBy"
            />
        </FormField>

        <!--
            Leverantören är fritext med autocomplete ur containerns
            egna värden ([[ADR-0016 Kostnadsregistrering]]): en
            datalist och inte en väljare, för en ny leverantör ska gå
            att skriva utan att först finnas.
        -->
        <FormField
            v-slot="{ describedBy }"
            :label="counterpartyLabel"
            id="cost-supplier"
            :error="form.errors.counterparty ?? form.errors.supplier"
        >
            <UiInput
                id="cost-supplier"
                v-model="form.counterparty"
                :described-by="describedBy"
                list="cost-suppliers"
            />
        </FormField>

        <!--
            Dokumenten (issue 572 · ADR-0109 § Riktning 4 och 12). Avsnittet
            finns bara där föräldern skickar itemets bilagor — itemets
            *Finances*-flik — och aldrig på containerns sida.
        -->
        <TransactionDocuments
            v-if="hasDocuments"
            v-model="form.attachment_ids"
            :attachments="attachments"
            :container-ulid="containerUlid"
            :item-ulid="itemUlid"
            :max-upload-bytes="maxUploadBytes"
            :container-account="containerAccount"
            :container-is-inbox="containerIsInbox"
            @uploaded="loadSuppliers"
        />

        <div class="flex flex-wrap items-center gap-3">
            <UiButton type="submit" :pending="form.processing" :disabled="itemUlid === null">
                {{ form.processing ? t('common.pending.default') : t('item.cost.form_submit') }}
            </UiButton>

            <span v-if="itemUlid === null" class="text-meta text-ink-muted">
                {{ t('container.costs.add_choose_item') }}
            </span>
        </div>

        <datalist id="cost-suppliers">
            <option v-for="row in suppliers" :key="row.supplier" :value="row.supplier" />
        </datalist>
    </form>
</template>
