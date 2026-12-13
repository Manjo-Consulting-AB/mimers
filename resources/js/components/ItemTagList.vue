<script setup>
/*
 * Itemets taggar som färgprickar med namn — se issue 57a § Beslut 8.
 *
 * Delad mellan listan och detaljvyn: taggen ritas likadant på båda, och två
 * avskrifter av samma prick glider isär. Formen är TagRow:s prick — en
 * omålad prick när `color` är null, ingen påhittad standardfärg (issue 56a
 * § Beslut 8).
 *
 * Sorteringen är serverns: ItemResource sorterar `tags` på namn. Ingen
 * sortering här — två sorteringar av samma lista glider isär.
 *
 * Egen komponent och inte en v-for i varje sida, av samma skäl som TagRow:
 * ytan är densamma på två ställen och bara en av dem kan vara förlagan.
 *
 * Med `clickable` är taggen en knapp som sänder `select` med sin ULID (ADR-0124
 * § 9, raderna i Finances). En lista med ULID:n gör bara de taggarna till
 * knappar. Utan den ritas listan som förut.
 */
const props = defineProps({
    tags: { type: Array, required: true },
    clickable: { type: [Boolean, Array], default: false },
});

defineEmits(['select']);

const isClickable = (ulid) => (
    Array.isArray(props.clickable) ? props.clickable.includes(ulid) : props.clickable
);
</script>

<template>
    <ul v-if="tags.length > 0" class="flex flex-wrap items-center gap-2">
        <li
            v-for="tag in tags"
            :key="tag.ulid"
            class="flex items-center gap-1 rounded bg-slate-100 px-2 py-0.5 text-xs text-slate-700"
        >
            <button
                v-if="isClickable(tag.ulid)"
                type="button"
                class="inline-flex min-h-11 min-w-11 items-center gap-1 hover:underline"
                @click="$emit('select', tag.ulid)"
            >
                <span
                    aria-hidden="true"
                    class="inline-block h-3 w-3 shrink-0 rounded-full border border-slate-500"
                    :style="tag.color ? { backgroundColor: tag.color } : null"
                />
                <span>{{ tag.name }}</span>
            </button>
            <template v-else>
                <span
                    aria-hidden="true"
                    class="inline-block h-3 w-3 shrink-0 rounded-full border border-slate-500"
                    :style="tag.color ? { backgroundColor: tag.color } : null"
                />
                <span>{{ tag.name }}</span>
            </template>
        </li>
    </ul>
</template>
