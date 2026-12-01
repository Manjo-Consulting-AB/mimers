<?php

use App\Actions\Transaction\SyncTransactionAttachments;
use App\Models\Account;
use App\Models\Attachment;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemTransaction;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\from;
use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;

/*
 * Issue 572 · M114 Bilagor på transaktioner — formuläret på itemets
 * *Finances*-flik. Se [[ADR-0109 Bilagor på transaktioner]] § Riktning 4 och
 * 12, resources/js/components/TransactionDocuments.vue,
 * TransactionAttachmentPicker.vue och TransactionForm.vue.
 *
 * Ytan ritas i webbläsaren och källkodsproven för den ligger i
 * tests/Feature/Frontend/TransaktionensDokumentTest.php. Här prövas serverns
 * del av de nio "Klart när"-punkterna: att uppladdningen bär ULID:n i
 * flashen, att en uppladdad fil blir en vanlig bilaga på itemet, att ett
 * avvisat sparande lämnar den kvar, att en borttagen koppling inte rör
 * filen, och att fliken ställer ett konstant antal frågor.
 *
 * Hjälparna har prefixet `tdok` — Pest lägger alla testfiler i samma namnrymd
 * när hela sviten körs.
 */

beforeEach(function () {
    Storage::fake('files');
    withoutVite();
});

/**
 * Ett konto med en medlem, en container och ett item under kontot.
 *
 * @return array{0: Account, 1: User, 2: Container, 3: Item}
 */
function tdokMiljo(): array
{
    $konto = Account::factory()->create(['locale' => 'sv_SE']);
    $anvandare = User::factory()->create(['locale' => 'sv_SE']);
    $konto->users()->attach($anvandare, ['role' => 'owner']);

    $container = Container::factory()->for($konto, 'account')->create();
    $item = Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $anvandare->id,
        'created_by_account_id' => $konto->id,
    ]);

    return [$konto, $anvandare, $container, $item];
}

function tdokUrl(Container $container, Item $item): string
{
    return "/containers/{$container->ulid}/items/{$item->ulid}";
}

/**
 * Ett uppladdningsanrop, som kön i vyn skickar det: en fil och kontot som
 * betalar.
 */
function tdokLaddaUpp(
    User $anvandare,
    Container $container,
    Item $item,
    Account $konto,
    string $namn = 'kvitto.pdf',
    int $bytes = 1024,
): TestResponse {
    return from(tdokUrl($container, $item).'?tab=costs')->actingAs($anvandare)->post(
        tdokUrl($container, $item).'/attachments',
        [
            'file' => UploadedFile::fake()->createWithContent(
                $namn,
                substr(str_pad($namn, $bytes, 'a'), 0, $bytes),
            ),
            'account' => $konto->ulid,
        ],
    );
}

function tdokKropp(array $overrides = []): array
{
    return array_merge([
        'incurred_on' => '2026-04-12',
        'amount' => '1250,00',
        'currency' => 'SEK',
        'description' => 'Vinterförvaring',
    ], $overrides);
}

it('lägger den nya bilagans ULID i flashen och delar den som flash.attachment', function () {
    [$konto, $anvandare, $container, $item] = tdokMiljo();

    $svar = tdokLaddaUpp($anvandare, $container, $item, $konto);

    $svar->assertRedirect()
        ->assertSessionHas('status', 'attachment-uploaded');

    $bilaga = Attachment::query()->sole();

    $svar->assertSessionHas('attachment', $bilaga->ulid);

    // Nästa sidladdning bär ULID:n i den delade flashen — det är den
    // AttachmentUploadQueue läser och skickar vidare i `uploaded`.
    actingAs($anvandare)
        ->get(tdokUrl($container, $item).'?tab=costs')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('flash.attachment', $bilaga->ulid)
            ->where('attachments.0.ulid', $bilaga->ulid)
        );
});

it('en uppladdad fil blir en bilaga på itemet, står kvar vid ett avvisat sparande och kopplas när raden sparas', function () {
    [$konto, $anvandare, $container, $item] = tdokMiljo();

    tdokLaddaUpp($anvandare, $container, $item, $konto)->assertRedirect();

    $bilaga = Attachment::query()->sole();

    // Ett sparande utan belopp avvisas: bilagan ligger kvar på itemet och
    // ingen transaktion eller koppling skrivs.
    actingAs($anvandare)
        ->from(tdokUrl($container, $item).'?tab=costs')
        ->post(tdokUrl($container, $item).'/costs', [
            'incurred_on' => '2026-04-12',
            'currency' => 'SEK',
            'description' => 'Vinterförvaring',
            'attachment_ids' => [$bilaga->ulid],
        ])
        ->assertSessionHasErrors('amount');

    expect(Attachment::query()->whereKey($bilaga->id)->exists())->toBeTrue()
        ->and(ItemTransaction::query()->count())->toBe(0)
        ->and(DB::table('item_transaction_attachment')->count())->toBe(0);

    // Samma val, nu med ett giltigt belopp: kopplingen skrivs.
    actingAs($anvandare)
        ->post(tdokUrl($container, $item).'/costs', tdokKropp([
            'attachment_ids' => [$bilaga->ulid],
        ]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $rad = ItemTransaction::query()->sole();

    expect($rad->attachments()->pluck('ulid')->all())->toBe([$bilaga->ulid]);
});

it('en borttagen koppling lämnar filen kvar på itemet', function () {
    [$konto, $anvandare, $container, $item] = tdokMiljo();

    $a = Attachment::factory()->for($item, 'item')->create([
        'uploaded_by_user_id' => $anvandare->id,
        'billed_account_id' => $konto->id,
    ]);
    $b = Attachment::factory()->for($item, 'item')->create([
        'uploaded_by_user_id' => $anvandare->id,
        'billed_account_id' => $konto->id,
    ]);
    $rad = ItemTransaction::factory()->for($item, 'item')->create(['container_id' => $container->id]);

    app(SyncTransactionAttachments::class)->handle($rad, [$a->ulid, $b->ulid]);

    // Formulärets *Remove* skickar listan utan $b — kopplingen raderas hårt,
    // men båda bilagorna ligger kvar på itemet.
    actingAs($anvandare)
        ->patch(tdokUrl($container, $item)."/costs/{$rad->ulid}", [
            'attachment_ids' => [$a->ulid],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($rad->fresh()->attachments()->pluck('ulid')->all())->toBe([$a->ulid])
        ->and(Attachment::query()->whereKey($b->id)->exists())->toBeTrue()
        ->and(Attachment::query()->whereKey($a->id)->exists())->toBeTrue();
});

it('itemets costs-flik ställer lika många frågor med tio transaktioner som med en', function () {
    [$konto, $anvandare, $container, $item] = tdokMiljo();

    $gör = function (int $antal) use ($konto, $anvandare, $container, $item): void {
        foreach (range(1, $antal) as $nummer) {
            $bilaga = Attachment::factory()->for($item, 'item')->create([
                'filename' => "kvitto-{$nummer}.pdf",
                'uploaded_by_user_id' => $anvandare->id,
                'billed_account_id' => $konto->id,
            ]);
            $rad = ItemTransaction::factory()->for($item, 'item')->create([
                'container_id' => $container->id,
                'incurred_on' => '2026-04-12',
            ]);

            app(SyncTransactionAttachments::class)->handle($rad, [$bilaga->ulid]);
        }
    };

    $gör(1);

    actingAs($anvandare);
    get(tdokUrl($container, $item).'?tab=costs')->assertOk();

    DB::enableQueryLog();

    /** @return array{0: int, 1: TestResponse} */
    $mät = function () use ($container, $item): array {
        app()->forgetScopedInstances();

        DB::flushQueryLog();

        $svar = get(tdokUrl($container, $item).'?tab=costs')->assertOk();

        return [count(DB::getQueryLog()), $svar];
    };

    [$frågorMedEn] = $mät();

    $gör(9);

    [$frågorMedTio, $svar] = $mät();

    DB::disableQueryLog();

    expect($svar->inertiaProps('costs'))->toHaveCount(10)
        ->and($frågorMedTio)->toBe($frågorMedEn);
});
