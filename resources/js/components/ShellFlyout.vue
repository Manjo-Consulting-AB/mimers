<script setup>
import { onBeforeUnmount, onMounted, ref, useId } from 'vue';
import UiIcon from './UiIcon.vue';

/*
 * En knapp i den ihopfällda sidopanelen som öppnar en flytande yta direkt
 * till höger om ikonraden, se M180 · [[ADR-0130 Sidopanelen fälls ihop]]
 * § Utformat av Claude.
 *
 * Ytan är ett mönster för en utfällbar yta, inte en meny: ingen menyroll
 * och ingen fokusfälla. Escape skickar `close` och lämnar fokus på knappen, ett
 * klick utanför rotens element skickar `close`. Hanteraren sitter på rotens
 * `@keydown` (inte tangentmodifieraren för Escape, som GenomgangTest förbjuder), samma mönster
 * som NotificationBell. `AppLayout` äger vilken yta som är öppen.
 */
const props = defineProps({
    icon: { type: String, required: true },
    label: { type: String, required: true },
    active: { type: Boolean, default: false },
    open: { type: Boolean, default: false },
});

const emit = defineEmits(['toggle', 'close']);

const surfaceId = useId();
const root = ref(null);
const button = ref(null);

function onKeydown(event) {
    if (event.key !== 'Escape' || !props.open) {
        return;
    }

    emit('close');
    button.value?.focus();
    event.preventDefault();
    event.stopPropagation();
}

function onDocumentClick(event) {
    if (props.open && root.value && !root.value.contains(event.target)) {
        emit('close');
    }
}

onMounted(() => document.addEventListener('click', onDocumentClick));
onBeforeUnmount(() => document.removeEventListener('click', onDocumentClick));
</script>

<template>
    <div ref="root" @keydown="onKeydown">
        <button
            ref="button"
            type="button"
            :aria-expanded="open ? 'true' : 'false'"
            :aria-controls="surfaceId"
            :title="label"
            class="inline-flex min-h-11 w-full min-w-11 items-center justify-center rounded-control text-sm outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
            :class="active ? 'bg-shell-active text-white' : 'hover:bg-shell-active/50'"
            @click="emit('toggle')"
        >
            <UiIcon :name="icon" class="shrink-0" />
            <span class="sr-only">{{ label }}</span>
        </button>

        <aside
            v-if="open"
            :id="surfaceId"
            :aria-label="label"
            class="shell-tone bg-shell fixed inset-y-0 left-16 z-40 w-64 overflow-y-auto px-4 py-4 shadow-lg"
        >
            <slot />
        </aside>
    </div>
</template>
