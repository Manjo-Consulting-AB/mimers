<?php

use App\Models\Item;
use App\Models\ItemTransaction;
use App\Models\Tag;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/*
 * Issue 2365 · M155 Taggar på transaktioner — gallringen
 * ([[ADR-0124 Taggar på transaktioner]] § 6). Båda främmande nycklarna i
 * `item_transaction_tag` är ON DELETE CASCADE; de här proven visar att
 * kopplingen försvinner med taggen, transaktionen, itemet och containern.
 */

afterEach(function () {
    Carbon::setTestNow();
});

it('gallring tar bort taggkopplingen', function (string $slag) {
    Carbon::setTestNow('2026-09-02 12:00:00');
    [$account, $user, $container] = gallringContainer();

    $item = gallringItem($container, $account, $user);
    $tagg = gallringTagg($container);
    $rad = ItemTransaction::factory()->for($item, 'item')->create([
        'container_id' => $container->id,
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);
    $rad->tags()->attach($tagg->id, ['created_at' => now()]);

    if ($slag === 'transaktionen') {
        // Ingen gallring rör en ensam transaktion; den raderas hårt direkt.
        $rad->forceDelete();
    } else {
        $modell = match ($slag) {
            'taggen' => $tagg,
            'itemet' => $item,
            default => $container,
        };
        $modell->deleted_at = Carbon::parse('2026-08-01 12:00:00');
        $modell->save();

        gallringKör();
    }

    expect(DB::table('item_transaction_tag')->count())->toBe(0);

    if ($slag === 'taggen') {
        expect(Tag::withTrashed()->whereKey($tagg->id)->exists())->toBeFalse()
            ->and(ItemTransaction::query()->whereKey($rad->id)->exists())->toBeTrue();
    } else {
        expect(ItemTransaction::withTrashed()->whereKey($rad->id)->exists())->toBeFalse();
    }

    if ($slag === 'itemet' || $slag === 'containern') {
        expect(Item::withTrashed()->whereKey($item->id)->exists())->toBeFalse();
    }
})->with(['taggen', 'transaktionen', 'itemet', 'containern']);
