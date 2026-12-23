<?php

namespace App\Actions\Transaction;

use App\Actions\Item\ResolveItemLinks;
use App\Models\ItemTransaction;
use App\Models\User;
use App\Support\Access\ItemScope;
use App\Support\Sort\NameOrder;
use App\Support\Transaction\CostReport;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Transaktionsraderna över flera containrar, en sida i taget — underlaget för
 * tabellen på `/finances` (issue 1805 · [[ADR-0103 Finances över hela
 * kontot]] Riktning 3).
 *
 * Radmängden är `CostReport::rowsForContainers()`, alltså exakt den fråga
 * rapporten räknar ur — omfånget per container, levande items, filtren och
 * regeln att kategori bara gäller med exakt en container. Raden har
 * `ListContainerCosts`s form plus `container: {ulid, name}` — bilagorna
 * inräknade (issue 573 · [[ADR-0109 Bilagor på transaktioner]] § Riktning 12)
 * och `item_links` för beskrivningen (M134 · issue 651 · [[ADR-0120 Länkar
 * mellan items i fler fält]] § 4). `tags` är transaktionens levande taggar
 * ([[ADR-0124 Taggar på transaktioner]] § 8). Femtio rader per sida, nyast först, med
 * `id` fallande som andrasortering.
 *
 * `$scopes` är det anroparen får visa: den fria tabellen får `all`, en fråga
 * med filter får `reportable` (ADR-0103 Riktning 5). Den här klassen avgör
 * inte vilket.
 */
final class ListAccessibleTransactions
{
    public const PER_PAGE = 50;

    public function __construct(private readonly CostReport $report) {}

    /**
     * @param  array<int, ItemScope>  $scopes  container_id → omfång
     * @param  array<string, mixed>  $filters
     */
    public function handle(User $user, array $scopes, array $filters = []): LengthAwarePaginator
    {
        $query = $this->report->rowsForContainers($scopes, $filters)
            ->join('container', 'container.id', '=', 'item_transaction.container_id');

        if (in_array($filters['kind'] ?? null, [ItemTransaction::KIND_EXPENSE, ItemTransaction::KIND_INCOME], true)) {
            $query->where('item_transaction.kind', $filters['kind']);
        }

        // Itemets levande kategori i samma fråga, ingen fråga per rad.
        $query->leftJoin('category', fn ($join) => $join->on('category.id', '=', 'item.category_id')->whereNull('category.deleted_at'));

        $pages = $query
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
                'container.ulid as container_ulid',
                'container.name as container_name',
            ])
            ->orderByDesc('item_transaction.incurred_on')
            ->orderByDesc('item_transaction.id')
            ->paginate(self::PER_PAGE);

        $transactionIds = $pages->getCollection()->pluck('transaction_id')->map(static fn (mixed $id): int => (int) $id)->all();

        $attachments = $this->attachmentsFor($transactionIds, $user);

        // Taggarna likaså, en fråga för hela sidan (ADR-0124 § 8).
        $tags = $this->tagsFor($transactionIds, $user);

        // Länkkartan för HELA sidan i en fråga (M134 · issue 651 ·
        // [[ADR-0120 Länkar mellan items i fler fält]] § 4): samma grepp som
        // ListContainerCosts — `preload()` prövar alla beskrivningars
        // ULID:er på en gång, och raderna kostar sedan noll.
        $links = app(ResolveItemLinks::class);

        $links->preload(
            $user,
            $pages->getCollection()->map(static fn (object $row): string => (string) $row->description)->all(),
        );

        return $pages->through(fn (object $row): array => [
            'ulid' => (string) $row->ulid,
            'incurred_on' => substr((string) $row->incurred_on, 0, 10),
            'description' => (string) $row->description,
            'item_links' => $links->resolve($user, (string) $row->description),
            'supplier' => $row->counterparty === null ? null : (string) $row->counterparty,
            'counterparty' => $row->counterparty === null ? null : (string) $row->counterparty,
            'kind' => (string) $row->kind,
            'quantity' => $row->quantity === null ? null : (string) $row->quantity,
            'amount' => (int) $row->amount,
            'currency' => (string) $row->currency,
            'item' => ['ulid' => (string) $row->item_ulid, 'name' => (string) $row->item_name, 'category' => $row->category_name === null ? null : (string) $row->category_name],
            'container' => ['ulid' => (string) $row->container_ulid, 'name' => (string) $row->container_name],
            'attachments' => $attachments[(int) $row->transaction_id] ?? [],
            'tags' => $tags[(int) $row->transaction_id] ?? [],
        ]);
    }

    /**
     * Sidans bilagor, per transaktion — samma fråga och samma skäl som
     * `ListContainerCosts::attachmentsFor()` (issue 573 · ADR-0109
     * § Riktning 12): ett `whereIn` över sidan, levande bilagor, sorterade på
     * filnamn. Två avskrifter av frågan hade glidit isär, men de två
     * actionsen äger var sin radform och delar därför bara regeln.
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
}
