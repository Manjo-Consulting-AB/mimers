<?php

use App\Actions\Attachment\CopyAttachment;
use App\Actions\Attachment\MoveAttachment;
use App\Actions\Inbox\ResolveInbox;
use App\Actions\Inbox\SendToInbox;
use App\Actions\Usage\AdjustUsage;
use App\Exceptions\Api\ApiException;
use App\Models\Account;
use App\Models\Attachment;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemTransaction;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/*
 * Issue 570 · M114 Bilagor på transaktioner — flytten och kopian, se
 * [[ADR-0109 Bilagor på transaktioner]] § Riktning 7 och
 * App\Actions\Attachment\MoveAttachment.
 *
 * Flytten raderar bilagans kopplingar hårt i samma databastransaktion som
 * flytten, också flytten till inboxen. En misslyckad flytt (kvoten) rullar
 * tillbaka allt och lämnar kopplingarna kvar. Kopian får inga kopplingar, och
 * originalets står kvar. Gallringen prövas i tests/Feature/Trash/.
 *
 * Hjälparna har prefixet `tk` — Pest lägger alla testfiler i samma namnrymd
 * när hela sviten körs.
 */

/**
 * @return array{0: Account, 1: User}
 */
function tkKonto(string $typ = 'personal'): array
{
    $konto = Account::factory()->create(['type' => $typ]);
    $anvandare = User::factory()->create();
    $konto->users()->attach($anvandare, ['role' => 'owner']);

    return [$konto, $anvandare];
}

/**
 * @return array{0: Account, 1: User, 2: Container, 3: Item}
 */
function tkMiljo(string $typ = 'personal'): array
{
    [$konto, $anvandare] = tkKonto($typ);
    $container = Container::factory()->for($konto, 'account')->create();

    return [$konto, $anvandare, $container, tkItem($container, $konto, $anvandare)];
}

function tkItem(Container $container, Account $konto, User $anvandare): Item
{
    return Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $anvandare->id,
        'created_by_account_id' => $konto->id,
    ]);
}

function tkBilaga(Item $item, Account $konto, User $anvandare, int $byteSize = 1500): Attachment
{
    $stored = StoredFile::factory()->create(['byte_size' => $byteSize]);

    return Attachment::factory()->for($item, 'item')->create([
        'stored_file_id' => $stored->id,
        'uploaded_by_user_id' => $anvandare->id,
        'billed_account_id' => $konto->id,
    ]);
}

/**
 * Lägger kopplingen direkt — testet prövar flytten och kopian, inte
 * skrivningen av kopplingen.
 */
function tkKoppla(ItemTransaction $transaktion, Attachment $bilaga): void
{
    DB::table('item_transaction_attachment')->insert([
        'item_transaction_id' => $transaktion->id,
        'attachment_id' => $bilaga->id,
        'created_at' => now(),
    ]);
}

function tkHarKoppling(ItemTransaction $transaktion, Attachment $bilaga): bool
{
    return DB::table('item_transaction_attachment')
        ->where('item_transaction_id', $transaktion->id)
        ->where('attachment_id', $bilaga->id)
        ->exists();
}

it('en flytt till ett annat item tar bort bilagans kopplingar', function () {
    [$konto, $anvandare, $container, $item] = tkMiljo();
    $mål = tkItem($container, $konto, $anvandare);
    $bilaga = tkBilaga($item, $konto, $anvandare);
    $rad = ItemTransaction::factory()->for($item, 'item')->create(['container_id' => $container->id]);
    tkKoppla($rad, $bilaga);

    app(MoveAttachment::class)->handle($bilaga, $mål, $anvandare);

    expect(tkHarKoppling($rad, $bilaga))->toBeFalse()
        ->and($bilaga->fresh()->item_id)->toBe($mål->id);
});

it('en flytt till inboxen tar bort bilagans kopplingar', function () {
    [$konto, $anvandare, $container, $item] = tkMiljo();
    $bilaga = tkBilaga($item, $konto, $anvandare);
    $rad = ItemTransaction::factory()->for($item, 'item')->create(['container_id' => $container->id]);
    tkKoppla($rad, $bilaga);

    app(SendToInbox::class)->attachment($bilaga, $anvandare);

    $inbox = app(ResolveInbox::class)->handle($anvandare);

    expect($bilaga->fresh()->item_id)->toBe($inbox->id)
        ->and(tkHarKoppling($rad, $bilaga))->toBeFalse();
});

it('en misslyckad flytt på grund av kvoten lämnar kopplingarna kvar', function () {
    sättPlangräns('free', 'storage_bytes', 2000);

    [$aKonto, $aAnvandare, $aContainer, $aItem] = tkMiljo('organisation');
    $bilaga = tkBilaga($aItem, $aKonto, $aAnvandare);
    (new AdjustUsage)->handle($aKonto->id, bytesDelta: 1500);

    $rad = ItemTransaction::factory()->for($aItem, 'item')->create(['container_id' => $aContainer->id]);
    tkKoppla($rad, $bilaga);

    [$bKonto, , , $bItem] = tkMiljo();
    $bKonto->users()->attach($aAnvandare, ['role' => 'member']);
    (new AdjustUsage)->handle($bKonto->id, bytesDelta: 1000); // 1000 + 1500 > 2000

    expect(fn () => app(MoveAttachment::class)->handle($bilaga, $bItem, $aAnvandare))
        ->toThrow(ApiException::class);

    expect(tkHarKoppling($rad, $bilaga))->toBeTrue()
        ->and($bilaga->fresh()->item_id)->toBe($aItem->id);
});

it('en kopia har inga kopplingar och originalets står kvar', function () {
    [$konto, $anvandare, $container, $item] = tkMiljo();
    $mål = tkItem($container, $konto, $anvandare);
    $bilaga = tkBilaga($item, $konto, $anvandare);
    $rad = ItemTransaction::factory()->for($item, 'item')->create(['container_id' => $container->id]);
    tkKoppla($rad, $bilaga);

    $kopia = app(CopyAttachment::class)->handle($bilaga, $mål, $anvandare);

    expect($kopia->id)->not->toBe($bilaga->id)
        ->and(DB::table('item_transaction_attachment')->where('attachment_id', $kopia->id)->exists())->toBeFalse()
        ->and(tkHarKoppling($rad, $bilaga))->toBeTrue();
});
