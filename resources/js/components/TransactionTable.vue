<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import ItemTagList from './ItemTagList.vue';
import LinkedText from './LinkedText.vue';
import { attachmentKindIcon } from './attachmentPresentation.js';
import { formatDateOnly } from './itemPresentation.js';
import { useFormat } from '../composables/useFormat.js';
import UiIcon from './UiIcon.vue';
import { useTranslations } from '../composables/useTranslations.js';

/*
 * Kostnadstabellen, se issue 175 · [[ADR-0050 Desktopdesignen]] § 9 och
 * `docs/Design/kostnader.png`.
 *
 * **Tabellen är den fria delen, och den räknar ingenting.** Raderna kommer
 * färdiga ur App\Actions\Transaction\ListContainerCosts — nyast först, tjugofem per
 * sida, redan avgränsade till containern och till användarens omfång — och
 * den här filen sorterar dem inte, filtrerar dem inte och summerar dem inte.
 * En sortering här hade varit en andra sanning om vad "nyast först" betyder,
 * och den hade glidit isär från sidnumreringen: servern räknar sidor över
 * hela mängden, vyn ser bara en av dem.
 *
 * **Itemet är en länk till itemets kostnadsflik** (issue 168). Adressen
 * kräver båda ULID:na — container och item — och `?tab=costs` är flikens egen
 * parameter i itemvyn. Bildens *Senaste kostnader* är de första raderna i den
 * här tabellen och får ingen egen panel (Beslut 1).
 *
 * **Beloppet formateras av `formatAmount` ur useFormat.js**, samma funktion
 * som donuten och dashboardens bricka ritar sina tal med (issue 168 §
 * Beslut 3): servern skickar heltalet i minsta valutaenhet
 * ([[ADR-0016 Kostnadsregistrering]] § Konsekvenser) och avrundningen sker
 * först här, så samma summa inte kan se olika ut på två ytor. Datumet går
 * genom `formatDateOnly` ur itemPresentation.js, som bygger dagen i LOKAL tid
 * och aldrig via `new Date("2026-10-01")` — en DATE-kolumn har ingen tidszon
 * att flytta (issue 13a § Beslut 5).
 *
 * **Kolumnrubrikerna är `<th scope="col" role="columnheader">`** och inte bara fet text: en
 * skärmläsare läser då cellen som "Supplier, Erlandsons Brygga" i stället för
 * att läsa tolv namn i rad. Tabellen är den enda ytan i produkten som har
 * rubriker av det slaget, och det är därför `scope` står där.
 *
 * **Ingen sträng i JavaScript** (issue 52 · [[ADR-0013 Språk och i18n]]): de
 * fem rubrikerna kommer ur `container.costs.*`, och leverantören och
 * beskrivningen skrivs ut ordagrant — de är användarens egna ord och slås
 * aldrig upp i en katalog.
 */
const props = defineProps({
    /*
     * En sida rader ur App\Actions\Transaction\ListContainerCosts:
     * `{ulid, incurred_on, description, supplier, amount, currency,
     * item: {ulid, name}, attachments: [{ulid, filename, kind}]}`.
     * `supplier` är nullbar och ritas då inte alls, och `attachments` är de
     * levande bilagorna — en tom lista ritar ingenting (issue 573).
     * `description` är nullbar sedan issue 605 — en rad utan beskrivning
     * ritar ingen text i cellen (issue 606). `item_links` är kartan över
     * beskrivningens länkar som läsaren får öppna (M134 · issue 651 ·
     * [[ADR-0120 Länkar mellan items i fler fält]] § 4).
     */
    rows: { type: Array, required: true },
    /*
     * Containerns ULID — itemets adress kräver båda leden. Saknas den (sidan
     * över flera containrar, issue 1806) bär varje rad sin egen i
     * `row.container.ulid`.
     */
    containerUlid: { type: String, default: null },
    /* Ritar kolumnen *Container* (issue 1806). Containerns egen flik ritar den inte. */
    showContainer: { type: Boolean, default: false },
    /* ULID:en på raden som just skrevs; den får `bg-accent-soft` (issue 1170). */
    highlight: { type: String, default: null },
    /*
     * Radens taggar går att klicka på; klicket sänder `tag` med ULID:en
     * (ADR-0124 § 9). `true` gäller alla, en lista bara de ULID:erna.
     */
    tagsClickable: { type: [Boolean, Array], default: false },
});

defineEmits(['tag']);

const { t } = useTranslations();
const { formatLocale, formatSignedAmount, unitPriceParts } = useFormat();

/* Itemets kostnadsflik: samma två ULID:n och samma `?tab=` som itemvyns egen
   flikrad bygger (issue 168). */
const itemUrl = (row) => `/containers/${row.container?.ulid ?? props.containerUlid}/items/${row.item.ulid}?tab=costs`;

const amount = (row) => formatSignedAmount(row.amount, row.currency, row.kind);

/* *100 × 12,50* under beloppet, när raden har ett antal (issue 1781). */
const unitLine = (row) => {
    const parts = unitPriceParts(row.amount, row.quantity, row.currency);

    return parts === null ? null : t('item.cost.row_unit_price', parts);
};
/*
 * Med kolumnen Container är tabellen bredare. Långa namn får brytas var som
 * helst så att sidan inte rullar i sidled på 375 px (overflow-x är förbjudet).
 * Containerns egen flik (utan showContainer) ritar som förut.
 */
const wrap = computed(() => (props.showContainer ? '[overflow-wrap:anywhere]' : ''));

const date = (row) => formatDateOnly(row.incurred_on, formatLocale.value);

/*
 * Den kopplade bilagans vanliga adress (issue 573 · [[ADR-0109 Bilagor på
 * transaktioner]] § Riktning 12). Tabellen öppnar den i en ny flik och aldrig
 * i visaren: här möts rader ur flera containrar, och visaren hör till itemets
 * egen flik. Rutten prövar `view` på itemet före leveransen (issue 19a).
 */
const fileUrl = (attachment) => `/files/${attachment.ulid}`;
</script>

<template>
    <!--
        Under `md` är varje kostnad en rad (M184): beskrivning och belopp på
        första raden, därunder datum, item, container och leverantör. Samma
        celler med annan `display` och `order`, så innehållet finns en gång i
        DOM och läses upp en gång. Rollerna bär tabellens betydelse när
        webbläsaren släpper den. `overflow-x` används inte.
    -->
    <table role="table" class="mt-4 w-full border-collapse text-left max-md:block">
        <thead role="rowgroup" class="max-md:sr-only">
            <tr role="row" class="border-b border-border">
                <th scope="col" role="columnheader" :class="['py-2 pr-4 text-meta font-medium text-ink-subtle', wrap]">
                    {{ t('container.costs.date') }}
                </th>
                <th scope="col" role="columnheader" :class="['py-2 pr-4 text-meta font-medium text-ink-subtle', wrap]">
                    {{ t('container.costs.description') }}
                </th>
                <th scope="col" role="columnheader" :class="['py-2 pr-4 text-meta font-medium text-ink-subtle', wrap]">
                    {{ t('container.costs.item') }}
                </th>
                <th v-if="showContainer" scope="col" role="columnheader" :class="['py-2 pr-4 text-meta font-medium text-ink-subtle', wrap]">
                    {{ t('finances.container') }}
                </th>
                <th scope="col" role="columnheader" :class="['py-2 pr-4 text-meta font-medium text-ink-subtle', wrap]">
                    {{ t('container.costs.supplier') }}
                </th>
                <th scope="col" role="columnheader" :class="['py-2 text-right text-meta font-medium text-ink-subtle', wrap]">
                    {{ t('container.costs.amount') }}
                </th>
            </tr>
        </thead>

        <tbody role="rowgroup" class="max-md:block">
            <tr
                role="row"
                v-for="row in rows"
                :key="row.ulid"
                :class="['break-inside-avoid border-b border-border max-md:flex max-md:flex-wrap max-md:items-start max-md:gap-x-4 max-md:py-2', highlight !== null && row.ulid === highlight ? 'bg-accent-soft' : '']"
            >
                <td role="cell" :class="['py-1 pr-4 text-body text-ink-muted max-md:order-3 max-md:p-0', wrap]">
                    <time :datetime="row.incurred_on">{{ date(row) }}</time>
                </td>

                <!--
                    Beskrivningen, och under den de kopplade bilagornas
                    filnamn som länkar (issue 573 · [[ADR-0109 Bilagor på
                    transaktioner]] § Riktning 12). Ingen ny kolumn: raden är
                    beskrivningens andra rad, i metans storlek. Länken öppnar
                    filens vanliga adress i en ny flik — samma väg som
                    bilagefliken använder för en fil visaren inte kan visa.
                    En transaktion utan bilagor ser ut som förut.
                -->
                <td role="cell" :class="['py-1 pr-4 text-body text-ink max-md:order-1 max-md:min-w-0 max-md:flex-1 max-md:p-0', wrap]">
                    <!--
                        Beskrivningen är frivillig (issue 606 · [[ADR-0114
                        Format för tal och datum]] § 8): saknas den ritas
                        ingenting i dess ställe — varken motparten, ett streck
                        eller typen. Cellen står kvar, så radens höjd bärs av
                        datumet, itemet och beloppet som förut.
                    -->
                    <!--
                        Beskrivningen ritas i sin helhet med länkarna
                        (M134 · issue 651 · [[ADR-0120 Länkar mellan items i
                        fler fält]] § 4): `item_links` kommer med raden ur
                        ListContainerCosts och `LinkedText.vue` delar texten i
                        segment utan `v-html`.
                    -->
                    <LinkedText
                        v-if="row.description"
                        :text="row.description"
                        :links="row.item_links ?? {}"
                        class="block [&_a]:text-accent [&_a]:underline"
                    />

                    <!-- Transaktionens egna taggar, aldrig itemets (ADR-0124 § 9). -->
                    <ItemTagList :tags="row.tags ?? []" :clickable="tagsClickable" class="mt-1" @select="$emit('tag', $event)" />

                    <span
                        v-if="(row.attachments ?? []).length > 0"
                        class="mt-1 flex flex-wrap items-center gap-x-3"
                    >
                        <a
                            v-for="attachment in row.attachments"
                            :key="attachment.ulid"
                            :href="fileUrl(attachment)"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1 text-meta text-accent hover:underline"
                        >
                            <UiIcon
                                :name="attachmentKindIcon(attachment.kind)"
                                :size="16"
                                class="h-4 w-4 shrink-0"
                            />
                            {{ attachment.filename }}
                        </a>
                    </span>
                </td>

                <!--
                    Itemet är en länk och inte bara ett namn: en kostnad hör
                    till ett item, och den som undrar vad raden gällde ska
                    komma dit den ändras — itemets kostnadsflik (168).
                -->
                <td role="cell" :class="['py-1 pr-4 max-md:order-3 max-md:p-0', wrap]">
                    <Link
                        :href="itemUrl(row)"
                        class="inline-flex min-h-11 items-center text-body text-accent hover:underline"
                    >
                        {{ row.item.name }}
                    </Link>

                    <span v-if="row.item.category" class="block text-meta text-ink-muted">{{ row.item.category }}</span>
                </td>

                <td v-if="showContainer" role="cell" :class="['py-1 pr-4 text-body text-ink-muted max-md:order-3 max-md:p-0', wrap]">
                    {{ row.container?.name }}
                </td>

                <!-- Leverantören är nullbar ([[ADR-0016 Kostnadsregistrering]]):
                    en rad utan leverantör ritar ingen cell med tom text. -->
                <td role="cell" :class="['py-1 pr-4 text-body text-ink-muted max-md:order-3 max-md:p-0', wrap]">
                    <template v-if="row.counterparty ?? row.supplier">{{ row.counterparty ?? row.supplier }}</template>
                </td>

                <td role="cell" :class="['py-1 text-right text-body text-ink max-md:order-2 max-md:p-0', wrap]">
                    {{ amount(row) }}
                    <!-- Märkt med text, inte bara färg (issue 1781). -->
                    <span v-if="row.kind === 'income'" class="block text-meta text-ink-muted">
                        {{ t('item.cost.row_income') }}
                    </span>
                    <span v-if="unitLine(row)" class="block text-meta text-ink-muted">{{ unitLine(row) }}</span>
                </td>
            </tr>
        </tbody>
    </table>
</template>
