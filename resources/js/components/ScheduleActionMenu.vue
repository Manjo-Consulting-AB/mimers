<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import UiIcon from './UiIcon.vue';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Uppgiftens *More*-meny, se issue 612 (M123) och issue 2324. Navigeringen
 * (*Back*, *Edit*, *Back to the task*) står kvar som knappar i
 * ScheduleActions.vue; de handlingar som ÄNDRAR uppgiften ligger här, sist i
 * samma rad.
 *
 * Villkoren är de knapparna hade på raden, oförändrade:
 *
 * - *Pause* / *Resume* när `can.update`.
 * - *Move…* när `can.delete` — en flytt tar bort något från källan.
 * - *Back to Inbox* när `can.delete` och uppgiften inte redan ligger i
 *   inboxen. Rutten hade annars svarat 422 `schedule.already_in_inbox`
 *   ([[ADR-0054 Inboxen]] § 6).
 * - *Delete* när `can.delete`.
 *
 * Ritas ingen rad — användaren har varken `can.update` eller `can.delete` —
 * ritas ingen *More*-knapp alls (samma regel som ItemActionMenu.vue).
 *
 * **Beteendet är ItemActionMenus.** *More*-knappen är menyns utlösare, menyn
 * bär `role="menu"` och raderna `role="menuitem"`, Escape stänger och lämnar
 * fokus på knappen, pil upp och ned flyttar mellan raderna, ett klick utanför
 * stänger och ett val stänger menyn.
 *
 * **Varje rad lämnar över till anroparen** med *More*-knappen som `trigger`
 * och stänger menyn först. Raden försvinner när menyn stängs, och fokus ska
 * tillbaka till något som finns kvar. *Move…* och dialogen vid osparade
 * ändringar tar över fokus själva. *Pause*, *Back to Inbox* och *Delete* har
 * ingen mottagare som gör det — även en avbruten `window.confirm` lämnar
 * annars fokus på `<body>` — så för dem stannar fokus på *More*-knappen.
 *
 * **Menyn förankras till höger.** *More*-knappen står sist i en rad som inte
 * bryts, direkt efter navigeringen. `right-0` lägger menyns högerkant vid
 * knappens, och eftersom raden ryms inom 375 px i båda lägena — `show` (Back,
 * Edit, More) och `edit` (Back, Back to the task, More) — sträcker sig menyns
 * 16 rem åt vänster utan att gå ut över skärmen. Ett ensamt `left-0` hade
 * spillt över åt höger i `edit`.
 */
defineProps({
    /* Sant med `can.update`: raden *Pause* / *Resume*. */
    canUpdate: { type: Boolean, default: false },
    /* Sant med `can.delete`: *Move…*, *Back to Inbox* och *Delete*. */
    canDelete: { type: Boolean, default: false },
    /* Sant när uppgiften redan ligger i inboxen: ingen *Back to Inbox*. */
    containerIsInbox: { type: Boolean, default: false },
    /* Schemats `is_active`, för etiketten *Pause* / *Resume*. */
    isActive: { type: Boolean, required: true },
    /* Vänteläget: raderna stängs under tiden servern svarar. */
    pending: { type: Boolean, default: false },
});

const emit = defineEmits(['toggle', 'move', 'inbox', 'destroy']);

const { t } = useTranslations();

const open = ref(false);
const root = ref(null);
const toggle = ref(null);
const menu = ref(null);

async function openMenu() {
    open.value = true;

    await nextTick();

    menu.value?.querySelector('[role="menuitem"]')?.focus();
}

function close(returnFocus = true) {
    if (! open.value) {
        return;
    }

    open.value = false;

    if (returnFocus) {
        toggle.value?.focus();
    }
}

function onToggle() {
    if (open.value) {
        close();

        return;
    }

    openMenu();
}

function onKeydown(event) {
    if (event.key === 'Escape' && open.value) {
        event.stopPropagation();
        close();

        return;
    }

    if (! open.value || (event.key !== 'ArrowDown' && event.key !== 'ArrowUp')) {
        return;
    }

    const rows = Array.from(menu.value?.querySelectorAll('[role="menuitem"]') ?? []);
    const at = rows.indexOf(document.activeElement);
    const step = event.key === 'ArrowDown' ? 1 : -1;

    event.preventDefault();
    rows[(at + step + rows.length) % rows.length]?.focus();
}

function onOutside(event) {
    if (open.value && root.value && ! root.value.contains(event.target)) {
        close(false);
    }
}

/*
 * Ett val stänger menyn och lämnar *More*-knappen vidare som trigger. *Move…*
 * och dialogen tar sedan över fokus. *Pause*, *Back to Inbox* och *Delete*
 * har ingen mottagare som gör det, så de lämnar fokus på *More*-knappen —
 * annars faller det till `<body>` när menyns rad försvinner.
 */
function pause() {
    const trigger = toggle.value;

    close(false);
    trigger?.focus();
    emit('toggle', trigger);
}

function move() {
    const trigger = toggle.value;

    close(false);
    emit('move', trigger);
}

function inbox() {
    const trigger = toggle.value;

    close(false);
    trigger?.focus();
    emit('inbox', trigger);
}

function destroy() {
    const trigger = toggle.value;

    close(false);
    trigger?.focus();
    emit('destroy', trigger);
}

onMounted(() => document.addEventListener('click', onOutside));
onBeforeUnmount(() => document.removeEventListener('click', onOutside));
</script>

<template>
    <div v-if="canUpdate || canDelete" ref="root" class="relative shrink-0" @keydown="onKeydown">
        <button
            ref="toggle"
            type="button"
            aria-haspopup="menu"
            :aria-expanded="open ? 'true' : 'false'"
            class="inline-flex min-h-11 items-center justify-center rounded-control font-medium outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2 disabled:opacity-50 border border-border bg-surface text-ink hover:bg-surface-sunken px-4 text-body gap-1"
            @click="onToggle"
        >
            {{ t('item.schedule.more') }}
            <UiIcon name="chevron-down" :size="16" class="h-4 w-4" />
        </button>

        <div
            v-if="open"
            ref="menu"
            role="menu"
            :aria-label="t('item.schedule.actions_menu')"
            class="absolute right-0 z-10 mt-2 flex w-64 flex-col rounded-card border border-border bg-surface p-1"
        >
            <button
                v-if="canUpdate"
                type="button"
                role="menuitem"
                :disabled="pending"
                class="flex min-h-11 items-center rounded-control px-3 text-left text-body text-ink outline-none hover:bg-surface-sunken focus-visible:ring-2 focus-visible:ring-focus disabled:text-ink-muted"
                @click="pause"
            >
                {{ pending ? t('common.pending.default') : (isActive ? t('item.schedule.pause') : t('item.schedule.resume')) }}
            </button>

            <button
                v-if="canDelete"
                type="button"
                role="menuitem"
                :disabled="pending"
                class="flex min-h-11 items-center rounded-control px-3 text-left text-body text-ink outline-none hover:bg-surface-sunken focus-visible:ring-2 focus-visible:ring-focus disabled:text-ink-muted"
                @click="move"
            >
                {{ t('item.schedule.move') }}
            </button>

            <!-- *Back to Inbox* ritas inte för en uppgift som REDAN ligger i
                 inboxen (`containerIsInbox`): rutten hade svarat 422
                 `schedule.already_in_inbox` (ADR-0054 § 6). -->
            <button
                v-if="canDelete && ! containerIsInbox"
                type="button"
                role="menuitem"
                :disabled="pending"
                class="flex min-h-11 items-center rounded-control px-3 text-left text-body text-ink outline-none hover:bg-surface-sunken focus-visible:ring-2 focus-visible:ring-focus disabled:text-ink-muted"
                @click="inbox"
            >
                {{ t('todo.back_to_inbox') }}
            </button>

            <button
                v-if="canDelete"
                type="button"
                role="menuitem"
                :disabled="pending"
                class="flex min-h-11 items-center rounded-control px-3 text-left text-body text-danger outline-none hover:bg-surface-sunken focus-visible:ring-2 focus-visible:ring-focus disabled:text-ink-muted"
                @click="destroy"
            >
                {{ pending ? t('common.pending.default') : t('item.schedule.destroy') }}
            </button>
        </div>
    </div>
</template>
