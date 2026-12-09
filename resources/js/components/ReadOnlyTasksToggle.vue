<script setup>
import { useForm } from '@inertiajs/vue3';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Växeln för läsbara uppgifter i dashboardens uppgiftspanel, se issue 2207 och
 * [[ADR-0052 Uppgifternas listor och uppgifter utan datum]]
 * § Uppföljning 2026-12-08 — dashboardens uppgiftspanel.
 *
 * **Bara dashboardens panel ritar den.** `/tasks` och containerns ytor läser
 * inte den här växeln; urvalet där är ett annat beslut (§ 1). Komponenten bor
 * därför här och delas inte med todo-vyn, till skillnad från
 * resources/js/components/UpcomingTasksToggle.vue.
 *
 * **Läget kommer från servern och aldrig från klienten.** `enabled` är
 * `user.show_read_only_tasks`, och komponenten håller inget eget tillstånd:
 * den postar det motsatta värdet till `PUT /settings/tasks`, och rutten
 * svarar `back()` — panelen ritas om ur det sparade värdet. Ett `ref` här hade
 * varit en tredje plats som vet vad användaren valt, och den hade glidit
 * isär från databasen vid ett misslyckat anrop (samma linje som
 * UpcomingTasksToggle).
 *
 * **`role="switch"` med `aria-checked`**: en knapp med `aria-pressed` hade
 * lästs som "nedtryckt", inte som "på"; en switch är kontrollen som beskriver
 * ett tillstånd, och `aria-checked` är det tillståndet skärmläsaren läser.
 * Etiketten ligger i knappen och blir därför dess namn. Färgen är aldrig den
 * enda bäraren — fokusringen är `--color-focus` och får aldrig tas bort.
 */
const props = defineProps({
    /* Sparat läge: visar panelen även rader hon inte kan bocka av? */
    enabled: { type: Boolean, required: true },
});

const { t } = useTranslations();

const form = useForm({ show_read_only_tasks: props.enabled });

/*
 * Växlingen postar det MOTSATTA av det sparade läget, aldrig
 * `form.show_read_only_tasks`: proppen är serverns svar och därför den enda
 * källan till vad nästa värde är.
 */
function toggle() {
    form.show_read_only_tasks = ! props.enabled;

    form.put('/settings/tasks', { preserveScroll: true });
}
</script>

<template>
    <button
        type="button"
        role="switch"
        :aria-checked="props.enabled ? 'true' : 'false'"
        :disabled="form.processing"
        class="inline-flex min-h-11 items-center gap-2 text-meta text-ink-muted outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2 disabled:opacity-50"
        @click="toggle"
    >
        <span
            aria-hidden="true"
            class="relative inline-flex h-5 w-9 shrink-0 items-center rounded-full transition-colors"
            :class="props.enabled ? 'bg-accent' : 'bg-border'"
        >
            <span
                class="inline-block size-3.5 rounded-full bg-surface transition-transform"
                :class="props.enabled ? 'translate-x-[1.25rem]' : 'translate-x-1'"
            />
        </span>

        <span>{{ t('dashboard.tasks.read_only_toggle') }}</span>
    </button>
</template>
