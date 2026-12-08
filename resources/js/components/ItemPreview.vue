<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import ItemIcon from './ItemIcon.vue';
import LinkedText from './LinkedText.vue';
import { splitLinkedText } from './itemLinks.js';
import { useFormat } from '../composables/useFormat.js';
import { useTranslations } from '../composables/useTranslations.js';
import { useRelativeDate } from '../composables/useRelativeDate.js';
import { formatFieldValue } from './fields/fieldPresentation.js';

/*
 * Förhandsvisningen, se issue 576 · [[ADR-0110 Kartans förhandsvisning]] § 7,
 * 9 och 13, och issue 577 · § 10–13.
 *
 * **Komponenten vet inte var den visas.** `ItemGraph.vue` (*Neighbourhood* och
 * *Whole container*) och `ItemMap.vue` (*Focus*) äger var sin instans; här
 * bor bara formen. Innehållet är svaret från `GET …/items/{item}/preview`
 * (App\Actions\Item\ResolveItemPreview, issue 574) och räknas aldrig om här.
 *
 * **Tre former.** `hover` (förvalet) är rutan som följer noden. `embedded`
 * lägger samma innehåll i `ItemPreviewSheet` i stället för att fästa det vid
 * noden. `interactive` är tangentbordsläget: rutan blir en icke-modal dialog
 * med `role="dialog"` och `aria-labelledby` på itemets namn, fokus flyttas in
 * och Tab stannar mellan rutans länkar, *Open item* och *Centre here*.
 *
 * **Fyra delar i fast ordning** (§ 7): rubriken med ikonen, namnet som länk,
 * kategorin och statusen när den är `overdue`; uppgifterna; fälten; och raden
 * med antal och aktivitet. En del utan innehåll ritas inte och ingen
 * platshållare visas — men rubriken och uppgiftsdelen finns alltid, för
 * uppgiftsdelen säger *No scheduled tasks* när inget är schemalagt.
 *
 * **Rutan är HTML och ligger fast i fönstret** (§ 3): den placeras efter
 * nodens `getBoundingClientRect()`, hålls inom fönstret och vänder sida när
 * platsen under inte räcker. En osynlig brygga mellan noden och rutan låter
 * pekaren gå in i rutan utan att den stängs (§ 9). I arket mäts ingenting:
 * där äger panelen platsen.
 *
 * **Länkarna är inte i tabbordningen utanför läget.** Rutan visas vid hovring
 * och fokus, men tar inte fokus och ska inte stjäla Tab från noderna (§ 13):
 * varje länk bär `tabindex="-1"` och går ändå att klicka med musen. I det
 * interaktiva läget är de tabbbara i stället. Ett textfälts länkar ritas av
 * `LinkedText.vue`, som inte tar en `tabindex`-prop; `syncFieldLinkTabindex()`
 * sätter den på fältlänkarna efter varje ritning, så de lyder samma regel.
 *
 * **Medan svaret är på väg står skelettrader**, och de är `aria-hidden`; rutan
 * bär `aria-busy`. Ett fel — också 429 — blir en kort rad i rutan och ingen
 * notis (§ 9).
 */

const props = defineProps({
    /*
     * Noden ur kartans data, med `anchor`: `{ulid, name, icon, icon_color,
     * status, anchor}`. `anchor` är DOM-elementet rutan mäts mot.
     */
    node: { type: Object, required: true },
    /* Svaret från issue 574, eller null medan det hämtas eller efter ett fel. */
    preview: { type: Object, default: null },
    loading: { type: Boolean, default: false },
    failed: { type: Boolean, default: false },
    containerUlid: { type: String, required: true },
    /*
     * Nodens befintliga adress — samma som ett klick på noden i dag. Bär
     * *Centre here* i det interaktiva läget (issue 577 · § 11). `null` för
     * containern, som inte har någon förhandsvisning.
     */
    centreHref: { type: String, default: null },
    /*
     * Tangentbordsläget (issue 577 · § 11): en icke-modal dialog med fokus
     * inne. `false` är rutan vid hovring och fokus.
     */
    interactive: { type: Boolean, default: false },
    /*
     * Sant inne i `ItemPreviewSheet`: innehållet fästs inte vid noden och
     * mäts inte — panelen äger platsen (§ 10).
     */
    embedded: { type: Boolean, default: false },
});

const emit = defineEmits(['enter', 'leave']);

const { t } = useTranslations();
const { dueDate, eventDate } = useRelativeDate();
const { formatLocale, formatAmount } = useFormat();

/* Dialogens namn: itemets namn, inte sammanfattningen (§ 13). */
const nameId = `item-preview-name-${useId()}`;

/* Rubriken: kartans data fram till svaret, sedan svarets egna värden. */
const item = computed(() => props.preview?.item ?? null);
const itemHref = computed(() => `/containers/${props.containerUlid}/items/${props.node.ulid}`);
const name = computed(() => item.value?.name ?? props.node.name);
const icon = computed(() => item.value?.icon ?? props.node.icon);
const iconColor = computed(() => item.value?.icon_color ?? props.node.icon_color);
const category = computed(() => item.value?.category ?? null);
const overdue = computed(() => (item.value?.status ?? props.node.status) === 'overdue');

/*
 * Fälten: de fem värden servern valde, formaterade som på itemets sida.
 * Ett textvärde med en länk bär dessutom kartan `item_links` och ritas av
 * `LinkedText.vue` — en itemlänk läsaren får öppna i samma flik, en adress i
 * ny flik och en otillgänglig itemlänk struken, utan `v-html`
 * ([[ADR-0120 Länkar mellan items i fler fält]] § 4). Kartan hör till itemet,
 * inte till fältet, och servern har redan prövat läsarens åtkomst.
 */
const fieldRows = computed(() => (props.preview?.fields ?? []).map((field, index) => {
    const value = formatFieldValue(field, formatLocale.value, t);
    const row = { key: `${index}-${field.label}`, label: field.label, value };

    if (field.type === 'text' && typeof value === 'string') {
        const links = props.preview?.item_links ?? {};

        if (splitLinkedText(value, links).some((segment) => segment.kind !== 'text')) {
            row.links = links;
            row.linked = true;
        }
    }

    return row;
}).filter((row) => row.value !== null));

/* Uppgifterna: antalet per grupp som har rader, i `ListTodo`:s ordning. */
const SUMMARY_GROUPS = ['overdue', 'today', 'this_week', 'upcoming', 'no_date'];

const groupCounts = computed(() => {
    const counts = props.preview?.tasks?.counts;

    if (counts === undefined) {
        return [];
    }

    return SUMMARY_GROUPS
        .filter((group) => (counts[group] ?? 0) > 0)
        .map((group) => ({
            key: group,
            label: t(`todo.group.${group}`),
            count: counts[group],
            overdue: group === 'overdue',
        }));
});

const hasTasks = computed(() => groupCounts.value.length > 0);

const taskRows = computed(() => (props.preview?.tasks?.rows ?? []).map((row) => ({
    key: row.ulid,
    title: row.title,
    item: row.item,
    overdue: row.group === 'overdue',
    date: row.due_at === null || row.due_at === undefined ? null : dueDate(row.due_at, row.group === 'overdue'),
})));

/* Raden med antal och aktivitet. */
const attachments = computed(() => props.preview?.attachments?.count ?? 0);
const attachmentsLabel = computed(() => (attachments.value === 1
    ? t('item.preview.attachments_one')
    : t('item.preview.attachments', { count: attachments.value })));

const financeCount = computed(() => props.preview?.finances?.count ?? 0);
const financeTotals = computed(() => props.preview?.finances?.totals ?? []);
const transactionsLabel = computed(() => (financeCount.value === 1
    ? t('item.preview.transactions_one')
    : t('item.preview.transactions', { count: financeCount.value })));

const activity = computed(() => props.preview?.activity ?? null);

const activityDate = computed(() => (activity.value === null ? '' : eventDate(activity.value.created_at).text ?? ''));

/* Samma mening som historikfliken: handlingens ord ur `audit.action.*`. */
const activitySentence = computed(() => {
    if (activity.value === null) {
        return '';
    }

    return t(`audit.action.${activity.value.action}`, {
        user: activity.value.user ?? t('audit.fallback.user'),
        item: activity.value.item ?? t('audit.fallback.item'),
        fields: (activity.value.changed ?? []).map((field) => t(`audit.field.${field}`)).join(', '),
    });
});

/* Utan en läsbar händelse står *Updated* med `updated_at` — ett datum, ingen länk. */
const updatedText = computed(() => {
    const date = item.value === null ? null : eventDate(item.value.updated_at).text;

    return date === null ? '' : t('item.preview.updated', { date });
});

/*
 * Placeringen (§ 3). Rutan mäts efter att den ritats, placeras under noden om
 * det finns plats och annars ovanför, och hålls inom fönstret i båda riktningarna.
 */
const box = ref(null);
const position = ref({ left: '0px', top: '0px' });
const bridge = ref(null);

const MARGIN = 8;

function measure() {
    if (props.embedded || box.value === null || typeof props.node.anchor?.getBoundingClientRect !== 'function') {
        return;
    }

    const anchor = props.node.anchor.getBoundingClientRect();
    const size = box.value.getBoundingClientRect();
    const below = window.innerHeight - anchor.bottom;
    const above = anchor.top;
    const placeBelow = below >= size.height + MARGIN || below >= above;

    const top = Math.max(
        MARGIN,
        placeBelow
            ? Math.min(anchor.bottom + MARGIN, window.innerHeight - size.height - MARGIN)
            : anchor.top - size.height - MARGIN,
    );
    const left = Math.max(
        MARGIN,
        Math.min(anchor.left + anchor.width / 2 - size.width / 2, window.innerWidth - size.width - MARGIN),
    );

    position.value = { left: `${left}px`, top: `${top}px` };

    // Bryggan: en osynlig yta mellan noden och rutan, så att pekaren kan gå
    // in i rutan utan att lämna båda (§ 9).
    const width = Math.max(24, Math.min(anchor.width, size.width));
    const bridgeLeft = Math.max(
        MARGIN,
        Math.min(anchor.left + anchor.width / 2 - width / 2, window.innerWidth - width - MARGIN),
    );

    if (placeBelow && top > anchor.bottom) {
        bridge.value = {
            left: `${bridgeLeft}px`,
            top: `${anchor.bottom}px`,
            width: `${width}px`,
            height: `${top - anchor.bottom}px`,
        };
    } else if (! placeBelow && anchor.top > top + size.height) {
        bridge.value = {
            left: `${bridgeLeft}px`,
            top: `${top + size.height}px`,
            width: `${width}px`,
            height: `${anchor.top - (top + size.height)}px`,
        };
    } else {
        bridge.value = null;
    }
}

let observer = null;

watch(box, (element) => {
    observer?.disconnect();
    observer = null;

    if (props.embedded || element === null || typeof ResizeObserver === 'undefined') {
        return;
    }

    observer = new ResizeObserver(measure);
    observer.observe(element);
}, { flush: 'post' });

watch(() => [props.preview, props.loading, props.node], () => {
    if (! props.embedded) {
        nextTick(measure);
    }
});

onMounted(() => {
    if (props.embedded) {
        return;
    }

    nextTick(measure);

    window.addEventListener('resize', measure);
    window.addEventListener('scroll', measure, true);
});

onBeforeUnmount(() => {
    observer?.disconnect();
    observer = null;

    window.removeEventListener('resize', measure);
    window.removeEventListener('scroll', measure, true);
});

/*
 * Det interaktiva läget (ADR-0110 § 11). Fokus flyttas till den första
 * åtgärden, Tab och Shift+Tab går mellan rutans länkar och stannar där, och
 * Escape ägs av `useItemPreview`, som stänger lagret och lämnar tillbaka
 * fokus till noden. Här finns bara fokusfällan.
 */
const focusables = () => [...(box.value?.querySelectorAll('a[href], button:not([disabled])') ?? [])];

function focusFirstAction() {
    if (! props.interactive) {
        return;
    }

    // *Open item* är den första åtgärden i raden — rubrikens namnlänk är
    // samma mål men står ovanför innehållet.
    const action = box.value?.querySelector('[data-item-preview-actions] a, [data-item-preview-actions] button') ?? focusables()[0];

    action?.focus();
}

watch(() => props.interactive, (on) => {
    if (on) {
        nextTick(focusFirstAction);
    }
}, { flush: 'post' });

onMounted(() => {
    if (props.interactive) {
        nextTick(focusFirstAction);
    }
});

function onKeydown(event) {
    if (! props.interactive || event.key !== 'Tab') {
        return;
    }

    const items = focusables();

    if (items.length === 0) {
        return;
    }

    const first = items[0];
    const last = items[items.length - 1];
    const current = document.activeElement;

    if (event.shiftKey && (current === first || ! box.value.contains(current))) {
        event.preventDefault();
        last.focus();
    } else if (! event.shiftKey && (current === last || ! box.value.contains(current))) {
        event.preventDefault();
        first.focus();
    }
}

/*
 * Fältlänkarna ritas av `LinkedText.vue`, som inte tar en `tabindex`-prop.
 * Utanför det interaktiva läget bär de därför `tabindex="-1"` som rutans
 * övriga länkar, så rutan aldrig stjäl Tab från noderna (§ 13); i läget tas
 * attributet bort och de är tabbbara. Synkningen sker efter varje ritning,
 * eftersom `LinkedText` skapar sina `<a>` först när svaret kommit.
 */
function syncFieldLinkTabindex() {
    const links = box.value?.querySelectorAll('[data-item-preview-fields] a') ?? [];

    for (const link of links) {
        if (props.interactive) {
            link.removeAttribute('tabindex');
        } else {
            link.setAttribute('tabindex', '-1');
        }
    }
}

watch(() => [props.preview, props.loading, props.interactive], () => {
    nextTick(syncFieldLinkTabindex);
}, { flush: 'post' });

onMounted(() => {
    nextTick(syncFieldLinkTabindex);
});
</script>

<template>
    <div
        v-if="!embedded && bridge !== null"
        aria-hidden="true"
        data-item-preview-bridge
        class="fixed z-50"
        :style="bridge"
        @mouseenter="emit('enter')"
        @mouseleave="emit('leave')"
    ></div>

    <div
        ref="box"
        data-item-preview
        :role="interactive ? 'dialog' : null"
        :aria-labelledby="interactive ? nameId : null"
        :aria-busy="loading ? 'true' : 'false'"
        :class="embedded
            ? 'flex flex-col gap-3'
            : 'fixed z-50 flex flex-col gap-3 overflow-y-auto rounded-card border border-border bg-surface p-4 shadow-card'"
        :style="embedded ? null : [position, { maxWidth: '22rem', maxHeight: 'min(70vh, 28rem)' }]"
        @mouseenter="emit('enter')"
        @mouseleave="emit('leave')"
        @keydown="onKeydown"
    >
        <!-- Rubriken: ikonen, namnet som länk, kategorin och statusen. -->
        <header class="flex items-start gap-2">
            <ItemIcon :name="icon" :color="iconColor" :size="20" class="shrink-0" />

            <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                <Link
                    :href="itemHref"
                    :id="nameId"
                    :tabindex="interactive ? undefined : -1"
                    class="block truncate text-body font-medium text-accent hover:underline"
                >{{ name }}</Link>

                <div
                    v-if="category !== null || overdue"
                    class="flex flex-wrap items-center gap-2 text-meta text-ink-muted"
                >
                    <span v-if="category !== null" class="truncate">{{ category }}</span>
                    <span v-if="overdue" class="text-danger">{{ t('item.graph.status.overdue') }}</span>
                </div>
            </div>
        </header>

        <!-- Ett fel, också 429, blir en kort rad i rutan och ingen notis. -->
        <p v-if="failed" data-item-preview-failed class="text-meta text-danger">
            {{ t('item.preview.error') }}
        </p>

        <!-- Fram till svaret: skelettrader, osynliga för skärmläsaren. -->
        <div v-else-if="loading" data-item-preview-skeleton aria-hidden="true" class="flex flex-col gap-2">
            <span class="h-4 w-3/4 animate-pulse rounded bg-surface-muted"></span>
            <span class="h-4 w-full animate-pulse rounded bg-surface-muted"></span>
            <span class="h-4 w-2/3 animate-pulse rounded bg-surface-muted"></span>
        </div>

        <Transition
            v-else
            enter-active-class="transition-opacity duration-150 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
        >
            <div class="flex flex-col gap-3">
                <!-- Uppgifterna: antalen per grupp, högst två rader och omfånget. -->
                <section data-item-preview-tasks class="flex flex-col gap-1">
                    <template v-if="hasTasks">
                        <Link
                            :href="`${itemHref}?tab=schedules`"
                            :tabindex="interactive ? undefined : -1"
                            class="flex flex-wrap gap-x-3 gap-y-1 text-meta"
                        >
                            <span
                                v-for="group in groupCounts"
                                :key="group.key"
                                :class="group.overdue ? 'font-medium text-danger' : 'text-ink-muted'"
                            >{{ group.label }} {{ group.count }}</span>
                        </Link>

                        <ul v-if="taskRows.length > 0" class="flex flex-col gap-1">
                            <li v-for="row in taskRows" :key="row.key" class="text-meta">
                                <span :class="row.overdue ? 'text-danger' : 'text-ink'">{{ row.title }}</span>
                                <span v-if="row.date !== null && row.date.text !== null" class="text-ink-muted">
                                    · {{ row.date.text }}
                                </span>
                                <span v-if="row.item !== null" class="block truncate text-ink-subtle">{{ row.item.name }}</span>
                            </li>
                        </ul>

                        <p class="text-meta text-ink-subtle">{{ t('item.preview.tasks_scope') }}</p>
                    </template>

                    <p v-else class="text-meta text-ink-muted">{{ t('item.preview.no_tasks') }}</p>
                </section>

                <!-- Fälten: etikett och värde, texten avkortad. Ett textvärde
                     med en länk ritas av LinkedText.vue (ADR-0120 § 4). -->
                <section v-if="fieldRows.length > 0" data-item-preview-fields class="flex flex-col gap-1">
                    <div v-for="row in fieldRows" :key="row.key" class="flex min-w-0 gap-2 text-meta">
                        <span class="shrink-0 text-ink-muted">{{ row.label }}</span>
                        <span v-if="row.linked" class="min-w-0 truncate text-ink"><LinkedText
                            :text="row.value"
                            :links="row.links"
                            class="[&_a]:text-accent [&_a]:underline [&_a]:[overflow-wrap:anywhere] [&_a]:break-all"
                        /></span>
                        <span v-else class="min-w-0 truncate text-ink">{{ row.value }}</span>
                    </div>
                </section>

                <!-- Raden med antal och aktivitet. -->
                <footer class="flex flex-wrap items-center gap-x-3 gap-y-1 border-t border-border pt-2 text-meta">
                    <Link
                        v-if="attachments > 0"
                        :href="`${itemHref}?tab=attachments`"
                        :tabindex="interactive ? undefined : -1"
                        class="text-accent hover:underline"
                    >{{ attachmentsLabel }}</Link>

                    <Link
                        v-if="financeCount > 0"
                        :href="`${itemHref}?tab=costs`"
                        :tabindex="interactive ? undefined : -1"
                        class="text-accent hover:underline"
                    >
                        <span>{{ transactionsLabel }}</span>
                        <span v-for="total in financeTotals" :key="total.currency" class="ml-2 text-ink-muted">
                            {{ t('item.cost.total_expenses') }} {{ formatAmount(total.expenses, total.currency) }}
                            · {{ t('item.cost.total_income') }} {{ formatAmount(total.income, total.currency) }}
                        </span>
                    </Link>

                    <Link
                        v-if="activity !== null"
                        :href="`${itemHref}?tab=history`"
                        :tabindex="interactive ? undefined : -1"
                        class="min-w-0 text-accent hover:underline"
                    >
                        <span class="truncate">{{ activitySentence }}</span>
                        <time :datetime="activity.created_at" class="text-ink-muted"> · {{ activityDate }}</time>
                    </Link>

                    <span v-else class="text-ink-muted">{{ updatedText }}</span>
                </footer>
            </div>
        </Transition>

        <!--
            Det interaktiva lägets två åtgärder (ADR-0110 § 11): *Open item*
            är itemets sida och *Centre here* nodens befintliga adress. De
            ritas bara i läget — vid hovring leder namn- och tabblänkarna
            redan dit de ska, och rutan ska inte ta fokus.
        -->
        <div
            v-if="interactive"
            data-item-preview-actions
            class="flex flex-wrap items-center gap-2 border-t border-border pt-2"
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
    </div>
</template>
