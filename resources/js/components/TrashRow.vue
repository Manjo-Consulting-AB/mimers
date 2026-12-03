<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { formatDate } from './accessPresentation.js';
import { remainingLabel, subcategoryLabel } from './trashPresentation.js';
import { useFormat } from '../composables/useFormat.js';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * En rad i papperskorgen, se issue 62a § Beslut 4, 6 och 9 och issue 62b
 * § Beslut 7.
 *
 * **Samma komponent för båda listorna.** 62a ritade innehållet i en container,
 * 62b de raderade containerna; formen är den samma — vad raden är, sitt
 * sammanhang, båda tiderna och en återställningsknapp — och 20c § Beslut 3
 * säger uttryckligen att en klient som ritar papperskorgen ska kunna använda
 * en och samma komponent. Raden får därför sitt mål ur `entry.type`, som är
 * det fält som skiljer de två listorna åt: en raderad container löses inte upp av
 * ruttbindningen och återställs på toppnivå med bara `ulid` i kroppen (62b
 * § Beslut 1), medan innehållet postas till containerns egen rutt med `type` och
 * `ulid` (fyra typer delar en lista, issue 20a § Beslut 1). Innehållsraden
 * behöver containern för sitt mål och får den som `containerUlid`; containerraden har
 * den i `entry.ulid` och behöver ingen.
 *
 * **Raden visar BÅDA tiderna** (62a § Beslut 4): när innehållet raderades och
 * hur länge det finns kvar. `expires_at` kommer ur `TrashEntryResource` — den
 * återstående tiden räknas alltså inte här, den formuleras här.
 *
 * **Vad raden är och vad den hör till.** `entry.label` är namnet
 * användaren känner igen saken på (itemets namn, filnamnet, kategorins namn,
 * taggens namn, containerns namn), `entry.context` är bilagans item eller
 * underkategorins förälder — utan den är "faktura.pdf" i en lista med tjugo
 * poster obrukbart. Båda kommer färdiga ur resursen; vyn hittar inte på
 * något. Etiketten slås upp ur `lang/`.
 *
 * **Återställningsknappen ritas ur `canRestore`**, som kontrollern räknar med
 * samma grind som rutten prövar. Flaggan är presentation: `POST`
 * auktoriserar ändå, och den som postar förbi vyn får 403.
 *
 * **`subcategoryCount` är underträdet som följde med raden** (issue 150). En
 * kategori raderas med hela sitt underträd och listas som EN rad — den
 * översta — så talet är det enda som skiljer en ensam kategori från en gren
 * på fyra. Det kommer ur `subcategoryCounts`-proppen BREDVID raderna, av
 * samma skäl som `canRestore`: `TrashEntryResource` är delad med `/api` och
 * får inget fält bara webben behöver. Noll ger ingen rad — se
 * resources/js/components/trashPresentation.js.
 *
 * Ingen bekräftelseruta: återställningen är den ogörliga handlingens
 * motsats — den lägger tillbaka något, och den går att ångra med en ny
 * radering.
 */
const props = defineProps({
    entry: { type: Object, required: true },
    containerUlid: { type: String, default: null },
    canRestore: { type: Boolean, default: false },
    subcategoryCount: { type: Number, default: 0 },
});

const restoreTarget = computed(() => props.entry.type === 'container'
    ? { href: '/trash/containers/restore', data: { ulid: props.entry.ulid } }
    : {
        href: `/containers/${props.containerUlid}/trash/restore`,
        data: { type: props.entry.type, ulid: props.entry.ulid },
    });

const { t } = useTranslations();
const { formatLocale } = useFormat();
</script>

<template>
    <li class="flex flex-col gap-1 rounded border border-slate-300 bg-white px-4 py-2 text-sm">
        <span class="font-medium text-slate-800">
            {{ entry.label }}
            <span class="font-normal text-slate-600">{{ t(`trash.type.${entry.type}`) }}</span>
        </span>

        <span v-if="entry.context" class="text-slate-700">{{ entry.context }}</span>

        <span class="text-xs text-slate-600">
            {{ t('trash.deleted_at', { date: formatDate(entry.deleted_at, formatLocale) }) }}
        </span>

        <span class="text-xs text-slate-600">{{ remainingLabel(t, entry.expires_at) }}</span>

        <span v-if="subcategoryLabel(t, subcategoryCount)" class="text-xs text-slate-600">
            {{ subcategoryLabel(t, subcategoryCount) }}
        </span>

        <Link
            v-if="canRestore"
            :href="restoreTarget.href"
            method="post"
            :data="restoreTarget.data"
            as="button"
            preserve-scroll
            class="inline-flex min-h-11 items-center self-start text-sm text-blue-700 underline"
        >
            {{ t('trash.restore') }}
        </Link>
    </li>
</template>
