<script setup>
import { computed, watch } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import FormField from './FormField.vue';
import UiButton from './UiButton.vue';
import UiIcon from './UiIcon.vue';
import UiInput from './UiInput.vue';
import UiSelect from './UiSelect.vue';
import UiTextarea from './UiTextarea.vue';
import { formatDateOnly } from './itemPresentation.js';
import { recurrenceFieldsChanged, dueDateLabelKey, recurrenceLabel } from './schedulePresentation.js';
import { useFormat } from '../composables/useFormat.js';
import { useTranslations } from '../composables/useTranslations.js';
import { useErrorFocus } from '../pages/Auth/useErrorFocus.js';

/*
 * Formuläret för ett schema — se issue 63a § Beslut 1, 3, 4 och 5.
 *
 * Egen komponent och inte ett formulär i var sin sida, av samma skäl som
 * ItemForm ligger i components/: skapandet och redigeringen bär samma sju
 * fält, och den enda skillnaden är startvärdena, metoden och knappens ord.
 * Två avskrifter hade glidit isär vid första ändringen.
 *
 * **Tre lägen sedan M128 · issue 2117**: skapande (ingen `schedule`),
 * redigering (`schedule` satt) och *process* (`processUrl` satt), där
 * inboxens bearbetning postar till sin egen rutt med `target`. Processläget
 * förifylls som redigeringen och visar *List* som skapandet, så att de tre
 * ytorna inte kan glida isär ([[ADR-0054 Inboxen]] tillägget 2026-12-06).
 *
 * Komponenten ligger i components/ och inte i pages/: Inertia löser upp
 * sidnamn mot `./pages/**\/*.vue` (resources/js/app.js), så en .vue-fil bland
 * vyerna blir en sida som går att rendera utan att någon rutt pekar på den.
 * Den här är ingen sida — den är en del av Create och Edit.
 *
 * **`is_active` finns inte här.** Pausen är en knapp i listan och inte ett
 * kryss i formuläret (Beslut 6), så `UpdateScheduleRequest`s `sometimes` på
 * fältet är hela mekanismen: formuläret ritar det aldrig och PATCH:en från
 * listan bär bara det.
 *
 * **Skillnaden mellan de tre typerna förklaras med exempel** (M123 · issue
 * 2044 § 1). Meningen under väljaren är [[ADR-0005 Schema och förekomst]]:s
 * egna exempel — försäkringen som förnyas 1 januari och oljebytet tolv månader
 * efter förra bytet — och den byter med valet. Ett val mellan tre ord utan
 * förklaring blir ett val någon gör fel en gång och sedan aldrig ändrar.
 *
 * **`anchor_date` frågas för alla tre typerna, och etiketten följer typen och
 * ytan** (§ 3). `none` frågar efter ett frivilligt datum; `fixed` frågar efter
 * seriens start först vid REDIGERING, eftersom seriens start och första förfall
 * är samma dag när schemat skapas. Vid redigering av ett icke-`fixed` schema
 * (issue 702 § Beslut 3) är fältet förifyllt med den öppna förekomstens förfall
 * och rubriken är *Next due date*. Ett obligatoriskt fält som ser valfritt ut
 * är ett 422 användaren inte förstår.
 *
 * **Ett nytt formulär förifyller dagens datum först när typen blir
 * återkommande** (M123 · issue 2082 § Beslut 1–3). `none` börjar med ett tomt
 * fält, och `fixed`/`interval` fyller i webbläsarens lokala dag om fältet är
 * tomt. Ett automatiskt ifyllt datum som står orört töms när användaren byter
 * tillbaka till `none`; ett datum användaren själv valt står kvar. Redigeringen
 * fyller varken i eller tömmer — där är fältet redan förifyllt med schemats
 * eller förekomstens datum (Beslut 3).
 *
 * **Datumet är frivilligt för en engångsuppgift** (M26 · issue 236 § Beslut 1,
 * [[ADR-0052 Uppgifternas listor och uppgifter utan datum]] § 3).
 * `StoreScheduleRequest`/`UpdateScheduleRequest` kräver det bara för `fixed`
 * och `interval`, och för `none` saknar fältet `required` och bär en knapp
 * som tömmer det. Samma regler delas med `/api`. Masken säger samma sak som
 * servern: ett tomt datum på en engångsuppgift är ett svar och inte ett fel.
 *
 * **Listan väljs i samma formulär och står sist** (§ 2 och § 6; M26 · issue
 * 236 § Beslut 2). När ett schema SKAPAS frågar *List* efter listan den första
 * förekomsten hamnar i och skickar `gtd_list` — för alla tre typerna när
 * `showList` är sann. Vid REDIGERING visas *List when it repeats* bara för
 * `fixed` och `interval` utanför inboxen och skickar schemats
 * `default_gtd_list`. Är fältet dolt tar `transform` bort nyckeln ur PATCH:en:
 * ett dolt fält ska inte skickas, och `UpdateScheduleRequest` har det som
 * `sometimes`. Bara det ena fältet finns i `fields`, så en skapande POST bär
 * aldrig `default_gtd_list` och en PATCH aldrig `gtd_list`. På `/tasks/create`
 * med platsen *Inbox* döljs fältet helt (`showList`, issue 246): uppgiften har
 * ingen lista (ADR-0054 § 5).
 *
 * **`inbox` är inget val** ([[ADR-0054 Inboxen]] § 5): inboxen är en plats och
 * inte en lista, och en uppgift som skapas på ett inbox-item är obearbetad —
 * den får sin lista först när den bearbetas. Förvalet är därför *Next*, och
 * *Not set* är borta ur förvalsfältet: ett schema utanför inboxen har alltid
 * ett förval, och `waiting` blir aldrig ett (ADR-0052 § 2).
 *
 * **Intervallfälten döljs OCH nollställs när `none` väljs** (Beslut 4).
 * `prohibited_if:recurrence_type,none` i den delade FormRequesten avvisar dem
 * annars — och det är `/api`:s egen regel, inte en vyn hittat på. Därför
 * `watch` och inte bara `v-if`.
 *
 * **`lead_days` är påminnelsen och förklaras med vad den gör** (§ 4). Sedan
 * M24 (issue 698) styr den bara notisen — uppgiften syns i listorna ändå —
 * och sedan issue 2044 säger etiketten *Remind me* med efterledet *days
 * before due date*. Standardvärdet är serverns — modellens `lead_days` är 0 i
 * `$attributes` och i migrationen — och vyn hittar inget eget.
 *
 * **Sammanfattningen** (§ 5) upprepar regeln som uppgiftens sida visar, säger
 * vad typen gör med missade datum och namnger datumet — eller säger att
 * servern räknar om det vid sparning. Den ritas bara när typen är återkommande
 * och både antal och enhet är valda, och den gissar aldrig ett datum:
 * `formatDateOnly()` med användarens `formatLocale` skriver den öppna
 * förekomstens förfall precis som raden *Next due* på schemats sida.
 *
 * Ingen egen validering: reglerna bor i StoreScheduleRequest/
 * UpdateScheduleRequest, som delas rakt av med `/api`, och felen renderas av
 * FormField vid sitt fält ([[ADR-0021 Frontendteknik]]).
 */
const props = defineProps({
    containerUlid: { type: String, required: true },
    itemUlid: { type: String, required: true },
    /* Schemat som redigeras, eller null när ett nytt schema skapas. */
    schedule: { type: Object, default: null },
    /*
     * Den öppna förekomstens förfallodag, ur ScheduleController::edit() (issue
     * 702 § Beslut 3). Redigeringsformuläret förifyller `anchor_date` med den
     * — det är nästa gång uppgiften förfaller, inte seriens start — och en
     * orörd sparning skriver samma datum som förekomsten redan har. Undantaget
     * är `fixed`, där fältet är seriens startpunkt och behåller schemats eget
     * datum.
     */
    openDueAt: { type: String, default: null },
    /*
     * Adressen en SKAPANDE POST går till. `null` — förvalet — är itemets egen
     * väg, `/containers/{container}/items/{item}/schedules`, som är den enda
     * som funnits. Sidan `/tasks/create` (M27 · issue 246) skickar
     * `/inbox/tasks` när platsen är *Inbox*: uppgiften har då ingen plats i
     * adressen, och den befintliga fångstrutten är den som skriver den
     * (ADR-0054 § 8). Formuläret självt vet ingenting om varför.
     */
    createUrl: { type: String, default: null },
    /*
     * Den relativa adressen användaren kom från, skickad som `return` i en
     * SKAPANDE POST (issue 246 § Beslut 3). Servern validerar den — en extern
     * värd blir `/tasks` — och svaret går tillbaka dit användaren stod. Vid
     * REDIGERING skickas den aldrig: en PATCH går till schemats sida.
     */
    returnUrl: { type: String, default: null },
    /*
     * Returadressen vid REDIGERING (issue 1158): skickas som `return` i PATCH:en
     * så att svaret landar på uppgiftens sida med adressen kvar.
     */
    returnTo: { type: String, default: null },
    /*
     * Om *List*-fältet ritas i ett SKAPANDE formulär. `true` — förvalet — är
     * exakt dagens beteende: itemets egen sida (issue 63a) och redigeringen
     * rörs inte. Sidan `/tasks/create` (M27 · issue 246) sätter den till
     * `false` när platsen är *Inbox*: en uppgift i inboxen är obearbetad och
     * har ingen lista ([[ADR-0054 Inboxen]] § 5), och ett fält som inte får
     * någon verkan ska varken ritas eller skickas. Servern nollar ändå
     * (CreateSchedule), så regeln hänger inte på klienten.
     */
    showList: { type: Boolean, default: true },
    /*
     * Om itemet ligger i inboxen (M123 · issue 2044 § 6). Bara redigerings-
     * formuläret använder den: en uppgift i inboxen har ingen lista, så
     * *List when it repeats* ritas inte. Förvalet `false` lämnar skapande-
     * formuläret och alla andra anropare orörda.
     */
    containerIsInbox: { type: Boolean, default: false },
    /*
     * Det TREDJE läget, *process* (M128 · issue 2117, [[ADR-0054 Inboxen]]
     * tillägget 2026-12-06): adressen bearbetningen postas till, eller `null`
     * — förvalet — för skapande och redigering. Läget förifylls som en
     * redigering, visar *List* som ett skapande och skickar `target` bredvid
     * schemats fält. Formuläret vet inte vad som händer på servern; det vet
     * bara vart det postar.
     */
    processUrl: { type: String, default: null },
    /*
     * Målitemets ULID i läget *process* — postas som `target`, samma fält som
     * målväljaren fyllde i förut. `null` utanför processläget.
     */
    processTarget: { type: String, default: null },
    /*
     * De möjliga ansvariga för uppgiftens item, ur
     * App\Actions\Schedule\ListAssignableUsers ([[ADR-0123 Ansvarig för en
     * uppgift]] § 4): `[{ulid, name}]` i serverns ordning. Tom när platsen är
     * inboxen (§ 12). En anropare som inte har något att välja skickar inget,
     * och fältet ritas då inte heller.
     */
    assignableUsers: { type: Array, default: () => [] },
});

const emit = defineEmits(['dirty', 'processed', 'failed']);

/*
 * Läget *process*: ett formulär som postar till `processUrl` i stället för
 * att skapa eller redigera. Det avgörs av adressen och inte av `schedule`,
 * som i processläget är satt (med uppgiftens nuvarande värden) just för att
 * fälten ska förifyllas som vid redigering.
 */
const isProcess = props.processUrl !== null;

const { t } = useTranslations();
const { formatLocale } = useFormat();
const { focusFirstError } = useErrorFocus();

/*
 * De tre typerna i väljarens ordning. `none` är förvalt: ett schema som
 * läggs till utan att någon tänker på återkommandet ska bli en engångsuppgift
 * och inte en serie som öppnar förekomster i evighet. Den som vill ha ett
 * intervall väljer det aktivt — och får då förklaringen (Beslut 3).
 */
const fields = {
    title: props.schedule?.title ?? '',
    notes: props.schedule?.notes ?? '',
    recurrence_type: props.schedule?.recurrence_type ?? 'none',
    interval_unit: props.schedule?.interval_unit ?? null,
    interval_count: props.schedule?.interval_count ?? null,
    /*
     * `fixed` är seriens startpunkt i kalendern och behåller schemats eget
     * datum; för de andra är fältet nästa förfallodatum och förifylls med den
     * öppna förekomstens förfall (issue 702 § Beslut 3).
     */
    anchor_date: props.schedule?.recurrence_type === 'fixed'
        ? (props.schedule.anchor_date ?? '')
        : (props.openDueAt ?? props.schedule?.anchor_date ?? ''),
    // Etiketten är *Remind me* och `lead_days` är kolumnen (§ 4): nyckeln
    // `item.schedule.form.reminder` är etiketten. Utan ett datum ritas fältet
    // inte — men värdet står kvar.
    lead_days: props.schedule?.lead_days ?? 0,
    /*
     * Den ansvarige ([[ADR-0123 Ansvarig för en uppgift]] § 5): en persons
     * ULID, eller `null` för ingen. Förvalet är schemats egen ansvarige, så
     * en orörd sparning behåller henne. Fältet skickas i både POST och PATCH;
     * `transform` tar bort nyckeln när fältet inte ritas.
     */
    assignee: props.schedule?.assignee?.ulid ?? null,
    /*
     * Listan (§ 6). Bara det ena fältet finns i formuläret: skapande skickar
     * `gtd_list` och redigering `default_gtd_list`, så POST:en och PATCH:en
     * bär varsitt fält och aldrig båda. Förvalet är `next`: en uppgift som
     * skapas på ett riktigt item börjar där (ADR-0054 § 5), och ett schema
     * utan förval visar `next` — alternativet *Not set* finns inte längre.
     *
     * Är `showList` false (bara `/tasks/create` med platsen *Inbox*) finns
     * `gtd_list` inte med alls. Vid REDIGERING tar `transform` bort
     * `default_gtd_list` när fältet är dolt: ett dolt fält ska inte skickas,
     * och servern behåller radens värde.
     */
    ...(props.schedule === null || isProcess
        ? (props.showList ? { gtd_list: 'next' } : {})
        : { default_gtd_list: props.schedule.default_gtd_list ?? 'next' }),
    /*
     * Målet för bearbetningen (M128 · issue 2117). Bara läget *process* bär
     * det: serverns rutt kräver `target`, och målväljarens val är det enda
     * som vet vilket item uppgiften ska till. Skapande och redigering tar
     * aldrig emot nyckeln.
     */
    ...(isProcess && props.processTarget !== null ? { target: props.processTarget } : {}),
    /*
     * Vägen tillbaka (issue 246 § Beslut 3). Nyckeln finns bara i ett
     * SKAPANDE formulär som fått en adress: en PATCH bär den aldrig, och det
     * gamla skapandeformuläret på itemet (issue 63a) skickar ingen `return`
     * och får därför itemets detaljvy som förut. Processläget är ingen
     * redigering och bär ingen returadress.
     */
    ...(props.schedule === null && props.returnUrl !== null ? { return: props.returnUrl } : {}),
    ...(props.schedule !== null && props.returnTo !== null ? { return: props.returnTo } : {}),
};

const form = useForm(fields);

// Enheten böjs efter antalet: 1 eller tomt ger ental, annars flertal.
function unitLabel(unit) {
    const group = Number(form.interval_count) > 1 ? 'units_many' : 'units';

    return t(`item.schedule.form.${group}.${unit}`);
}

/*
 * Utgångsläget för upprepningen, sparat innan användaren rör något (M123 ·
 * issue 2044 § 5). Sammanfattningen jämför mot det för att avgöra om servern
 * räknar om nästa förfall vid sparning — den öppna förekomsten flyttar när
 * fälten ändras (UpdateSchedule, issue 699 § Beslut 5).
 */
const initialRecurrence = {
    recurrence_type: fields.recurrence_type,
    interval_count: fields.interval_count,
    interval_unit: fields.interval_unit,
    anchor_date: fields.anchor_date,
};

/*
 * Ett dolt listfält ska inte skickas (§ 6). `default_gtd_list` är `sometimes`
 * i UpdateScheduleRequest, och servern behåller radens värde när nyckeln
 * saknas. Skapandeformuläret rörs inte: där finns `gtd_list` bara när
 * `showList` är sann.
 */
const showEditList = computed(() => props.schedule !== null
    && !isProcess
    && !props.containerIsInbox
    && form.recurrence_type !== 'none');

/*
 * *List* i läget *process* (M128 · issue 2117): samma fält som vid skapandet
 * — `gtd_list`, förvalt *Next* — eftersom bearbetningen ger uppgiften dess
 * lista. `showList` är sann om inget annat sägs, och processläget ritar
 * fältet bara när sidan vill det.
 */
const showProcessList = computed(() => isProcess && props.showList);

/*
 * Den inloggade, så att hennes eget namn kan märkas *(you)* i väljaren
 * ([[ADR-0123 Ansvarig för en uppgift]] § 5).
 */
const currentUserUlid = usePage().props.auth?.user?.ulid ?? null;

/*
 * Fältet *Assigned to* ritas bara när det finns någon annan att välja
 * ([[ADR-0123 Ansvarig för en uppgift]] § 1). En ensam användare — listan har
 * högst en person — ser det aldrig. Har uppgiften redan en ansvarig ritas
 * fältet ändå, så att hon kan tas bort.
 */
const showAssignee = computed(
    () => props.assignableUsers.length > 1 || Boolean(props.schedule?.assignee),
);

form.transform((data) => {
    const body = { ...data };

    /*
     * Ett dolt listfält ska inte skickas (§ 6): `default_gtd_list` är
     * `sometimes` i UpdateScheduleRequest, och servern behåller radens värde
     * när nyckeln saknas. Detsamma gäller `assignee`: ett fält som inte ritas
     * — för att det inte finns någon att välja — ska inte bära en nyckel som
     * kan nolla en ansvarig användaren inte ser.
     */
    if (props.schedule !== null && ! showEditList.value) {
        delete body.default_gtd_list;
    }

    if (! showAssignee.value) {
        delete body.assignee;
    }

    return body;
});

/* Menyn ovanför formuläret frågar innan den kastar osparade ändringar (issue 1159). */
watch(() => form.isDirty, (dirty) => emit('dirty', dirty), { immediate: true });

/*
 * Dagens datum i webbläsarens LOKALA dag, som `YYYY-MM-DD` — samma format
 * fältet redan har (M123 · issue 2082 § Beslut 5). `toISOString()` räknar i
 * UTC och ger därför fel dag nära midnatt; `getFullYear()`/`getMonth()`/
 * `getDate()` läser den lokala kalendern.
 */
function localToday() {
    const now = new Date();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');

    return `${now.getFullYear()}-${month}-${day}`;
}

/*
 * Det datum formuläret självt fyllde i, om det står kvar orört (Beslut 2).
 * `null` betyder att användaren har valt eller ändrat datumet — då får ett
 * byte tillbaka till `none` inte tömma fältet.
 */
let autoFilledAnchor = null;

/*
 * Förifyllningen gäller bara ett NYTT formulär (Beslut 1 och 3): en
 * engångsuppgift får aldrig ett datum av sig själv, och redigeringen varken
 * fyller i eller tömmer. Väljer användaren `fixed` eller `interval` med ett
 * tomt fält fylls dagens lokala datum i; byter hen tillbaka till `none` töms
 * fältet bara om det ifyllda datumet står kvar orört (Beslut 2).
 */
watch(() => form.recurrence_type, (type) => {
    if (props.schedule === null) {
        if (type === 'none') {
            if (autoFilledAnchor !== null && form.anchor_date === autoFilledAnchor) {
                form.anchor_date = '';
                autoFilledAnchor = null;
            }
        } else if (form.anchor_date === '' || form.anchor_date === null) {
            autoFilledAnchor = localToday();
            form.anchor_date = autoFilledAnchor;
        }
    }

    if (type !== 'none') {
        return;
    }

    form.interval_unit = null;
    form.interval_count = null;
});

/*
 * En ändring användaren gör själv tar över det automatiska datumet (Beslut 2).
 * När formuläret självt skriver fältet är värdet identiskt med
 * `autoFilledAnchor`, och flaggan står kvar.
 */
watch(() => form.anchor_date, (datum) => {
    if (autoFilledAnchor !== null && datum !== autoFilledAnchor) {
        autoFilledAnchor = null;
    }
});

const interval = computed(() => form.recurrence_type !== 'none');

/* Datumet krävs bara av de återkommande typerna (Beslut 1). */
const dateRequired = computed(() => form.recurrence_type !== 'none');

/*
 * Rubriken följer typen OCH ytan (M123 · issue 2044 § 3): `none` frågar efter
 * ett frivilligt datum, `fixed` efter seriens start först vid redigering, och
 * de återkommande typerna efter första eller nästa förfall. Valet av nyckel
 * bor i schedulePresentation.js så att alla sex kombinationerna går att pröva.
 */
const anchorDateLabel = computed(() => t(dueDateLabelKey(
    form.recurrence_type,
    props.schedule === null,
)));

/*
 * Sammanfattningen (§ 5) ritas bara när typen är återkommande och både antal
 * och enhet är valda. Regeln är samma mening som uppgiftens sida visar —
 * `recurrenceLabel()` ur schedulePresentation.js — och följden säger vad
 * typen gör med missade datum.
 */
const showSummary = computed(() => form.recurrence_type !== 'none'
    && form.interval_count !== null
    && form.interval_count !== ''
    && form.interval_unit !== null
    && form.interval_unit !== '');

const summaryRule = computed(() => recurrenceLabel(t, {
    recurrence_type: form.recurrence_type,
    interval_unit: form.interval_unit,
    interval_count: Number(form.interval_count),
}));

const summaryConsequence = computed(() => t(
    `item.schedule.form.summary_consequence_${form.recurrence_type}`,
));

const recurrenceChanged = computed(() => props.schedule !== null && recurrenceFieldsChanged(
    {
        recurrence_type: form.recurrence_type,
        interval_count: form.interval_count,
        interval_unit: form.interval_unit,
        anchor_date: form.anchor_date,
    },
    initialRecurrence,
));

/*
 * Datumraden i sammanfattningen (§ 5). Skapande visar det ifyllda datumet som
 * *First due*; redigering visar den öppna förekomstens förfall som *Next due*
 * så länge upprepningsfälten är orörda. Har de ändrats säger raden att servern
 * räknar om vid sparning — vyn gissar aldrig vart. Datumet formateras som raden
 * *Next due* på schemats sida: `formatDateOnly()` med användarens
 * `formatLocale`.
 */
const summaryDue = computed(() => {
    if (props.schedule === null) {
        return form.anchor_date === '' || form.anchor_date === null
            ? null
            : t('item.schedule.form.summary_first_due', {
                date: formatDateOnly(form.anchor_date, formatLocale.value),
            });
    }

    if (recurrenceChanged.value) {
        return t('item.schedule.form.summary_recalculated');
    }

    return props.openDueAt === null
        ? null
        : t('item.schedule.next_due', {
            date: formatDateOnly(props.openDueAt, formatLocale.value),
        });
});

/*
 * Knappens ord byter medan servern svarar (issue 68a § Beslut 4 och 5): en
 * knapp vars etikett står still medan svaret är på väg ser ut som en död sida.
 */
const submitLabel = computed(() => (form.processing
    ? t('common.pending.default')
    : (isProcess
        ? t('inbox.page.process_confirm')
        : (props.schedule === null ? t('item.schedule.create.submit') : t('item.schedule.update.submit')))));

function submit() {
    /*
     * Läget *process* (M128 · issue 2117): POST till inboxens
     * bearbetningsrutt med `target` och schemats fält. Sidan som ritade
     * formuläret får veta att det gick vägen så att steget kan stängas, och
     * får felen så att domänfelet (`schedule.*`) kan ritas över listan.
     */
    if (isProcess) {
        form.post(props.processUrl, {
            preserveScroll: true,
            onError: (errors) => {
                emit('failed', errors ?? {});
                focusFirstError(errors);
            },
            onSuccess: () => emit('processed'),
        });

        return;
    }

    if (props.schedule === null) {
        form.post(
            props.createUrl ?? `/containers/${props.containerUlid}/items/${props.itemUlid}/schedules`,
            { onError: focusFirstError },
        );

        return;
    }

    form.patch(
        `/containers/${props.containerUlid}/items/${props.itemUlid}/schedules/${props.schedule.ulid}`,
        { onError: focusFirstError },
    );
}
</script>

<template>
    <!--
        Formuläret är en sammanhållen kolumn på `max-w-2xl` (M123 · issue 616
        § 1), grupperat i tre delar i en gemensam ram (§ 2): *Details*,
        *Repetition* och *Lists*. Ramen bär samma tokens som `UiCard`, och
        delarna skiljs av en tunn linje. Save står sist i ramen, under en linje
        (§ 4). Fälten, id:na, namnen och villkoren är oförändrade.
    -->
    <form class="max-w-2xl" @submit.prevent="submit">
        <div class="rounded-card border border-border bg-surface">
            <!-- Details: titeln och anteckningen. -->
            <fieldset class="flex flex-col gap-4 p-4">
                <!--
                    `float-left w-full` tar legendaren ur webbläsarens
                    "rendered legend"-läge (M123 · issue 616, granskningsfynd):
                    utan det ritas orden på ramens överkant, over `p-4`, och
                    *Repetition*/*Lists* hamnar mitt på avdelarlinjen. Som
                    vanligt flex-barn gäller `p-4` och `gap-4` som för fälten.
                -->
                <legend class="float-left w-full text-body font-medium text-ink">
                    {{ t('item.schedule.form.groups.details') }}
                </legend>

                <FormField
                    v-slot="{ describedBy }"
                    :label="t('item.schedule.form.title')"
                    id="title"
                    :error="form.errors.title"
                >
                    <UiInput
                        id="title"
                        v-model="form.title"
                        :described-by="describedBy"
                        name="title"
                        required
                    />
                </FormField>

                <FormField
                    v-slot="{ describedBy }"
                    :label="t('item.schedule.form.notes')"
                    id="notes"
                    :error="form.errors.notes"
                >
                    <!--
                        Anteckningen öppnar `[[`-listan precis som
                        anteckningen på ett item (M134 · issue 650 ·
                        [[ADR-0120 Länkar mellan items i fler fält]] § 3).
                        Fältet är vanlig text; länkformen och infogningen ägs
                        av `useItemLinkInput`, som UiTextarea bär.
                    -->
                    <UiTextarea
                        id="notes"
                        v-model="form.notes"
                        :described-by="describedBy"
                        name="notes"
                        :rows="3"
                        item-links
                    />
                </FormField>
            </fieldset>

            <!--
                Repetition: typen och förklaringen, *Repeat every*-raden,
                datumet, påminnelsen och sammanfattningen — i den ordningen
                (§ 2).
            -->
            <fieldset class="flex flex-col gap-4 border-t border-border p-4">
                <legend class="float-left w-full text-body font-medium text-ink">
                    {{ t('item.schedule.form.groups.repetition') }}
                </legend>

                <!--
                    Återkommandet: tre val och meningen som förklarar det valda
                    (M123 · issue 2044 § 1). Förklaringen står UNDER väljaren och
                    byter med valet — den som väljer fel ser skillnaden direkt, utan
                    att läsa en ADR.
                -->
                <FormField
                    v-slot="{ describedBy }"
                    :label="t('item.schedule.form.recurrence_type')"
                    id="recurrence_type"
                    :error="form.errors.recurrence_type"
                >
                    <UiSelect
                        id="recurrence_type"
                        v-model="form.recurrence_type"
                        :described-by="describedBy"
                        name="recurrence_type"
                    >
                        <option value="none">{{ t('item.schedule.form.type.none') }}</option>
                        <option value="fixed">{{ t('item.schedule.form.type.fixed') }}</option>
                        <option value="interval">{{ t('item.schedule.form.type.interval') }}</option>
                    </UiSelect>

                    <p class="text-body text-ink-muted">
                        {{ t(`item.schedule.form.recurrence_${form.recurrence_type}`) }}
                    </p>
                </FormField>

                <!--
                    *Repeat every* (M123 · issue 616 § 3): antalet och enheten på
                    en rad, med en `sr-only`-etikett per fält så att varje
                    inmatning har ett namn. Fälten finns bara när typen kräver
                    dem, och nollställs när den inte gör det (Beslut 4):
                    `prohibited_if` i den delade FormRequesten avvisar dem
                    annars, och ett fält som skickas med men inte syns är ett
                    422 användaren inte kan förklara. Felen ritas under var
                    sitt fält, alltså under raden.
                -->
                <fieldset v-if="interval" class="flex flex-col gap-2">
                    <legend class="text-body font-medium text-ink">
                        {{ t('item.schedule.form.repeat_every') }}
                    </legend>

                    <div class="flex items-start gap-2">
                        <FormField
                            v-slot="{ describedBy }"
                            :label="t('item.schedule.form.interval_count')"
                            id="interval_count"
                            :error="form.errors.interval_count"
                            label-hidden
                        >
                            <UiInput
                                id="interval_count"
                                v-model="form.interval_count"
                                :described-by="describedBy"
                                type="number"
                                name="interval_count"
                                min="1"
                                required
                                class="w-20"
                            />
                        </FormField>

                        <FormField
                            v-slot="{ describedBy }"
                            :label="t('item.schedule.form.unit')"
                            id="interval_unit"
                            :error="form.errors.interval_unit"
                            label-hidden
                        >
                            <UiSelect
                                id="interval_unit"
                                v-model="form.interval_unit"
                                :described-by="describedBy"
                                name="interval_unit"
                                required
                            >
                                <option :value="null">{{ t('item.schedule.form.unit_none') }}</option>
                                <option value="day">{{ unitLabel('day') }}</option>
                                <option value="week">{{ unitLabel('week') }}</option>
                                <option value="month">{{ unitLabel('month') }}</option>
                                <option value="year">{{ unitLabel('year') }}</option>
                            </UiSelect>
                        </FormField>
                    </div>
                </fieldset>

                <!--
                    Datumet, alltid synligt (§ 3). Rubriken väljs av `anchorDateLabel`:
                    `none` frågar efter ett frivilligt datum, `fixed` efter seriens
                    start först vid redigering, och de återkommande typerna efter
                    första eller nästa förfall. `required` följer SAMMA regel som
                    FormRequesten (Beslut 1): bara `fixed` och `interval` kräver ett
                    datum, och en engångsuppgift får lämnas tom — därför knappen som
                    tömmer fältet.
                -->
                <FormField
                    v-slot="{ describedBy }"
                    :label="anchorDateLabel"
                    id="anchor_date"
                    :error="form.errors.anchor_date"
                >
                    <div class="flex items-center gap-2">
                        <UiInput
                            id="anchor_date"
                            v-model="form.anchor_date"
                            :described-by="describedBy"
                            type="date"
                            name="anchor_date"
                            :required="dateRequired"
                        />

                        <button
                            v-if="form.anchor_date"
                            type="button"
                            :aria-label="t('item.schedule.form.anchor_date_clear')"
                            class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-control border border-border text-ink-muted outline-none hover:bg-surface-sunken focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                            @click="form.anchor_date = ''"
                        >
                            <UiIcon name="close" :size="16" class="h-4 w-4" />
                        </button>
                    </div>
                </FormField>

                <!--
                    Påminnelsen (M123 · issue 2044 § 4). Utan ett datum gör
                    `lead_days` ingenting — det räknar ner till notisen — så fältet
                    döljs i stället för att stå kvar och lova en notis som aldrig
                    kommer. Värdet står kvar i formuläret och skickas med, så att ett
                    datum som sätts tillbaka får sin gamla påminnelse. Etiketten är
                    *Remind me*, och efterledet säger vad talet betyder.
                -->
                <FormField
                    v-if="form.anchor_date"
                    v-slot="{ describedBy }"
                    :label="t('item.schedule.form.reminder')"
                    id="lead_days"
                    :error="form.errors.lead_days"
                >
                    <div class="flex items-center gap-2">
                        <UiInput
                            id="lead_days"
                            v-model="form.lead_days"
                            :described-by="describedBy"
                            type="number"
                            name="lead_days"
                            min="0"
                            max="365"
                            class="w-24"
                        />

                        <span class="text-body text-ink-muted">{{ t('item.schedule.form.lead_days') }}</span>
                    </div>

                    <p class="text-body text-ink-muted">{{ t('item.schedule.form.lead_days_hint') }}</p>
                </FormField>

                <!--
                    *Assigned to* ([[ADR-0123 Ansvarig för en uppgift]] § 5).
                    Första valet är *No one* — `null` — och därefter de
                    möjliga i serverns ordning. Fältet ritas bara när det finns
                    någon annan att välja, eller när uppgiften redan har en
                    ansvarig som ska kunna tas bort (§ 1). Den inloggade står
                    som *Name (you)*.
                -->
                <FormField
                    v-if="showAssignee"
                    v-slot="{ describedBy }"
                    :label="t('item.schedule.form.assignee')"
                    id="assignee"
                    :error="form.errors.assignee"
                >
                    <UiSelect
                        id="assignee"
                        v-model="form.assignee"
                        :described-by="describedBy"
                        name="assignee"
                    >
                        <option :value="null">{{ t('item.schedule.form.assignee_none') }}</option>
                        <option v-for="person in assignableUsers" :key="person.ulid" :value="person.ulid">
                            {{ person.ulid === currentUserUlid
                                ? t('item.schedule.form.assignee_you', { name: person.name })
                                : person.name }}
                        </option>
                    </UiSelect>
                </FormField>

                <!--
                    Sammanfattningen (§ 5): regeln, följden för typen och datumraden.
                    Den ritas bara när typen är återkommande och både antal och enhet
                    är valda, så den aldrig lovar en serie ur ett halvfyllt fält.
                -->
                <div
                    v-if="showSummary"
                    class="flex flex-col gap-1 rounded-control border border-border bg-surface-sunken p-3"
                >
                    <p class="text-body font-medium text-ink">{{ t('item.schedule.form.summary_heading') }}</p>
                    <p class="text-body text-ink">{{ summaryRule }}</p>
                    <p class="text-body text-ink-muted">{{ summaryConsequence }}</p>
                    <p v-if="summaryDue !== null" class="text-body text-ink-muted">{{ summaryDue }}</p>
                </div>
            </fieldset>

            <!--
                Lists (M123 · issue 616 § 2): gruppen och dess legend ritas bara
                när listfältet ritas — vid skapande när `showList` är sann, vid
                redigering bara för en återkommande uppgift utanför inboxen.
                Skapande frågar efter den första förekomstens lista
                (`gtd_list`); redigering efter schemats förval för nästa
                förekomst (`default_gtd_list`). Är fältet dolt skickas det
                inte: `transform` tar bort nyckeln ur PATCH:en.

                Alternativen är `todo.list.*`, samma ord som kolumnens värden —
                utom `inbox`, som är en plats och inte en lista (ADR-0054 § 5).
            -->
            <fieldset
                v-if="(schedule === null && showList) || showProcessList || showEditList"
                class="flex flex-col gap-4 border-t border-border p-4"
            >
                <legend class="float-left w-full text-body font-medium text-ink">
                    {{ t('item.schedule.form.groups.lists') }}
                </legend>

                <FormField
                    v-if="(schedule === null && showList) || showProcessList"
                    v-slot="{ describedBy }"
                    :label="t('item.schedule.form.gtd_list')"
                    id="gtd_list"
                    :error="form.errors.gtd_list"
                >
                    <UiSelect
                        id="gtd_list"
                        v-model="form.gtd_list"
                        :described-by="describedBy"
                        name="gtd_list"
                    >
                        <option value="next">{{ t('todo.list.next') }}</option>
                        <option value="waiting">{{ t('todo.list.waiting') }}</option>
                        <option value="someday">{{ t('todo.list.someday') }}</option>
                    </UiSelect>
                </FormField>

                <FormField
                    v-if="showEditList"
                    v-slot="{ describedBy }"
                    :label="t('item.schedule.form.default_gtd_list')"
                    id="default_gtd_list"
                    :error="form.errors.default_gtd_list"
                >
                    <UiSelect
                        id="default_gtd_list"
                        v-model="form.default_gtd_list"
                        :described-by="describedBy"
                        name="default_gtd_list"
                    >
                        <option value="next">{{ t('todo.list.next') }}</option>
                        <option value="someday">{{ t('todo.list.someday') }}</option>
                    </UiSelect>

                    <p class="text-body text-ink-muted">{{ t('item.schedule.form.default_gtd_list_hint') }}</p>
                </FormField>
            </fieldset>

            <!-- Save står sist i ramen, under en linje och vänsterställd (§ 4). -->
            <div class="border-t border-border p-4">
                <UiButton type="submit" :pending="form.processing" class="self-start">
                    {{ submitLabel }}
                </UiButton>
            </div>
        </div>
    </form>
</template>
