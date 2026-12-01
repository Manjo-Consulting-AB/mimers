<?php

use App\Models\Attachment;
use App\Models\Item;
use App\Models\ItemTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/*
 * Issue 570 · M114 Bilagor på transaktioner — gallringen, se
 * [[ADR-0109 Bilagor på transaktioner]] § Riktning 7 och
 * tests/Feature/Trash/GallringTest.php.
 *
 * Ingen kod ändras i PurgeAttachment eller PurgeContent: båda främmande
 * nycklarna i `item_transaction_attachment` är ON DELETE CASCADE, och de här
 * proven visar att kopplingen försvinner med bilagan, transaktionen och
 * itemet. Hjälparna `gallring*` delas från tests/Support/Testhjalpare.php;
 * den lokala mjukraderingen har prefixet `tg` eftersom GallringTest.php:s
 * `gallringMjukradera` bara finns i den filen.
 */

function tgMjukradera(Attachment|Item|ItemTransaction $modell, Carbon $deletedAt): void
{
    $modell->deleted_at = $deletedAt;
    $modell->save();
}

afterEach(function () {
    Carbon::setTestNow();
});

it('gallring av bilagan tar bort kopplingen', function () {
    Carbon::setTestNow('2026-09-02 12:00:00');
    [$account, $user, $container] = gallringContainer();

    $item = gallringItem($container, $account, $user);
    $bilaga = gallringBilaga($item, $account, $user);
    $rad = ItemTransaction::factory()->for($item, 'item')->create([
        'container_id' => $container->id,
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);

    DB::table('item_transaction_attachment')->insert([
        'item_transaction_id' => $rad->id,
        'attachment_id' => $bilaga->id,
        'created_at' => now(),
    ]);

    tgMjukradera($bilaga, Carbon::parse('2026-08-01 12:00:00'));

    gallringKör();

    expect(Attachment::withTrashed()->whereKey($bilaga->id)->exists())->toBeFalse()
        ->and(DB::table('item_transaction_attachment')->where('attachment_id', $bilaga->id)->exists())->toBeFalse();
});

it('gallring av transaktionen tar bort kopplingen', function () {
    Carbon::setTestNow('2026-09-02 12:00:00');
    [$account, $user, $container] = gallringContainer();

    $item = gallringItem($container, $account, $user);
    $bilaga = gallringBilaga($item, $account, $user);
    $rad = ItemTransaction::factory()->for($item, 'item')->create([
        'container_id' => $container->id,
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);

    DB::table('item_transaction_attachment')->insert([
        'item_transaction_id' => $rad->id,
        'attachment_id' => $bilaga->id,
        'created_at' => now(),
    ]);

    // Ett item tar med sig både bilagorna och transaktionerna; kopplingen
    // måste bort oavsett vilken av dem som hinner först, och utan att
    // forceDelete faller på en främmandenyckel.
    tgMjukradera($item, Carbon::parse('2026-08-01 12:00:00'));

    expect(fn () => gallringKör())->not->toThrow(Throwable::class);

    expect(Item::withTrashed()->whereKey($item->id)->exists())->toBeFalse()
        ->and(ItemTransaction::withTrashed()->whereKey($rad->id)->exists())->toBeFalse()
        ->and(DB::table('item_transaction_attachment')->where('item_transaction_id', $rad->id)->exists())->toBeFalse()
        ->and(DB::table('item_transaction_attachment')->where('attachment_id', $bilaga->id)->exists())->toBeFalse();
});
