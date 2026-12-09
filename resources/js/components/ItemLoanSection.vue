<script setup>
import { computed, ref } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import FormField from './FormField.vue';
import IncludeChildrenSwitch from './IncludeChildrenSwitch.vue';
import LinkedText from './LinkedText.vue';
import UiButton from './UiButton.vue';
import UiEmptyState from './UiEmptyState.vue';
import UiInput from './UiInput.vue';
import UiTextarea from './UiTextarea.vue';
import { formatDateOnly } from './itemPresentation.js';
import { useFormat } from '../composables/useFormat.js';
import { useIncludeChildren } from '../composables/useIncludeChildren.js';
import { useTranslations } from '../composables/useTranslations.js';
import { useErrorFocus } from '../pages/Auth/useErrorFocus.js';

/*
 * Utlåningssektionen på itemets detaljvy — se issue 67a § Beslut 2–8.
 *
 * **Den öppna utlåningen överst, historiken under** (§ Beslut 2).
 * `returned_at IS NULL` är den öppna, och vilken rad det är kommer
 * färdigräknad från servern: `openLoan` är den, `loanHistory` är resten. Den
 * här filen sorterar ingenting — ordningen är serverns, samma som `/api` ger
 * (App\Http\Controllers\ItemController::show()).
 *
 * **Systemet mejlar aldrig låntagaren** (§ Beslut 4, [[ADR-0017
 * Missbruksvektorer]] § 7). Det är en regel och inte en detalj, och ytan gör
 * den synlig: adressen visas som text med en kopiera-knapp och en förklarande
 * rad — `email_note` — som säger att den aldrig används för utskick och att
 * påminnelsen går till den som lånat ut. Ingen `mailto:`-länk som förifyller
 * ett meddelande från produkten, ingen påminnelseknapp och ingen delning. Ett
 * e-postfält utan förklaring ser ut som ett fält som skickar mejl, och den
 * här sektionen får inte se ut så.
 *
 * **Återlämning är en knapp** (§ Beslut 3). *Tillbaka idag* sätter dagens
 * datum och skickar samma PATCH som formuläret bredvid — den vanligaste
 * handlingen kostar ett klick, och den som vill sätta ett annat datum skriver
 * det i datumfältet. Båda går genom SAMMA formulär, så fältfelet hamnar på
 * samma ställe oavsett vilken väg användaren tog: `after_or_equal:lent_at`
 * gäller, och ett datum före utlåningen blir ett fältfel på `returned_at`.
 *
 * **Dagens datum kommer från servern** (`today`-propen), precis som
 * försenad-flaggan: en telefon med fel klocka ska inte kunna registrera en
 * återlämning före utlåningen och få ett fältfel hon inte förstår.
 *
 * **Försenad är härledd** (§ Beslut 5) och läses ur `openLoanOverdue`. Den
 * här filen jämför aldrig `due_at` mot sin egen klocka — samma regel som
 * `overdue` i issue 63b § Beslut 3, och samma skäl: en klient med fel datum
 * ska inte kunna färga en utlåning röd.
 *
 * **Att ta bort raden är inte att återlämna** (§ Beslut 7). Knapparna står
 * bredvid varandra, och bekräftelsen säger att raden försvinner medan prylen
 * är kvar som utlånad — de två får inte gå att förväxla.
 *
 * **Fyra ytor, fyra pinnar** (§ Beslut 6). `can.create` ritar
 * utlåningsformuläret, `can.update` ritar *Tillbaka idag* och datumfältet,
 * `can.delete` ritar ta bort-knappen på både den öppna raden och
 * historikraderna. Alla är presentation: grinden i
 * App\Http\Controllers\LoanController prövas på nytt i varje skrivning, och
 * en `read`-mottagare ser sektionen men ingen skrivyta och får 403 om hon
 * postar ändå.
 *
 * **Formuläret ritas inte medan itemet är utlånat.** Servern tillåter högst
 * en öppen utlåning per item (issue 76 § Beslut 4) och avvisar en andra med
 * `loan.already_open`; att rita ett formulär som alltid nekas vore en fälla.
 *
 * **Ingen svensk sträng i den här filen** (§ Beslut 8): varje ord kommer ur
 * `lang/{locale}/ui.php` genom `t()`, och datumen formateras av
 * formatDateOnly() i itemPresentation.js — DATE-kolumner byggs i lokal tid och
 * räknas aldrig om till en annan tidszon (issue 57a § Beslut 8).
 *
 * **Färgerna är roller och inte palettfärger** (issue 182 · [[ADR-0042
 * Designsystemet]] § Beslut): `text-ink-muted`, `text-ink`, `text-accent` och
 * `text-danger` ur `@theme` i `resources/css/app.css`. Fälten är `FormField`
 * med `UiInput`, `UiTextarea` och `UiButton` i slotten — samma komponenter som
 * de fem formulären i issue 425 består av. De tre knappar som bär en `@click`
 * står kvar som rå `<button>`: GenomgangTest tillåter bara webbläsarens egna
 * element som klickbar yta, och en `<UiButton>` hade fallit på den regeln.
 * Beteendet är oförändrat.
 *
 * **Ättlingarnas lån ritas med växeln *Include child items* på** (issue 1249 ·
 * [[ADR-0068 Itemets sida och skapandet]] § Uppföljning 2026-11-14 punkt 1–3).
 * Växeln, läget och navigeringen är samma komponent och samma composable som
 * *Tasks*, *Documents* och *Costs* använder, och valet gäller per flik.
 * Itemets EGNA lån, formuläret för att låna ut och återlämningsfälten är
 * oförändrade: det som skapar något nytt hör till platsen. En ättlings rad bär
 * sitt items namn som länk dit, och dess *Return* och *Remove the row* går mot
 * radens eget item — `loanUrl()` bygger adressen ur radens `item` när den
 * finns, och `rowCan()` läser radens `can`. Servern prövar samma grindar på
 * nytt i App\Http\Controllers\LoanController.
 */
const props = defineProps({
    containerUlid: { type: String, required: true },
    itemUlid: { type: String, required: true },
    /*
     * Den öppna utlåningen ur App\Http\Resources\LoanResource, eller `null`
     * när itemet inte är utlånat — servern har delat listan (§ Beslut 2).
     */
    openLoan: { type: Object, default: null },
    /*
     * Är den öppna utlåningen försenad? Räknat på serverns datum (§ Beslut 5).
     * Flaggan kommer ur detaljvyns props och räknas aldrig här.
     */
    openLoanOverdue: { type: Boolean, required: true },
    /* De avslutade utlåningarna, i samma ordning som `/api` ger dem. */
    loanHistory: { type: Array, required: true },
    /*
     * Ättlingarnas öppna lån (issue 1249 · [[ADR-0068 Itemets sida och
     * skapandet]] § Uppföljning 2026-11-14 punkt 2). Finns bara när fliken är
     * aktiv och växeln är på — servern lämnar nyckeln helt annars. Varje rad
     * bär `item: {ulid, name}`, `overdue` och den radens `can` (se
     * ItemController::show()).
     */
    descendantOpenLoans: { type: Array, default: () => [] },
    /*
     * Ättlingarnas stängda lån, i samma sortering som `loanHistory`, med
     * `item: {ulid, name}` och radens `can`.
     */
    descendantLoanHistory: { type: Array, default: () => [] },
    /*
     * Växelns läge, ur `?children`. Förvalet är PÅ, som på *Tasks*,
     * *Documents* och *Costs*.
     */
    includeChildren: { type: Boolean, default: true },
    /* Serverns datum, `Y-m-d` — *Tillbaka idag* sätter det här värdet. */
    today: { type: String, required: true },
    can: { type: Object, required: true },
});

const { t } = useTranslations();

/*
 * Tomt lägets åtgärd ([[ADR-0068 Itemets sida och skapandet]] § 7): flikens
 * formulär står redan på sidan, så åtgärden flyttar fokus till dess första
 * fält. Inget formulär, ingen rättighet och ingen ändpunkt ändras.
 */
function focusForm() {
    document.getElementById('borrower_name')?.focus();
}
const { focusFirstError } = useErrorFocus();
const page = usePage();

const { formatLocale } = useFormat();

/*
 * Växeln *Include child items* (issue 1249 · [[ADR-0068 Itemets sida och
 * skapandet]] § Uppföljning 2026-11-14 punkt 1). Samma komponent och samma
 * composable som *Tasks*, *Documents* och *Costs* använder — valet gäller per
 * flik, och flikradens länkar bär aldrig `children`, så att stänga av på
 * *Documents* inte påverkar *Loans*.
 *
 * `switchPending` och inte `pending`: det senare är radens vänteläge längre
 * ned, och två flaggor med samma namn hade stängt listans rader när växeln
 * väntade.
 */
const { onlyChildren, pending: switchPending, toggle: toggleChildren } = useIncludeChildren(
    () => props.includeChildren,
    () => `/containers/${props.containerUlid}/items/${props.itemUlid}?tab=loans`,
);

/*
 * Itemets namn till växelns hjälptext. Det läses ur `page.props.item`, samma
 * väg som i ItemAttachmentSection och ItemCostSection: sektionen får sitt item
 * som ULID, och namnet är sidans — den som ritar fliken har det redan.
 */
const itemName = computed(() => page.props.item?.name ?? '');

const childrenHelp = computed(() => t('item.loan.children_help', { item: itemName.value }));

/*
 * Radens `can`: en ättlings rad bär sitt eget svar ur servern, itemets egna
 * bär sidans. Servern prövar samma grindar på nytt i varje skrivning — de här
 * flaggorna ritar bara ytan.
 */
function rowCan(loan) {
    return loan.can ?? props.can;
}

/* ULID:n för den adress som just kopierades, eller `null` — knappens ord. */
const copied = ref(null);

/*
 * Kopieringen. Adressen ligger redan som text i sektionen; knappen sparar ett
 * markeringsvarv, och `copied` säger att den gjorde det. Ingen `mailto:` —
 * kopian går till urklipp, och vad användaren gör med den är hennes beslut.
 */
function copy(loan) {
    if (! navigator.clipboard) {
        return;
    }

    navigator.clipboard.writeText(loan.borrower_email).then(() => {
        copied.value = loan.ulid;
    });
}

/*
 * Utlåningsformuläret. `lent_at` är förvalt till dagens datum (§ Beslut 3) —
 * serverns, ur `today`-propen — och datumen är `<input type="date">`, som
 * skickar `Y-m-d`, exakt vad `date`-regeln i den delade StoreLoanRequest tar
 * emot.
 */
const loanForm = useForm({
    borrower_name: '',
    borrower_email: '',
    lent_at: props.today,
    due_at: '',
    returned_at: '',
    note: '',
});

/*
 * Återlämningen. ETT formulär för båda vägarna: knappen sätter dagens datum i
 * fältet och skickar, datumfältet skickar sitt eget. Felet hamnar därför på
 * samma ställe hur användaren än gjorde det.
 */
const returnForm = useForm({
    returned_at: '',
});

function loanUrl(loan) {
    /*
     * Radens adress går mot RADENS item (issue 1249 · ADR-0068 § Uppföljning
     * punkt 3). En ättlings rad bär `item` ur servern, och PATCH/DELETE mot
     * sidans item hade 404:at — routen binder `{loan}` genom itemets
     * `loans()`-relation. Itemets egna rader bär inget `item` och går mot
     * sidan man står på.
     */
    const item = loan?.item?.ulid ?? props.itemUlid;

    return `/containers/${props.containerUlid}/items/${item}/loans/${loan.ulid}`;
}

function submit() {
    loanForm.post(`/containers/${props.containerUlid}/items/${props.itemUlid}/loans`, {
        // Sidan är lång, och ett hopp till toppen efter en skriven rad tappar
        // läsarens plats.
        preserveScroll: true,
        onSuccess: () => loanForm.reset(),
        onError: focusFirstError,
    });
}

function submitReturn(loan) {
    returnForm.patch(loanUrl(loan), {
        preserveScroll: true,
        onError: focusFirstError,
    });
}

function returnToday(loan) {
    returnForm.returned_at = props.today;
    submitReturn(loan);
}

/*
 * *Return* på en ättlings rad (issue 1249 · ADR-0068 § Uppföljning punkt 3).
 * Knappen registrerar dagens datum — serverns, ur `today`-proppen — precis som
 * *Back today* på itemets eget lån, men går mot radens item. Ett eget anrop
 * och ett eget vänteläge: det delade `returnForm` ägs av itemets formulär, och
 * en rad som trycktes på ska inte låsa det fältet.
 */
const returning = ref(null);

function returnDescendant(loan) {
    router.patch(loanUrl(loan), { returned_at: props.today }, {
        preserveScroll: true,
        onStart: () => { returning.value = loan.ulid; },
        onFinish: () => { returning.value = null; },
        onError: focusFirstError,
    });
}

/*
 * Historiken som ritas: itemets egna stängda lån och — med växeln på —
 * ättlingarnas, i SAMMA lista (issue 1249 · ADR-0068 § Uppföljning punkt 2
 * och 3). Servern sorterar var grupp för sig (`lent_at` fallande med `id`
 * fallande), och vyn lägger dem i samma ordning över BÅDA: sorteringen jämför
 * bara `lent_at`, och eftersom den är stabil står varje grupps egen ordning
 * kvar vid samma datum (itemets rader först).
 */
const visibleHistory = computed(() => {
    const rader = [...props.loanHistory, ...props.descendantLoanHistory];

    return rader.sort((a, b) => {
        if (a.lent_at === b.lent_at) {
            return 0;
        }

        return a.lent_at < b.lent_at ? 1 : -1;
    });
});

/*
 * Raderingen. Bekräftelsen är webbläsarens egen dialog med serverns mening ur
 * `lang/` — ingen modal komponent och ingen sträng i JavaScript, samma mönster
 * som detaljvyns radering och upp-knytningen i ItemLinkSection.
 *
 * `router.delete` och inte en <Link method="delete">: bekräftelsen måste kunna
 * AVBRYTA navigeringen.
 *
 * `pending` är radens vänteläge (issue 68a § Beslut 4 och 5): knappen är
 * stängd och byter ord medan servern svarar. Flaggan bär den anropade radens
 * ULID och inte en boolean — den öppna raden och historikraderna ritas ur
 * samma komponent, och bara knappen man tryckte på ska gå i vänteläge (Beslut
 * 4).
 */
const pending = ref(null);

function destroy(loan) {
    if (! window.confirm(t('item.loan.destroy_confirm'))) {
        return;
    }

    router.delete(loanUrl(loan), {
        preserveScroll: true,
        onStart: () => { pending.value = loan.ulid; },
        onFinish: () => { pending.value = null; },
    });
}
</script>

<template>
    <section class="mt-10">
        <h2 class="text-lg font-semibold">{{ t('item.loan.heading') }}</h2>
        <p class="mt-1 text-sm text-ink-muted">{{ t('item.loan.description') }}</p>

        <!--
            Växeln *Include child items* (issue 1249): överst under rubriken,
            med flikens egen hjälptext. Samma komponent och samma composable
            som *Tasks*, *Documents* och *Costs* — valet gäller per flik, och
            flikradens länkar bär aldrig `children`.
        -->
        <IncludeChildrenSwitch
            :model-value="onlyChildren"
            :pending="switchPending"
            :help="childrenHelp"
            @update:model-value="toggleChildren"
        />

        <!-- Den öppna utlåningen överst (§ Beslut 2). -->
        <div v-if="openLoan" class="mt-4 flex flex-col gap-2 rounded border border-border bg-surface px-4 py-3">
            <p class="font-medium text-ink">
                {{ t('item.loan.borrowed_by', { name: openLoan.borrower_name }) }}
            </p>

            <p class="text-sm text-ink-muted">
                {{ t('item.loan.lent_at', { date: formatDateOnly(openLoan.lent_at, formatLocale) }) }}
            </p>

            <p v-if="openLoan.due_at" class="text-sm text-ink-muted">
                {{ t('item.loan.due_at', { date: formatDateOnly(openLoan.due_at, formatLocale) }) }}
            </p>
            <p v-else class="text-sm text-ink-muted">{{ t('item.loan.no_due_at') }}</p>

            <!-- Försenad (§ Beslut 5): flaggan är serverns, aldrig klientens
                 jämförelse. -->
            <p v-if="openLoanOverdue" class="text-sm font-medium text-danger">
                {{ t('item.loan.overdue') }}
            </p>

            <!--
                Anteckningen ritas i sin helhet med länkarna (M134 · issue 651
                · [[ADR-0120 Länkar mellan items i fler fält]] § 4):
                `item_links` kommer med LoanResource, och `LinkedText.vue`
                delar texten i segment utan `v-html`. Radbrytningarna står
                kvar på stycket, som förut.
            -->
            <p v-if="openLoan.note" class="whitespace-pre-line text-sm text-ink-muted"><LinkedText
                :text="openLoan.note"
                :links="openLoan.item_links ?? {}"
                class="[&_a]:text-accent [&_a]:underline"
            /></p>

            <!--
                Kontaktuppgiften (§ Beslut 4): text, ett sätt att kopiera, och
                meningen som säger varför adressen finns. Ingen `mailto:`, ingen
                påminnelseknapp, ingen delning — systemet mejlar aldrig
                låntagaren.
            -->
            <template v-if="openLoan.borrower_email">
                <p class="text-sm font-medium text-ink">{{ t('item.loan.contact') }}</p>

                <p class="flex flex-wrap items-center gap-3 text-ink">
                    <span>{{ openLoan.borrower_email }}</span>

                    <!--
                        Rå `<button>` och inte en UiButton, som i ItemCostSection:
                        knappen bär en `@click`, och GenomgangTest tillåter bara
                        webbläsarens egna element som klickbar yta.
                    -->
                    <button
                        type="button"
                        class="inline-flex min-h-11 items-center text-sm font-medium text-accent hover:underline"
                        @click="copy(openLoan)"
                    >
                        {{ copied === openLoan.ulid ? t('item.loan.copied') : t('item.loan.copy') }}
                    </button>
                </p>

                <p class="text-sm text-ink-muted">{{ t('item.loan.email_note') }}</p>
            </template>

            <div v-if="can.update || can.delete" class="mt-2 flex flex-wrap items-center gap-3">
                <!-- Samma skäl som kopiera-knappen: `@click` kräver ett eget element. -->
                <button
                    v-if="can.update"
                    type="button"
                    :disabled="returnForm.processing"
                    class="inline-flex min-h-11 items-center rounded-control bg-accent px-4 font-medium text-ink-on-accent hover:bg-accent/90 disabled:opacity-50"
                    @click="returnToday(openLoan)"
                >
                    {{ t('item.loan.return_today') }}
                </button>

                <button
                    v-if="can.delete"
                    type="button"
                    :disabled="pending === openLoan.ulid"
                    class="inline-flex min-h-11 items-center text-sm text-danger hover:underline"
                    @click="destroy(openLoan)"
                >
                    {{ pending === openLoan.ulid ? t('common.pending.default') : t('item.loan.destroy') }}
                </button>
            </div>

            <!-- Det egna återlämningsdatumet (§ Beslut 3). -->
            <form v-if="can.update" class="mt-2 flex max-w-lg flex-col gap-3" @submit.prevent="submitReturn(openLoan)">
                <FormField
                    v-slot="{ describedBy }"
                    :label="t('item.loan.return_date')"
                    id="returned_at"
                    :error="returnForm.errors.returned_at"
                >
                    <UiInput
                        id="returned_at"
                        v-model="returnForm.returned_at"
                        :described-by="describedBy"
                        type="date"
                        name="returned_at"
                        :min="openLoan.lent_at"
                        required
                        class="self-start"
                    />
                </FormField>

                <UiButton type="submit" :pending="returnForm.processing" class="self-start">
                    {{ returnForm.processing ? t('common.pending.default') : t('item.loan.return_submit') }}
                </UiButton>
            </form>
        </div>

        <UiEmptyState v-else class="mt-4">
            {{ t('item.loan.not_lent') }}

            <template v-if="can.create" #action>
                <UiButton type="button" @click="focusForm">{{ t('item.loan.form_heading') }}</UiButton>
            </template>
        </UiEmptyState>

        <!--
            Utlåningsformuläret (§ Beslut 3 och 6). Det ritas bara när itemet
            inte redan är utlånat: servern tillåter högst en öppen utlåning per
            item, och ett formulär som alltid nekas är en fälla.
        -->
        <template v-if="can.create && !openLoan">
            <h3 class="mt-8 text-base font-semibold">{{ t('item.loan.form_heading') }}</h3>

            <form class="mt-4 flex max-w-lg flex-col gap-4" @submit.prevent="submit">
                <FormField
                    v-slot="{ describedBy }"
                    :label="t('item.loan.form_name')"
                    id="borrower_name"
                    :error="loanForm.errors.borrower_name"
                >
                    <UiInput
                        id="borrower_name"
                        v-model="loanForm.borrower_name"
                        :described-by="describedBy"
                        type="text"
                        name="borrower_name"
                        required
                    />
                </FormField>

                <FormField
                    v-slot="{ describedBy }"
                    :label="t('item.loan.form_email')"
                    id="borrower_email"
                    :error="loanForm.errors.borrower_email"
                >
                    <UiInput
                        id="borrower_email"
                        v-model="loanForm.borrower_email"
                        :described-by="describedBy"
                        type="email"
                        name="borrower_email"
                    />

                    <!-- Fältet ser annars ut som ett fält som skickar mejl
                         (§ Beslut 4). -->
                    <p class="text-sm text-ink-muted">{{ t('item.loan.email_note') }}</p>
                </FormField>

                <FormField
                    v-slot="{ describedBy }"
                    :label="t('item.loan.form_lent_at')"
                    id="lent_at"
                    :error="loanForm.errors.lent_at"
                >
                    <UiInput
                        id="lent_at"
                        v-model="loanForm.lent_at"
                        :described-by="describedBy"
                        type="date"
                        name="lent_at"
                        required
                    />
                </FormField>

                <FormField
                    v-slot="{ describedBy }"
                    :label="t('item.loan.form_due_at')"
                    id="due_at"
                    :error="loanForm.errors.due_at"
                >
                    <UiInput
                        id="due_at"
                        v-model="loanForm.due_at"
                        :described-by="describedBy"
                        type="date"
                        name="due_at"
                        :min="loanForm.lent_at"
                    />
                </FormField>

                <FormField
                    v-slot="{ describedBy }"
                    :label="t('item.loan.form_returned_at')"
                    id="returned_at_new"
                    :error="loanForm.errors.returned_at"
                >
                    <UiInput
                        id="returned_at_new"
                        v-model="loanForm.returned_at"
                        :described-by="describedBy"
                        type="date"
                        name="returned_at"
                        :min="loanForm.lent_at"
                    />
                </FormField>

                <!--
                    Anteckningen öppnar `[[`-listan (M134 · issue 651 ·
                    [[ADR-0120 Länkar mellan items i fler fält]] § 3). Fältet
                    är vanlig text; listan ägs av `useItemLinkInput`, som
                    UiTextarea bär.
                -->
                <FormField
                    v-slot="{ describedBy }"
                    :label="t('item.loan.form_note')"
                    id="note"
                    :error="loanForm.errors.note"
                >
                    <UiTextarea
                        id="note"
                        v-model="loanForm.note"
                        :described-by="describedBy"
                        name="note"
                        :rows="3"
                        item-links
                    />
                </FormField>

                <UiButton type="submit" :pending="loanForm.processing" class="self-start">
                    {{ loanForm.processing ? t('common.pending.default') : t('item.loan.form_submit') }}
                </UiButton>
            </form>
        </template>

        <!--
            Ättlingarnas öppna lån (issue 1249 · ADR-0068 § Uppföljning
            punkt 1–3): ett eget avsnitt med växeln på, under itemets eget lån
            och formuläret. Rubriken säger var lånet ligger — i strukturen —
            och varje rad bär sitt items namn som länk dit. *Return* går mot
            radens item och ritas efter radens `can`; servern prövar samma
            grind på nytt.
        -->
        <template v-if="onlyChildren && descendantOpenLoans.length > 0">
            <h3 class="mt-8 text-base font-semibold">{{ t('item.loan.children_heading') }}</h3>

            <ul class="mt-2 flex flex-col gap-2">
                <li
                    v-for="loan in descendantOpenLoans"
                    :key="loan.ulid"
                    class="flex flex-col gap-2 rounded border border-border bg-surface px-4 py-2"
                >
                    <div class="flex flex-wrap items-center gap-3">
                        <!-- Platsen: itemets namn som länk till dess lånflik. -->
                        <Link
                            :href="`/containers/${containerUlid}/items/${loan.item.ulid}?tab=loans`"
                            class="inline-flex min-h-11 items-center font-medium text-ink hover:underline"
                        >
                            {{ loan.item.name }}
                        </Link>

                        <span class="text-sm text-ink-muted">
                            {{ t('item.loan.borrowed_by', { name: loan.borrower_name }) }}
                        </span>

                        <span class="text-sm text-ink-muted">
                            {{ t('item.loan.lent_at', { date: formatDateOnly(loan.lent_at, formatLocale) }) }}
                        </span>

                        <span v-if="loan.due_at" class="text-sm text-ink-muted">
                            {{ t('item.loan.due_at', { date: formatDateOnly(loan.due_at, formatLocale) }) }}
                        </span>
                        <span v-else class="text-sm text-ink-muted">{{ t('item.loan.no_due_at') }}</span>

                        <!-- Försenad är serverns flagga, aldrig klientens
                             jämförelse — samma regel som itemets eget lån. -->
                        <span v-if="loan.overdue" class="text-sm font-medium text-danger">
                            {{ t('item.loan.overdue') }}
                        </span>

                        <button
                            v-if="rowCan(loan).update"
                            type="button"
                            :disabled="returning === loan.ulid"
                            class="inline-flex min-h-11 items-center rounded-control bg-accent px-4 font-medium text-ink-on-accent hover:bg-accent/90 disabled:opacity-50"
                            @click="returnDescendant(loan)"
                        >
                            {{ returning === loan.ulid ? t('common.pending.default') : t('item.loan.return_today') }}
                        </button>
                    </div>
                </li>
            </ul>
        </template>

        <!--
            Historiken (§ Beslut 2). Rubriken och listan ritas bara när det
            finns en rad: är itemet aldrig utlånat räcker `not_lent` ovan, och
            en andra mening om att historiken är tom säger samma sak en gång
            till.

            Sedan issue 1249 ritar samma lista också ättlingarnas stängda lån
            när växeln är på — se `visibleHistory` — och en sådan rad bär sitt
            items namn som länk dit. *Remove the row* går mot radens item och
            ritas efter radens `can`.
        -->
        <template v-if="visibleHistory.length > 0">
            <h3 class="mt-8 text-base font-semibold">{{ t('item.loan.history_heading') }}</h3>

            <ul class="mt-2 flex flex-col gap-2">
                <li
                    v-for="loan in visibleHistory"
                    :key="loan.ulid"
                    class="flex flex-col gap-1 rounded border border-border bg-surface px-4 py-2"
                >
                    <div class="flex flex-wrap items-center gap-3">
                        <Link
                            v-if="loan.item"
                            :href="`/containers/${containerUlid}/items/${loan.item.ulid}?tab=loans`"
                            class="inline-flex min-h-11 items-center font-medium text-ink hover:underline"
                        >
                            {{ loan.item.name }}
                        </Link>

                        <span class="font-medium text-ink">{{ loan.borrower_name }}</span>

                        <span class="text-sm text-ink-muted">
                            {{ t('item.loan.lent_at', { date: formatDateOnly(loan.lent_at, formatLocale) }) }}
                        </span>

                        <span class="text-sm text-ink-muted">
                            {{ t('item.loan.returned_at', { date: formatDateOnly(loan.returned_at, formatLocale) }) }}
                        </span>

                        <span v-if="loan.borrower_email" class="text-sm text-ink-muted">{{ loan.borrower_email }}</span>

                        <button
                            v-if="rowCan(loan).delete"
                            type="button"
                            :disabled="pending === loan.ulid"
                            class="inline-flex min-h-11 items-center text-sm text-danger hover:underline"
                            @click="destroy(loan)"
                        >
                            {{ pending === loan.ulid ? t('common.pending.default') : t('item.loan.destroy') }}
                        </button>
                    </div>

                    <!-- Samma ritning som den öppna radens anteckning
                         (M134 · issue 651 · ADR-0120 § 4). -->
                    <p v-if="loan.note" class="whitespace-pre-line text-sm text-ink-muted"><LinkedText
                        :text="loan.note"
                        :links="loan.item_links ?? {}"
                        class="[&_a]:text-accent [&_a]:underline"
                    /></p>
                </li>
            </ul>
        </template>
    </section>
</template>
