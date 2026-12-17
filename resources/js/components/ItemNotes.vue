<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useHttp } from '@inertiajs/vue3';
import ItemLinkSuggestions from './ItemLinkSuggestions.vue';
import MarkdownToolbar from './MarkdownToolbar.vue';
import NotesFullscreen from './NotesFullscreen.vue';
import UiCard from './UiCard.vue';
import UiIcon from './UiIcon.vue';
import { useItemLinkInput } from '../composables/useItemLinkInput.js';
import { useMarkdownToolbar } from '../composables/useMarkdownToolbar.js';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Itemets anteckning på översikten — M42 · issue 325 ·
 * [[ADR-0066 Itemets anteckning]] § 3–9.
 *
 * **Läsläget ritar HTML som servern har ritat.** `notesHtml` kommer ur
 * App\Actions\Item\RenderItemNotes och skrivs med `v-html`. Det är ett av två
 * ställen i koden där `v-html` används för innehåll — det andra är Help.vue —
 * och undantaget gäller bara just den här HTML:en: klienten ritar aldrig Markdown själv (§ 2 och 3).
 * Förbudet i [[ADR-0057 Ikoner och typsnitt]] § 2 gäller ikonernas SVG och
 * står kvar.
 *
 * **Den som har `update` redigerar direkt i rutan** (§ 5). Ett klick i rutan,
 * utom på en länk, eller Enter när den har fokus, gör den till ett
 * `<textarea>` med markören i slutet. Fältet växer med texten till 50 rader och scrollar därefter
 * ([[ADR-0127 Anteckningens verktyg]] § 1). När det tappar
 * fokus, eller vid Esc, ritas läsläget igen ur svarets `notes_html`. En tom
 * anteckning visar fältet direkt, så att man kan börja skriva utan att först
 * klicka fram det.
 *
 * Klicket fångas med en lyssnare på omslaget i stället för med `@click`:
 * innehållet är serverritad HTML som kan bära länkar, och en `<div>` med
 * `@click` går inte att nå med tabb (GenomgangTest). Rutan har därför
 * `tabindex="0"` och Enter, och lyssnaren hoppar över länkar — samma regel
 * som § 5 säger.
 *
 * **Anteckningen sparas av sig själv** (§ 6). En sekund efter sista
 * tangenttrycket, och direkt när fältet tappar fokus, skickas den till
 * `containers.items.notes.update` med Inertias `useHttp` — en vanlig
 * HTTP-förfrågan och inte ett sidbesök, så sidan laddas inte om och det man
 * skriver medan en sparning pågår står kvar. Bara en förfrågan åt gången:
 * kommer en ny ändring medan en sparning pågår skickas den när den första är
 * klar. Statusraden bredvid rubriken säger *Saving…*, *Saved* eller *Not
 * saved* med *Try again*, och `beforeunload` varnar medan en ändring väntar.
 *
 * **Den som sparar sist vinner** (§ 7). Ingen versionskontroll och ingen
 * sammanslagning; servern jämför ingen `updated_at` och klienten skickar
 * ingen.
 *
 * **Den som saknar `update` ser den ritade anteckningen utan fält** (§ 8).
 * Är anteckningen tom ritas ingen ruta alls.
 *
 * Typografin för den ritade HTML:en — rubriker, listor, kod, citat, tabeller
 * och länkar — står i `.item-notes-content` i resources/css/app.css med
 * designsystemets token (§ 3). Ingen typografiplugin.
 */
const props = defineProps({
    /* Itemet ur detaljvyns props; `notes` är den råa texten fältet öppnas med. */
    item: { type: Object, required: true },
    /* Anteckningen ritad som HTML, eller null när den är tom. */
    notesHtml: { type: String, default: null },
    /* Får användaren ändra itemet? Samma grind som `can.update`. */
    canEdit: { type: Boolean, required: true },
    /* Adressen till `containers.items.notes.update`. */
    updateUrl: { type: String, required: true },
});

const { t } = useTranslations();

/*
 * Den sparade texten och utkastet hålls isär: statusraden och
 * `beforeunload` frågar om de två skiljer sig, och svaret är vad som avgör om
 * en sparning väntar. `rendered` är HTML:en läsläget ritar, och den byts mot
 * svarets `notes_html` när en sparning har gått igenom.
 */
const savedText = ref(props.item.notes ?? '');
const draft = ref(savedText.value);
const rendered = ref(props.notesHtml);
const editing = ref(props.canEdit && draft.value.trim() === '');
const status = ref(null);
const saving = ref(false);

const http = useHttp({ notes: savedText.value });
const taskHttp = useHttp({ index: 0, checked: false });

/*
 * Kryssrutorna i läsläget — M167 · issue 2485 · [[ADR-0127 Anteckningens
 * verktyg]] § 4. Servern ritar dem `disabled`; här tas `disabled` bort för
 * den som har `update`, men bara när ingen sparning väntar eller pågår.
 * `taskBusy` gäller medan en ruta sparas. Ändringen görs av servern, som
 * svarar med ny text och ny HTML.
 */
const taskBusy = ref(false);
const taskFailed = ref(false);

const box = ref(null);
const field = ref(null);
const readView = ref(null);

/*
 * Helskärmen — M167 · issue 2484 · [[ADR-0127 Anteckningens verktyg]] § 3.
 * `moving` gäller medan innehållet flyttas mellan kortet och lagret: att
 * flytta ett fokuserat fält i DOM:en kan ge en `blur`, och den får inte lämna
 * redigeringsläget. Fältet fyller höjden i helskärm, så `fit()` rör då ingen
 * höjd och taket på 50 rader gäller inte.
 */
const fullscreen = ref(false);
const layer = ref(null);
const openButton = ref(null);
let moving = false;

async function setFullscreen(on) {
    if (fullscreen.value === on) {
        return;
    }

    moving = true;
    fullscreen.value = on;

    await nextTick();
    await nextTick();

    if (on) {
        if (editing.value && field.value) {
            field.value.focus();
        } else {
            layer.value?.focusClose();
        }
    } else {
        openButton.value?.focus();
    }

    fit();
    moving = false;
}

/*
 * `[[`-listan — M127 · issue 627, utbruten till en composable i M134 · issue
 * 2188 så att fälten delar den, [[ADR-0117 Länkar mellan items i
 * anteckningen]] § 7 och [[ADR-0120 Länkar mellan items i fler fält]] § 3.
 * Sökordet, frågan till `/items/lookup`, markeringen, tangentbordet och
 * infogningen bor i resources/js/composables/useItemLinkInput.js. Här finns
 * bara det som är anteckningens: utkastet, sparningen och höjden.
 *
 * Ett val är en vanlig ändring: `onInsert` sätter utkastet, höjden och
 * autosparningen, precis som en tangenttryckning.
 */
const {
    suggestions,
    suggestionOpen,
    suggestionIndex,
    term,
    refreshSuggestions,
    closeSuggestions,
    chooseSuggestion,
    onFieldKeyup,
    onFieldClick,
    onFieldKeydown: onLinkKeydown,
    dispose: disposeLinkInput,
} = useItemLinkInput({
    field,
    enabled: () => editing.value,
    onInsert: (next) => {
        draft.value = next;
        status.value = saving.value ? 'saving' : null;
        fit();
        scheduleSave();
    },
});

/*
 * Verktygsraden — M167 · issue 2483 · [[ADR-0127 Anteckningens verktyg]] § 2.
 * En knapptryckning är en vanlig ändring (krav 6): `onChange` gör samma sak
 * som en tangenttryckning och som `onInsert` ovan.
 */
const toolbar = useMarkdownToolbar({
    field,
    refreshSuggestions,
    onChange: (next) => {
        draft.value = next;
        status.value = saving.value ? 'saving' : null;
        fit();
        scheduleSave();
    },
});

let timer = null;
let failed = false;

function syncTasks() {
    const inputs = readView.value?.querySelectorAll('input[data-task-index]') ?? [];
    const enabled = props.canEdit && ! saving.value && ! taskBusy.value && ! isDirty();

    inputs.forEach((input) => {
        input.disabled = ! enabled;
    });
}

watch([rendered, editing, saving, taskBusy, draft, savedText, fullscreen], () => nextTick(syncTasks), { flush: 'post' });

/*
 * Rutan ritas när den går att redigera eller när det finns något att läsa.
 * En tom anteckning för en läsare är ingen tom ruta: den ritas inte alls
 * (§ 8).
 */
const showCard = computed(() => props.canEdit || rendered.value !== null);

/*
 * Frågan statusraden och `beforeunload` ställer: väntar en osparad ändring?
 *
 * Jämförelsen är trimmad därför att servern trimmar `notes` (Laravels
 * `TrimStrings`). Utan trimningen hade ett avslutande blanksteg setts som en
 * ändring varje gång en sparning kom tillbaka, och skickats igen i en slinga.
 */
function isDirty() {
    return draft.value.trim() !== savedText.value.trim();
}

function scheduleSave() {
    clearTimeout(timer);
    timer = setTimeout(saveNow, 1000);
}

/*
 * Sparar utkastet om det skiljer sig från det sparade. `saving` är grinden
 * som gör att bara en förfrågan är i luften: en ändring som kommer medan den
 * första pågår skickas av `onFinish` när den första är klar.
 */
function saveNow() {
    clearTimeout(timer);
    timer = null;

    if (! props.canEdit || saving.value || ! isDirty()) {
        return;
    }

    /*
     * Det som skickas är det som sparades. Servern trimmar `notes`, så
     * `savedText` får inte sättas ur svaret: då hade ett avslutande blanksteg
     * setts som en ny ändring och skickats om och om igen.
     */
    const sent = draft.value;

    saving.value = true;
    failed = false;
    taskFailed.value = false;
    status.value = 'saving';
    http.notes = sent;

    http.patch(props.updateUrl, {
        onSuccess: (response) => {
            savedText.value = sent;
            rendered.value = response?.notes_html ?? null;
            status.value = 'saved';
        },
        onError: () => {
            failed = true;
            status.value = 'error';
        },
        onHttpException: () => {
            failed = true;
            status.value = 'error';
        },
        onNetworkError: () => {
            failed = true;
            status.value = 'error';
        },
        onFinish: () => {
            saving.value = false;

            // En ändring som kom medan förfrågan pågick skickas nu, men bara
            // efter en lyckad sparning: ett fel väntar på *Try again* och ska
            // inte bli en oändlig serie förfrågningar.
            if (! failed && isDirty()) {
                saveNow();
            }
        },
    }).catch(() => {});
}

function retry() {
    saveNow();
}

/*
 * Fältet börjar tre rader högt (`rows="3"` och `min-h-[calc(3lh+…)]` i mallen)
 * och växer med texten upp till 50 rader (`max-h-[calc(50lh+…)]`); därefter
 * scrollar det inuti ([[ADR-0127 Anteckningens verktyg]] § 1). Minsta höjden
 * gör att `height = 'auto'` följt av `scrollHeight` aldrig krymper det under
 * tre rader när text raderas. Webbläsaren håller höjden inom `max-height`.
 * `scrollHeight` räknar inte med kanten, så den läggs till; under taket
 * döljs rullningslisten, över taket visas den.
 */
function fit() {
    const element = field.value;

    if (element === null) {
        return;
    }

    if (fullscreen.value) {
        element.style.height = '';
        element.style.overflowY = '';

        return;
    }

    element.style.height = 'auto';
    const border = element.offsetHeight - element.clientHeight;

    element.style.height = `${element.scrollHeight + border}px`;
    element.style.overflowY = element.scrollHeight > element.clientHeight ? 'auto' : 'hidden';
}

function onInput(event) {
    draft.value = event.target.value;
    status.value = saving.value ? 'saving' : null;
    fit();
    refreshSuggestions();
    scheduleSave();
}

async function enterEdit() {
    if (! props.canEdit || editing.value) {
        return;
    }

    status.value = null;
    editing.value = true;

    await nextTick();
    fit();

    const element = field.value;

    if (element === null) {
        return;
    }

    // Slutet kan ligga nedanför taket: scrolla dit så att markören syns.
    element.scrollTop = element.scrollHeight;

    element.focus();

    const end = element.value.length;
    element.setSelectionRange(end, end);
}

function onBlur(event) {
    if (! editing.value || moving) {
        return;
    }

    // Fokus till en knapp i verktygsraden (tangentbordet) lämnar inte redigeringsläget.
    if (event?.relatedTarget?.closest?.('[role="toolbar"]')) {
        return;
    }

    // Fokus till helskärmsknappen eller lagrets rubrikrad (stängknappen, "Try again") lämnar det inte heller.
    const target = event?.relatedTarget;

    if (target && (target === openButton.value || target.closest?.('[data-notes-fullscreen-bar]'))) {
        return;
    }

    closeSuggestions();
    saveNow();

    // En tömd anteckning visar fältet direkt även fortsättningsvis (§ 5).
    if (draft.value.trim() !== '') {
        editing.value = false;
    }
}

async function leaveEdit() {
    if (! editing.value) {
        return;
    }

    saveNow();

    if (draft.value.trim() === '') {
        return;
    }

    editing.value = false;

    await nextTick();
    readView.value?.focus();
}

/*
 * Esc lämnar redigeringsläget. Nyckeln läses ur `event.key` i stället för
 * `@keydown.esc`: GenomgangTest fäller varje `@keydown.esc` som en egen
 * fokusfälla, och den regeln handlar om overlays — den här rutan är ingen.
 *
 * **Medan `[[`-listan är öppen gör Enter och Esc inget annat** (ADR-0117
 * § 7): composablen hanterar pilarna, Enter och Esc och säger till med
 * `true`, så Esc som stänger listan inte också lämnar redigeringsläget.
 */
function onFieldKeydown(event) {
    if (onLinkKeydown(event)) {
        return;
    }

    // Kortkommandona kommer efter listan: den får Enter, pilarna och Esc först.
    if (toolbar.onKeydown(event)) {
        return;
    }

    if (event.key !== 'Escape') {
        return;
    }

    // I helskärm lämnar Esc inte redigeringsläget: den stänger lagret, som lyssnar på tangenten.
    if (fullscreen.value) {
        return;
    }

    event.preventDefault();
    leaveEdit();
}

/*
 * Klicket i läsläget. Länkar i den ritade HTML:en ska gå att följa, så ett
 * klick som landar i en `<a>` lämnas åt webbläsaren.
 */
function saveTask(input) {
    const checked = input.checked;

    taskBusy.value = true;
    taskFailed.value = false;
    status.value = 'saving';
    taskHttp.index = Number(input.dataset.taskIndex);
    taskHttp.checked = checked;

    const fail = () => {
        input.checked = ! checked;
        taskFailed.value = true;
        status.value = 'error';
    };

    taskHttp.patch(`${props.updateUrl}/tasks`, {
        onSuccess: (response) => {
            const next = response?.notes ?? savedText.value;

            savedText.value = next;
            draft.value = next;
            rendered.value = response?.notes_html ?? null;
            status.value = 'saved';
        },
        onError: fail,
        onHttpException: fail,
        onNetworkError: fail,
        onFinish: () => {
            taskBusy.value = false;
        },
    }).catch(() => {});
}

function onReadClick(event) {
    if (! props.canEdit || editing.value) {
        return;
    }

    const task = event.target instanceof Element ? event.target.closest('input[data-task-index]') : null;

    if (task !== null) {
        if (! task.disabled) {
            saveTask(task);
        }

        return;
    }

    if (event.target instanceof Element && event.target.closest('a') !== null) {
        return;
    }

    enterEdit();
}

/*
 * Enter i läsläget. Tangenttryck från innehållet bubblar upp till rutan, så
 * en länk som tabbats fram får sin Enter av webbläsaren — annars hade
 * tangentbordsanvändare inte kunnat följa länkarna i sin egen anteckning,
 * samma undantag som `onReadClick` gör för musen.
 */
function onReadKeydown(event) {
    if (! props.canEdit || editing.value || event.key !== 'Enter') {
        return;
    }

    if (event.target !== event.currentTarget) {
        return;
    }

    event.preventDefault();
    enterEdit();
}

function onBeforeUnload(event) {
    if (! saving.value && ! isDirty()) {
        return;
    }

    event.preventDefault();
    event.returnValue = '';
}

onMounted(() => {
    window.addEventListener('beforeunload', onBeforeUnload);
    box.value?.addEventListener('click', onReadClick);
    syncTasks();

    if (editing.value) {
        nextTick(fit);
    }
});

onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', onBeforeUnload);
    box.value?.removeEventListener('click', onReadClick);
    clearTimeout(timer);
    disposeLinkInput();
});
</script>

<template>
    <UiCard v-if="showCard">
        <template #heading>{{ t('item.show.notes') }}</template>

        <!--
            Slotten ritas alltid när kortet ritas: helskärmsknappen står där
            för alla som ser kortet (M167 · issue 2484). Statusraden står kvar
            bredvid, när det finns något att säga.
        -->
        <template #action>
            <span class="inline-flex items-center gap-2">
                <template v-if="status !== null">
                    <span v-if="status === 'saving'" class="text-meta text-ink-muted">{{ t('item.notes.saving') }}</span>
                    <span v-else-if="status === 'saved'" class="text-meta text-ink-muted">{{ t('item.notes.saved') }}</span>
                    <span v-else class="inline-flex items-center gap-2 text-meta text-danger">
                        {{ t('item.notes.not_saved') }}
                        <button
                            v-if="! taskFailed"
                            type="button"
                            class="inline-flex min-h-11 items-center font-medium text-accent underline"
                            @click="retry"
                        >
                            {{ t('item.notes.try_again') }}
                        </button>
                    </span>
                </template>

                <button
                    ref="openButton"
                    type="button"
                    class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-control text-ink-muted outline-none hover:text-ink focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                    :title="t('item.notes.fullscreen')"
                    :aria-label="t('item.notes.fullscreen')"
                    @click="setFullscreen(true)"
                >
                    <UiIcon name="fullscreen" :size="16" />
                </button>
            </span>
        </template>

        <NotesFullscreen ref="layer" :fullscreen="fullscreen" @close="setFullscreen(false)">
        <template #heading>{{ t('item.show.notes') }}</template>
        <template #status>
            <span v-if="status === 'saving'" class="text-meta text-ink-muted">{{ t('item.notes.saving') }}</span>
            <span v-else-if="status === 'saved'" class="text-meta text-ink-muted">{{ t('item.notes.saved') }}</span>
            <span v-else-if="status === 'error'" class="inline-flex items-center gap-2 text-meta text-danger">
                {{ t('item.notes.not_saved') }}
                <button v-if="! taskFailed" type="button" class="inline-flex min-h-11 items-center font-medium text-accent underline" @click="retry">
                    {{ t('item.notes.try_again') }}
                </button>
            </span>
        </template>

        <div ref="box" :class="fullscreen ? 'flex min-h-0 flex-1 flex-col' : ''">
            <div v-if="editing" class="relative" :class="fullscreen ? 'flex min-h-0 flex-1 flex-col' : ''">
                <MarkdownToolbar :actions="toolbar" />

                <textarea
                    id="item-notes"
                    ref="field"
                    :value="draft"
                    rows="3"
                    :placeholder="t('item.notes.placeholder')"
                    :aria-label="t('item.show.notes')"
                    :class="fullscreen ? 'min-h-0 flex-1' : 'max-h-[calc(50lh+1rem+2px)] min-h-[calc(3lh+1rem+2px)]'"
                    class="block w-full resize-none overflow-y-auto rounded-control border border-border bg-surface px-3 py-2 text-body text-ink outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                    @input="onInput"
                    @blur="onBlur"
                    @click="onFieldClick"
                    @keyup="onFieldKeyup"
                    @keydown="onFieldKeydown"
                />

                <!--
                    Listan som `[[` öppnar (ADR-0117 § 7). Den ligger i en
                    `relative`-förälder och lägger sig under fältet, så raden
                    under fältet inte flyttas när listan kommer och går.

                    Den får sträcka sig nedanför kortets ram för att `UiCard`
                    bara klipper kort med bild (#2155). Kortet här får därför
                    ingen `media`-slot: då skärs listan av igen.
                -->
                <ItemLinkSuggestions
                    v-if="suggestionOpen"
                    :items="suggestions"
                    :active-index="suggestionIndex"
                    :term="term"
                    @activate="suggestionIndex = $event"
                    @select="chooseSuggestion"
                />
            </div>

            <!--
                Läsläget. Den ritade HTML:en är serverritad enligt
                ADR-0066 § 2 och 3, och det här är det enda stället i koden
                där `v-html` bär innehåll — det andra är Help.vue.
            -->
            <div
                v-else
                ref="readView"
                class="item-notes-content cursor-text rounded-control outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                :tabindex="canEdit ? 0 : undefined"
                :aria-label="canEdit ? t('item.show.notes') : undefined"
                @keydown="onReadKeydown"
                v-html="rendered"
            />

            <p v-if="editing" class="mt-2 text-meta text-ink-muted">
                {{ t('item.notes.toolbar_hint') }}
                <a
                    href="/help/articles/how-do-i-format-a-note"
                    class="underline hover:text-ink"
                    @mousedown.prevent
                >{{ t('item.notes.formatting_help') }}</a>
            </p>
        </div>
        </NotesFullscreen>
    </UiCard>
</template>
