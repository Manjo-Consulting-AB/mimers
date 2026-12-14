<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import UiIcon from './UiIcon.vue';

/*
 * En hjälptext bakom ett i, se issue 2397 och [[ADR-0124 Taggar på
 * transaktioner]] § Tillägg 2026-12-14.
 *
 * **Inga egna strängar.** `label` är knappens tillgängliga namn och `text` är
 * hjälptexten, båda redan översatta av den som ritar ikonen.
 *
 * **Texten finns alltid i DOM:en** och döljs med en klass, så att ett fälts
 * `aria-describedby` mot `id` gäller också när rutan är stängd.
 *
 * **Hovringen räknar bara en mus.** Ett tryck på en pekskärm skickar också
 * `pointerenter`, och då hade rutan öppnats och stängts av samma tryck.
 * Klicket växlar i stället ett fastlåst läge.
 *
 * **Tryckytan är 44 px** genom pseudoelementet (16 px ikon och 14 px runt om),
 * utan att rubrikraden blir högre.
 */
defineProps({
    id: { type: String, required: true },
    label: { type: String, required: true },
    text: { type: String, required: true },
});

const root = ref(null);
const hovered = ref(false);
const pinned = ref(false);

const visible = computed(() => hovered.value || pinned.value);

function hover(event, value) {
    if (event.pointerType === 'mouse') {
        hovered.value = value;
    }
}

function close() {
    hovered.value = false;
    pinned.value = false;
}

/* Det andra klicket stänger även när musen står kvar över ikonen. */
function toggle() {
    if (pinned.value) {
        close();
    } else {
        pinned.value = true;
    }
}

function onDocumentClick(event) {
    if (root.value && ! root.value.contains(event.target)) {
        close();
    }
}

function onDocumentKeydown(event) {
    if (event.key === 'Escape') {
        close();
    }
}

onMounted(() => {
    document.addEventListener('click', onDocumentClick);
    document.addEventListener('keydown', onDocumentKeydown);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', onDocumentClick);
    document.removeEventListener('keydown', onDocumentKeydown);
});
</script>

<template>
    <span ref="root" class="relative inline-flex">
        <button
            type="button"
            class="relative inline-flex text-ink-muted before:absolute before:-inset-3.5"
            :aria-label="label"
            :aria-expanded="visible"
            :aria-controls="id"
            @pointerenter="hover($event, true)"
            @pointerleave="hover($event, false)"
            @click="toggle"
        >
            <UiIcon name="info" :size="16" />
        </button>

        <span
            :id="id"
            role="tooltip"
            class="absolute left-0 top-full z-10 mt-2 w-64 rounded-card border border-border bg-surface p-3 text-meta font-normal text-ink-muted shadow-sm"
            :class="{ hidden: ! visible }"
        >
            {{ text }}
        </span>
    </span>
</template>
