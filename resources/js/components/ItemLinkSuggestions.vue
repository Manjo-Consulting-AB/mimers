<script setup>
import { useTranslations } from '../composables/useTranslations.js';
import { highlightSegments } from './itemLinkHighlight.js';

/*
 * Listan som öppnas av `[[` i anteckningens textfält — M127 · issue 627 ·
 * [[ADR-0117 Länkar mellan items i anteckningen]] § 7.
 *
 * **Komponenten ritar bara.** Textfältet äger texten, markören, tangentbordet
 * och frågan till `GET /items/lookup` — se resources/js/components/
 * ItemNotes.vue. Här finns listan, raderna och det tomma svaret, så att
 * ItemNotes inte växer med ännu en yta. Anroparen placerar komponenten i en
 * `relative`-förälder: listan lägger sig under fältet och ska inte knuffa ned
 * raden som står under det.
 *
 * **Raden bär itemets namn och containerns namn, det senare dämpat.** Raden är
 * minst 44 px hög (GenomgangTest), och listan rullar bara i höjdled — en rad
 * som skrollar i sidled är en rad som inte går att läsa på en telefon.
 *
 * **`z-30`, ett steg över mobilens bottenrad** (#2155). Raden är `z-20` och
 * står senare i dokumentet, så på samma värde ritas den över listans sista
 * träffar när anteckningen ligger nära sidans slut.
 *
 * **Ett klick väljer.** `mousedown.prevent` hindrar fältet från att tappa
 * fokus innan klicket hinner fram, annars stänger `blur` listan först.
 */
const props = defineProps({
    /* Träffarna ur `GET /items/lookup`, högst åtta. */
    items: { type: Array, required: true },
    /* Raden pilarna har flyttat markeringen till. */
    activeIndex: { type: Number, default: 0 },
    /*
     * Sökordet listan frågade med, eller tomt när listan just öppnats. Raden
     * ritar träffen i namnet i fetstil ur det, och en tom lista väljer
     * uppmaning efter det ([[ADR-0122 Relevans i sökningen]] § 5).
     */
    term: { type: String, default: '' },
});

const emit = defineEmits(['select', 'activate']);

const { t } = useTranslations();
</script>

<template>
    <ul
        class="absolute inset-x-0 top-full z-30 mt-1 max-h-80 overflow-y-auto rounded-control border border-border bg-surface py-1 shadow-lg"
        role="listbox"
        :aria-label="t('item.notes.link.list')"
    >
        <li v-if="props.items.length === 0" class="px-3 py-2 text-meta text-ink-muted" role="presentation">
            {{ props.term.trim() === '' ? t('item.notes.link.hint') : t('item.notes.link.empty') }}
        </li>

        <li v-for="(item, index) in props.items" :key="item.ulid" role="presentation">
            <button
                type="button"
                role="option"
                :aria-selected="index === props.activeIndex"
                class="flex min-h-11 w-full items-center justify-between gap-3 px-3 py-2 text-left text-body text-ink"
                :class="index === props.activeIndex ? 'bg-surface-sunken' : ''"
                @mousedown.prevent
                @mouseenter="emit('activate', index)"
                @click="emit('select', item)"
            >
                <span class="min-w-0 truncate">
                    <template v-for="(segment, segmentIndex) in highlightSegments(item.name, props.term)" :key="segmentIndex">
                        <strong v-if="segment.match" class="font-semibold">{{ segment.text }}</strong>
                        <template v-else>{{ segment.text }}</template>
                    </template>
                </span>
                <span class="shrink-0 text-meta text-ink-muted">{{ item.container.name }}</span>
            </button>
        </li>
    </ul>
</template>
