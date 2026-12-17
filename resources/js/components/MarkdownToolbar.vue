<script setup>
import { nextTick, ref } from 'vue';
import UiIcon from './UiIcon.vue';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Verktygsraden ovanför anteckningsfältet — M167 · issue 2483 ·
 * [[ADR-0127 Anteckningens verktyg]] § 2.
 *
 * Raden ritar bara knapparna; logiken bor i
 * resources/js/composables/useMarkdownToolbar.js och kommer in som `actions`.
 *
 * **Knappen stjäl inte fokus** (krav 1): `@mousedown.prevent` hindrar att
 * fältet tappar fokus, så att `onBlur` inte lämnar redigeringsläget.
 *
 * **Tangentbordet:** raden är en `role="toolbar"` med en knapp i tabbordningen
 * åt gången (`tabindex="0"`), och vänster- och högerpil flyttar mellan
 * knapparna. På mobil scrollar raden i sidled.
 */
const props = defineProps({
    /* Det `useMarkdownToolbar` returnerar. */
    actions: { type: Object, required: true },
});

const { t } = useTranslations();

const mac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/i.test(navigator.platform ?? '');

const buttons = [
    { action: 'bold', icon: 'format-bold', label: 'bold', shortcut: 'B' },
    { action: 'italic', icon: 'format-italic', label: 'italic', shortcut: 'I' },
    { action: 'strikethrough', icon: 'format-strikethrough', label: 'strikethrough' },
    { action: 'heading', icon: 'format-heading', label: 'heading' },
    { action: 'bulletList', icon: 'format-list', label: 'bullet_list' },
    { action: 'numberedList', icon: 'format-list-ordered', label: 'numbered_list' },
    { action: 'checklist', icon: 'format-checklist', label: 'checklist' },
    { action: 'link', icon: 'format-link', label: 'link', shortcut: 'K' },
    { action: 'itemLink', icon: 'format-item-link', label: 'item_link' },
];

const active = ref(0);
const refs = ref([]);

function name(button) {
    return t(`item.notes.toolbar.${button.label}`);
}

function title(button) {
    const text = name(button);

    return button.shortcut === undefined ? text : `${text} (${mac ? '⌘' : 'Ctrl+'}${button.shortcut})`;
}

async function move(index) {
    active.value = (index + buttons.length) % buttons.length;

    await nextTick();
    refs.value[active.value]?.focus();
}

function onKeydown(event) {
    if (event.key === 'ArrowRight') {
        event.preventDefault();
        move(active.value + 1);
    } else if (event.key === 'ArrowLeft') {
        event.preventDefault();
        move(active.value - 1);
    }
}
</script>

<template>
    <div
        role="toolbar"
        :aria-label="t('item.notes.toolbar.label')"
        class="mb-2 flex gap-1 overflow-x-auto"
        @keydown="onKeydown"
    >
        <button
            v-for="(button, index) in buttons"
            :key="button.action"
            :ref="(element) => (refs[index] = element)"
            type="button"
            :tabindex="index === active ? 0 : -1"
            :aria-label="name(button)"
            :title="title(button)"
            class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-control text-ink-muted hover:bg-surface-sunken hover:text-ink focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2 focus-visible:outline-none"
            @mousedown.prevent
            @focus="active = index"
            @click="props.actions[button.action]()"
        >
            <UiIcon :name="button.icon" :size="20" />
        </button>
    </div>
</template>
