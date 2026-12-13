<?php

namespace App\Actions\Transaction;

use App\Models\ItemTransaction;
use App\Models\Tag;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ersätter transaktionens taggmängd — ensam om regeln, så webbens och
 * `/api`:s skrivningar inte kan glida isär ([[ADR-0124 Taggar på
 * transaktioner]] § 2 och 3).
 *
 * **Varje ULID måste vara en levande tagg i transaktionens container.** En
 * tagg i en annan container, en tagg i papperskorgen och ett okänt ULID ger
 * alla 422 på `tags`, och ingenting skrivs.
 *
 * **Mängden ersätter HELA taggmängden**, också kopplingar till taggar i
 * papperskorgen. Den nuvarande mängden läses därför direkt ur
 * `item_transaction_tag` och inte genom relationen, som SoftDeletes-scopet
 * hade filtrerat — samma val som App\Actions\Item\SyncItemTags.
 *
 * Konstant antal frågor oavsett antalet taggar. Ingen rad i händelseloggen
 * (§ 3). Actionen öppnar ingen egen databastransaktion; anroparen äger den.
 */
class SyncTransactionTags
{
    /**
     * @param  array<int|string, mixed>  $tagUlids  Taggarnas ULID:er.
     *
     * @throws ValidationException När någon ULID inte är en levande tagg i
     *                             transaktionens container.
     */
    public function handle(ItemTransaction $transaction, array $tagUlids): void
    {
        $ulids = [];

        foreach ($tagUlids as $ulid) {
            if (! is_string($ulid)) {
                $this->fail();
            }

            // Dubbletter räknas en gång.
            $ulids[$ulid] = true;
        }

        $ulids = array_keys($ulids);

        // Tags SoftDeletes-scope tar bort papperskorgen.
        $desired = Tag::query()
            ->whereIn('ulid', $ulids)
            ->where('container_id', $transaction->container_id)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if (count($desired) !== count($ulids)) {
            $this->fail();
        }

        $current = DB::table('item_transaction_tag')
            ->where('item_transaction_id', $transaction->getKey())
            ->pluck('tag_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $remove = array_values(array_diff($current, $desired));
        $add = array_values(array_diff($desired, $current));

        if ($remove !== []) {
            DB::table('item_transaction_tag')
                ->where('item_transaction_id', $transaction->getKey())
                ->whereIn('tag_id', $remove)
                ->delete();
        }

        if ($add === []) {
            return;
        }

        $now = now();

        DB::table('item_transaction_tag')->insert(array_map(
            static fn (int $tagId): array => [
                'item_transaction_id' => $transaction->getKey(),
                'tag_id' => $tagId,
                'created_at' => $now,
            ],
            $add,
        ));
    }

    /**
     * @throws ValidationException
     */
    private function fail(): never
    {
        throw ValidationException::withMessages([
            'tags' => [__('validation.tags.invalid')],
        ]);
    }
}
