<?php

namespace App\Actions\Transaction;

use App\Actions\Access\ResolveItemScope;
use App\Actions\Category\ResolveCategoryDescendants;
use App\Actions\Item\ResolveItemLinks;
use App\Models\Container;
use App\Models\ItemTransaction;
use App\Models\User;
use App\Support\Plan\DormantContainers;
use App\Support\Sort\NameOrder;
use App\Support\Transaction\CostReport;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Containerns kostnadsrader, en sida i taget — underlaget för tabellen på
 * containerns kostnadsflik (issue 175 · [[ADR-0050 Desktopdesignen]] § 9).
 *
 * **Radmängden är rapportens, rad för rad** ([[ADR-0016 Kostnadsregistrering]]
 * § Vad som ingår): `item_transaction` i containern, mjukraderade rader bort, och
 * bara rader på LEVANDE items — en kostnad på ett raderat item är osynlig i
 * listning, sök och todo, och ska inte dyka upp i en tabell användaren inte
 * kan klicka sig fram till. Det är samma två `whereNull` som
 * App\Support\Transaction\CostReport::rowSet() ställer, och av samma skäl: en
 * tabell som visade fler rader än brickan ovanför räknar hade varit två svar
 * på frågan *vilka rader finns*.
 *
 * **Omfånget ligger på raderna, som i `ListCostSuppliers`.** Behörigheten
 * prövas av anroparen mot containerns `view` — den här rutten har ingen
 * item-ULID att pröva en itemgrind mot — men listan LÄCKER: en kostnadsrad
 * bär beskrivning och leverantör, alltså samma sorts upplysning som
 * leverantörslistan (issue 74 § Beslut 6). En OMFÅNGSBEGRÄNSAD mottagare får
 * därför `whereIn` på omfångets item-id:n, och ett OMFATTANDE omfång slipper
 * villkoret helt: `ItemScope::itemIds()` svarar `null` för "hela containern",
 * och den listan ska inte materialiseras till en `whereIn` med varje
 * löpnummer (issue 73 § Beslut 1).
 *
 * **Joinen mot `item` görs alltid, och det skiljer den från
 * `ListCostSuppliers`.** Där var joinen bara ett sätt att applicera omfånget,
 * och ett obegränsat omfång slapp den. Här bär raden itemets namn och ULID —
 * tabellen länkar varje rad till itemets kostnadsflik (issue 168) — och
 * itemet måste alltså läsas i båda fallen. Papperskorgen är den andra halvan
 * av samma join: `item.deleted_at IS NULL` filtrerar bort raderna på ett
 * raderat item, vilket ingen annan kolumn i `item_transaction` kan avgöra.
 *
 * **Ordningen är densamma som itemets kostnadsflik har** (issue 45a
 * § Beslut 7): `incurred_on` fallande med
 * `id` fallande som andrasortering, så den senaste kostnaden står först och
 * två kostnader samma dag ändå får en stabil ordning. `id` är löpnumret och
 * lämnar aldrig svaret — det är sorteringsnyckeln, inte en identifierare.
 *
 * **Tjugofem rader per sida.** Antalet står här och inte i en query-parameter:
 * en sidstorlek som gick att skicka in vore ännu en fråga användaren ställer,
 * och [[ADR-0038 Gränsen för Pro i kostnaderna]] drar gränsen vid frågan. Det
 * är samma tal som bilden ritar i tabellen utan att räkna.
 *
 * **Raden är en array och inte en modell.** Formen är tabellens och inte
 * API:ets: `ItemTransactionResource` är `/api`s svar och bär varken itemets namn
 * eller dess ULID (den nästlade rutten vet redan vilket itemet är). Att lägga
 * ett `item`-fält i resursen hade varit att ändra API:ets kontrakt för en
 * webbvy, vilket [[ADR-0021 Frontendteknik]] lägger i kontrollern —
 * `can.update`-mönstret — och inte i resursen.
 *
 * **Datumet klipps till tio tecken.** `incurred_on` är en DATE-kolumn, men
 * sqlite lagrar den med en tidskomponent (samma egenskap som gör att
 * CostReport jämför med `whereDate()`), och en rå `DB::table`-rad går inte
 * genom någon Eloquent-cast. `substr()` ger 'YYYY-MM-DD' i både sqlite och
 * MariaDB, precis som `groupByPeriod()` i CostReport redan gör av samma skäl —
 * och en kostnads dag har ingen tidszon att visa ([[ADR-0016
 * Kostnadsregistrering]] § Konsekvenser).
 *
 * **Sedan issue 176 följer tabellen Pro-filtret.** `$filters` är de
 * validerade parametrarna ur App\Http\Requests\Transaction\ContainerCostFilterRequest
 * — `from`, `to`, `item`, `category`, `supplier` och `tags` — och de tillämpas med
 * EXAKT samma betydelse som CostReport::baseQuery() ger dem, så att tabellen
 * och talen ovanför den svarar på samma fråga. Särskilt `category`: filtret
 * tar hela underträdet, precis som i rapporten, för en tabell som visade färre
 * rader än nedbrytningen räknar hade varit två svar på *vilka rader finns*.
 * Tomt `$filters` är den fria fliken oförändrad (issue 175) — en gratisanvändare
 * når den här metoden utan filter, och raderna är då containerns.
 */
final class ListContainerCosts
{
    /**
     * Antalet rader per sida i containerns kostnadstabell (issue 175).
     */
    public const PER_PAGE = 25;

    public function __construct(
        private readonly ResolveItemScope $resolveItemScope,
        private readonly ResolveCategoryDescendants $resolveCategoryDescendants,
        private readonly CostReport $report,
    ) {}

    /**
     * Formen på varje rad, led för led — tabellens kontrakt:
     *
     *     {ulid, incurred_on: 'YYYY-MM-DD', description, item_links,
     *      supplier|null, amount, currency, item: {ulid, name},
     *      attachments: [{ulid, filename, kind}],
     *      tags: [{ulid, name, color|null}]}
     *
     * `item_links` är kartan över beskrivningens itemlänkar som läsaren får
     * öppna (M134 · issue 651 · [[ADR-0120 Länkar mellan items i fler fält]]
     * § 4). Den förladdas EN gång för hela sidan nedan, så antalet frågor
     * inte växer med antalet rader med länkar.
     *
     * `attachments` är transaktionens levande bilagor (issue 573 · [[ADR-0109
     * Bilagor på transaktioner]] § Riktning 12), sorterade på filnamn. De
     * hämtas i EN fråga för hela sidan — kopplingarna och bilagorna läses med
     * ett `whereIn` över sidans löpnummer — så tabellen kostar samma antal
     * frågor med tio rader som med en, och en bilaga i papperskorgen faller
     * bort i samma villkor som skrivningen prövar (Riktning 5).
     *
     * `amount` är heltalet i minsta valutaenhet, aldrig en formaterad sträng
     * ([[ADR-0016 Kostnadsregistrering]] § Konsekvenser) — formateringen sker i
     * vyn, av samma `formatAmount` som donuten ritar sina tal med. Den står
     * som en rad i docblocken och inte som ett `@return`-märke: `through()`
     * byter radtyp men behåller paginatorns nyckeltyp, och det paret kan
     * PHPStan inte bevisa — märket hade varit en påstådd typ ingen prövar.
     *
     * @param  array{from?: string|null, to?: string|null, item?: string|null, category?: string|null, supplier?: string|null, counterparty?: string|null, kind?: string|null, tags?: array<int, mixed>|null}  $filters
     */
    public function handle(User $user, Container $container, array $filters = []): LengthAwarePaginator
    {
        $query = DB::table('item_transaction')
            ->join('item', 'item.id', '=', 'item_transaction.item_id')
            ->where('item_transaction.container_id', $container->id)
            ->whereNull('item_transaction.deleted_at')
            ->whereNull('item.deleted_at');

        // En vilande container har inga rader (ADR-0138 § 5); en tom lista är
        // "når ingenting".
        $itemIds = app(DormantContainers::class)->isDormant($container)
            ? []
            : $this->resolveItemScope->handle($user, $container)->itemIds();

        if ($itemIds !== null) {
            $query->whereIn('item.id', $itemIds);
        }

        $this->applyFilters($query, $container, $filters);

        // Riktningen (ADR-0102 § Riktning 5): utelämnad eller `all` är båda.
        if (in_array($filters['kind'] ?? null, [ItemTransaction::KIND_EXPENSE, ItemTransaction::KIND_INCOME], true)) {
            $query->where('item_transaction.kind', $filters['kind']);
        }

        // Itemets levande kategori i samma fråga, ingen fråga per rad.
        $query->leftJoin('category', fn ($join) => $join->on('category.id', '=', 'item.category_id')->whereNull('category.deleted_at'));

        $sidor = $query
            ->select([
                'item_transaction.id as transaction_id',
                'item_transaction.ulid',
                'item_transaction.incurred_on',
                'item_transaction.description',
                'item_transaction.counterparty',
                'item_transaction.kind',
                'item_transaction.quantity',
                'item_transaction.amount',
                'item_transaction.currency',
                'item.ulid as item_ulid',
                'item.name as item_name',
                'category.name as category_name',
            ])
            ->orderByDesc('item_transaction.incurred_on')
            ->orderByDesc('item_transaction.id')
            ->paginate(self::PER_PAGE);

        // Bilagorna hämtas för HELA sidan i en fråga (issue 573 · ADR-0109
        // § Riktning 12). `transaction_id` är sorteringsnyckeln och lämnar
        // aldrig svaret — samma regel som `id` i ordningen ovan.
        $transactionIds = $sidor->getCollection()->pluck('transaction_id')->map(static fn (mixed $id): int => (int) $id)->all();

        $attachments = $this->attachmentsFor($transactionIds, $user);

        // Taggarna likaså, en fråga för hela sidan (ADR-0124 § 8).
        $tags = $this->tagsFor($transactionIds, $user);

        // Länkkartan för HELA sidan i en fråga (M134 · issue 651 ·
        // [[ADR-0120 Länkar mellan items i fler fält]] § 4): `preload()` prövar
        // alla beskrivningars ULID:er på en gång, och varje rads `resolve()`
        // nedan kostar sedan noll. Utan den hade varje rad med en egen länk
        // kostat ett eget uppslag.
        $links = app(ResolveItemLinks::class);

        $links->preload(
            $user,
            $sidor->getCollection()->map(static fn (object $rad): string => (string) $rad->description)->all(),
        );

        // Raden byggs med uttryckliga omvandlingar: en `DB::table`-rad är
        // `mixed` i varje led, och formen är tabellens kontrakt — den ska stå
        // skriven, inte härledas.
        return $sidor->through(fn (object $rad): array => [
            'ulid' => (string) $rad->ulid,
            'incurred_on' => substr((string) $rad->incurred_on, 0, 10),
            'description' => (string) $rad->description,
            'item_links' => $links->resolve($user, (string) $rad->description),
            'supplier' => $rad->counterparty === null ? null : (string) $rad->counterparty,
            'counterparty' => $rad->counterparty === null ? null : (string) $rad->counterparty,
            'kind' => (string) $rad->kind,
            'quantity' => $rad->quantity === null ? null : (string) $rad->quantity,
            'amount' => (int) $rad->amount,
            'currency' => (string) $rad->currency,
            'item' => ['ulid' => (string) $rad->item_ulid, 'name' => (string) $rad->item_name, 'category' => $rad->category_name === null ? null : (string) $rad->category_name],
            'attachments' => $attachments[(int) $rad->transaction_id] ?? [],
            'tags' => $tags[(int) $rad->transaction_id] ?? [],
        ]);
    }

    /**
     * Sidans bilagor, per transaktion: `{transaction_id: [{ulid, filename,
     * kind}]}` med de levande bilagorna sorterade på filnamn (issue 573 ·
     * ADR-0109 § Riktning 12).
     *
     * **Ett `whereIn` över hela sidan och inte en fråga per rad.** Det är
     * hela skillnaden mellan ett konstant antal frågor och en N+1, och det är
     * samma form som `ItemTransactionResource` läser relationen med.
     *
     * **Papperskorgen faller bort på båda leden.** Bilagans `deleted_at` står
     * i villkoret, eftersom en rå `DB::table`-fråga inte bär SoftDeletes'
     * globala scope — kopplingen syns bara när båda ändarna lever
     * (Riktning 5). Transaktionen är redan filtrerad av frågan ovan.
     *
     * @param  list<int>  $transactionIds
     * @return array<int, list<array{ulid: string, filename: string, kind: string}>>
     */
    private function attachmentsFor(array $transactionIds, User $user): array
    {
        if ($transactionIds === []) {
            return [];
        }

        $rader = NameOrder::orderBy(
            DB::table('item_transaction_attachment')
                ->join('attachment', 'attachment.id', '=', 'item_transaction_attachment.attachment_id')
                ->whereIn('item_transaction_attachment.item_transaction_id', $transactionIds)
                ->whereNull('attachment.deleted_at'),
            $user,
            'attachment.filename',
        )
            ->orderBy('attachment.id')
            ->get([
                'item_transaction_attachment.item_transaction_id as transaction_id',
                'attachment.ulid',
                'attachment.filename',
                'attachment.kind',
            ]);

        $perTransaktion = [];

        foreach ($rader as $rad) {
            $perTransaktion[(int) $rad->transaction_id][] = [
                'ulid' => (string) $rad->ulid,
                'filename' => (string) $rad->filename,
                'kind' => (string) $rad->kind,
            ];
        }

        return $perTransaktion;
    }

    /**
     * Sidans taggar, per transaktion: `{transaction_id: [{ulid, name,
     * color}]}` med de levande taggarna sorterade på namn ([[ADR-0124 Taggar
     * på transaktioner]] § 8). Samma grepp som `attachmentsFor()`: ett
     * `whereIn` över sidan, och papperskorgen faller bort i villkoret
     * eftersom en rå `DB::table`-fråga inte bär SoftDeletes' scope.
     *
     * @param  list<int>  $transactionIds
     * @return array<int, list<array{ulid: string, name: string, color: string|null}>>
     */
    private function tagsFor(array $transactionIds, User $user): array
    {
        if ($transactionIds === []) {
            return [];
        }

        $rows = NameOrder::orderBy(
            DB::table('item_transaction_tag')
                ->join('tag', 'tag.id', '=', 'item_transaction_tag.tag_id')
                ->whereIn('item_transaction_tag.item_transaction_id', $transactionIds)
                ->whereNull('tag.deleted_at'),
            $user,
            'tag.name',
        )
            ->orderBy('tag.id')
            ->get([
                'item_transaction_tag.item_transaction_id as transaction_id',
                'tag.ulid',
                'tag.name',
                'tag.color',
            ]);

        $perTransaction = [];

        foreach ($rows as $row) {
            $perTransaction[(int) $row->transaction_id][] = [
                'ulid' => (string) $row->ulid,
                'name' => (string) $row->name,
                'color' => $row->color === null ? null : (string) $row->color,
            ];
        }

        return $perTransaction;
    }

    /**
     * Filtren, i samma form och med samma betydelse som
     * CostReport::baseQuery() ger dem (issue 176).
     *
     * `item` jämförs på `item.ulid` och inte på ett uppslaget löpnummer:
     * joinen mot `item` ligger redan i frågan, och ULID:n är bevisad av
     * ContainerCostFilterRequest — ett uppslag till hade varit en fråga för
     * att byta ut en kolumn mot en annan i en join som redan är gjord.
     *
     * `category` tar hela underträdet, som i rapporten: en underkategori är
     * en kategori, och fliken filtrerar på samma begrepp som nedbrytningen
     * grupperar på. Kategorin slås upp i containern — `firstOrFail()` och inte
     * en tyst null, för ett ULID som försvunnit mellan valideringen och
     * frågan ska ge ett fel och inte en tabell som tyst visar allt.
     *
     * `tags` läggs av CostReport::applyTags(), samma predikat som rapporten
     * ([[ADR-0124 Taggar på transaktioner]] § 4).
     *
     * `from`/`to` jämförs med `whereDate()`, av samma skäl som i CostReport:
     * sqlite lagrar en DATE-kolumn med en tidskomponent, och en datumgräns ska
     * inte bero på klockslaget när frågan körs.
     *
     * @param  array{from?: string|null, to?: string|null, item?: string|null, category?: string|null, supplier?: string|null, counterparty?: string|null, kind?: string|null, tags?: array<int, mixed>|null}  $filters
     */
    private function applyFilters(Builder $query, Container $container, array $filters): void
    {
        if (! empty($filters['item'])) {
            $query->where('item.ulid', $filters['item']);
        }

        if (! empty($filters['category'])) {
            $category = $container->categories()
                ->where('ulid', $filters['category'])
                ->firstOrFail();

            $query->whereIn('item.category_id', $this->resolveCategoryDescendants->handle($category));
        }

        if (! empty($filters['tags'])) {
            $this->report->applyTags($query, $filters['tags'], $container);
        }

        $counterparty = $filters['counterparty'] ?? $filters['supplier'] ?? null;

        if ($counterparty !== null) {
            $query->where('item_transaction.counterparty', $counterparty);
        }

        if (($filters['from'] ?? null) !== null) {
            $query->whereDate('item_transaction.incurred_on', '>=', $filters['from']);
        }

        if (($filters['to'] ?? null) !== null) {
            $query->whereDate('item_transaction.incurred_on', '<=', $filters['to']);
        }
    }
}
