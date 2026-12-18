<?php

use App\Models\Account;
use App\Models\Attachment;
use App\Models\Category;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemField;
use App\Models\ItemLink;
use App\Models\LegalHold;
use App\Models\StoredFile;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\from;
use function Pest\Laravel\withoutVite;

/*
 * Töm hela papperskorgen från `/trash`. Se
 * `App\Actions\Trash\EmptyAllTrash`,
 * `App\Http\Controllers\TrashOverviewController::destroy()` och
 * [[ADR-0065 Den samlade papperskorgen]] § Tillägg 2026-12-18.
 *
 * Klart när:
 * - `DELETE /trash` tömmer varje levande container användaren får tömma,
 *   inboxen inräknad, och gallrar mjukraderade containrar i användarens
 *   konton
 * - det delegerade, en annan användares inbox och andra konton står kvar
 * - ett konto med rättslig spärr eller pausad hårdradering hoppas över, de
 *   andra töms, och statusen blir `trash-emptied-partly`
 * - levande innehåll rörs aldrig
 * - `/api` och MCP har ingen tömning
 * - `canEmpty` prövas i SamladPapperskorgvyTest
 * - knappen, dialogen, hjälpartikeln och kommentaren
 */

/** @return array{0: Account, 1: User, 2: Container} */
function helTomKontext(): array
{
    [$konto, $ägare] = kontoMedMedlem();
    $container = Container::factory()->for($konto, 'account')->create();

    return [$konto, $ägare, $container];
}

/**
 * Slänger en item, en bilaga på ett levande item, en kategori, en tagg, ett
 * fält och en relation i containern.
 *
 * @return array{storedFile: StoredFile, levande: Item, bilaga: Attachment, item: Item, kategori: Category, tagg: Tag, falt: ItemField, lank: ItemLink}
 */
function helTomSlang(Container $container, Account $account, User $user): array
{
    $storedFile = gallringStoredFil(1);
    $levande = papperskorgsItem($container, $account, $user);
    $bilaga = papperskorgsBilaga($levande, $account, $user, ['stored_file_id' => $storedFile->id]);
    $bilaga->delete();

    $item = papperskorgsItem($container, $account, $user);
    $item->delete();

    $kategori = Category::factory()->for($container, 'container')->create();
    $kategori->delete();

    $tagg = Tag::factory()->for($container, 'container')->create();
    $tagg->delete();

    $falt = ItemField::factory()->create([
        'container_id' => $container->id,
        'billed_account_id' => $account->id,
    ]);
    $falt->delete();

    $från = papperskorgsItem($container, $account, $user);
    $till = papperskorgsItem($container, $account, $user);
    $lank = ItemLink::factory()->create([
        'from_item_id' => $från->id,
        'to_item_id' => $till->id,
        'relation' => 'parent',
    ]);
    $lank->delete();

    return compact('storedFile', 'levande', 'bilaga', 'item', 'kategori', 'tagg', 'falt', 'lank');
}

/** Finns någon av de slängda raderna kvar, även mjukraderad? */
function helTomFinnsKvar(array $s): bool
{
    return Attachment::withTrashed()->whereKey($s['bilaga']->id)->exists()
        || Item::withTrashed()->whereKey($s['item']->id)->exists()
        || Category::withTrashed()->whereKey($s['kategori']->id)->exists()
        || Tag::withTrashed()->whereKey($s['tagg']->id)->exists()
        || ItemField::withTrashed()->whereKey($s['falt']->id)->exists()
        || ItemLink::withTrashed()->whereKey($s['lank']->id)->exists();
}

it('tömmer varje levande container användaren får tömma, inboxen inräknad', function () {
    withoutVite();

    [$konto, $ägare, $container] = helTomKontext();
    $s1 = helTomSlang($container, $konto, $ägare);

    $andra = Container::factory()->for($konto, 'account')->create();
    $s2 = helTomSlang($andra, $konto, $ägare);

    $inbox = Container::factory()->for($konto, 'account')->create(['inbox_user_id' => $ägare->id]);
    $s3 = helTomSlang($inbox, $konto, $ägare);

    actingAs($ägare)
        ->delete('/trash')
        ->assertRedirect('/trash')
        ->assertSessionHas('status', 'trash-emptied');

    expect(helTomFinnsKvar($s1))->toBeFalse()
        ->and(helTomFinnsKvar($s2))->toBeFalse()
        ->and(helTomFinnsKvar($s3))->toBeFalse();
});

it('gallrar mjukraderade containrar i användarens konton och tar deras innehåll', function () {
    withoutVite();

    [$konto, $ägare] = kontoMedMedlem();
    $raderad = Container::factory()->for($konto, 'account')->create();
    $innehåll = helTomSlang($raderad, $konto, $ägare);
    $raderad->delete();

    actingAs($ägare)
        ->delete('/trash')
        ->assertRedirect('/trash')
        ->assertSessionHas('status', 'trash-emptied');

    expect(Container::withTrashed()->whereKey($raderad->id)->exists())->toBeFalse()
        ->and(Item::withTrashed()->whereKey($innehåll['item']->id)->exists())->toBeFalse();
});

it('rör inte delegerat, en annan användares inbox eller andra konton', function () {
    withoutVite();

    [$konto, $ägare, $egen] = helTomKontext();
    $sEgen = helTomSlang($egen, $konto, $ägare);

    // Delegerad åtkomst till en container i ett annat konto.
    [$annatKonto, $annanÄgare] = kontoMedMedlem();
    $delegerad = Container::factory()->for($annatKonto, 'account')->create();
    beviljaAccess($delegerad, $ägare, 'delete', 'member');
    $sDelegerad = helTomSlang($delegerad, $annatKonto, $annanÄgare);

    // En annan användares inbox i samma konto.
    $kollega = User::factory()->create();
    $konto->users()->attach($kollega, ['role' => 'member']);
    $andraInbox = Container::factory()->for($konto, 'account')->create(['inbox_user_id' => $kollega->id]);
    $sAndraInbox = helTomSlang($andraInbox, $konto, $kollega);

    // En raderad container i ett konto användaren inte är medlem i.
    $radersContainer = Container::factory()->for($annatKonto, 'account')->create();
    $radersContainer->delete();

    actingAs($ägare)
        ->delete('/trash')
        ->assertRedirect('/trash')
        ->assertSessionHas('status', 'trash-emptied');

    expect(helTomFinnsKvar($sEgen))->toBeFalse()
        ->and(helTomFinnsKvar($sDelegerad))->toBeTrue()
        ->and(helTomFinnsKvar($sAndraInbox))->toBeTrue()
        ->and(Container::withTrashed()->whereKey($radersContainer->id)->exists())->toBeTrue();
});

it('hoppar över konton med rättslig spärr eller pausad hårdradering och tömmer resten', function () {
    withoutVite();

    // Konto med rättslig spärr: levande och raderad container hoppas över.
    [$spärratKonto, $ägare] = kontoMedMedlem();
    $spärrad = Container::factory()->for($spärratKonto, 'account')->create();
    $sSpärrad = helTomSlang($spärrad, $spärratKonto, $ägare);
    $spärradRaderad = Container::factory()->for($spärratKonto, 'account')->create();
    $spärradRaderad->delete();
    LegalHold::factory()->create(['account_id' => $spärratKonto->id]);

    // Konto med pausad hårdradering (anmält dödsfall).
    [$dödsKonto, $ägare2] = kontoMedMedlem();
    $dödsKonto->users()->attach($ägare, ['role' => 'member']);
    $dödsKonto->deceased_status = Account::DECEASED_STATUS_REPORTED;
    $dödsKonto->save();
    $dödsContainer = Container::factory()->for($dödsKonto, 'account')->create();
    $sDöds = helTomSlang($dödsContainer, $dödsKonto, $ägare);

    // Friskt konto: töms.
    [$frisktKonto, $ägare3] = kontoMedMedlem();
    $frisktKonto->users()->attach($ägare, ['role' => 'member']);
    $friskContainer = Container::factory()->for($frisktKonto, 'account')->create();
    $sFrisk = helTomSlang($friskContainer, $frisktKonto, $ägare);
    $friskRaderad = Container::factory()->for($frisktKonto, 'account')->create();
    $friskRaderad->delete();

    actingAs($ägare)
        ->delete('/trash')
        ->assertRedirect('/trash')
        ->assertSessionHas('status', 'trash-emptied-partly');

    expect(helTomFinnsKvar($sSpärrad))->toBeTrue()
        ->and(Container::withTrashed()->whereKey($spärradRaderad->id)->exists())->toBeTrue()
        ->and(helTomFinnsKvar($sDöds))->toBeTrue()
        ->and(helTomFinnsKvar($sFrisk))->toBeFalse()
        ->and(Container::withTrashed()->whereKey($friskRaderad->id)->exists())->toBeFalse();
});

it('rör aldrig levande innehåll', function () {
    withoutVite();

    [$konto, $ägare, $container] = helTomKontext();
    $s = helTomSlang($container, $konto, $ägare);

    $levandeKategori = Category::factory()->for($container, 'container')->create();
    $levandeTagg = Tag::factory()->for($container, 'container')->create();
    $levandeFalt = ItemField::factory()->create([
        'container_id' => $container->id,
        'billed_account_id' => $konto->id,
    ]);
    $levandeBilaga = papperskorgsBilaga($s['levande'], $konto, $ägare);

    actingAs($ägare)
        ->delete('/trash')
        ->assertRedirect('/trash');

    expect(Item::find($s['levande']->id))->not->toBeNull()
        ->and(Attachment::find($levandeBilaga->id))->not->toBeNull()
        ->and(Category::find($levandeKategori->id))->not->toBeNull()
        ->and(Tag::find($levandeTagg->id))->not->toBeNull()
        ->and(ItemField::find($levandeFalt->id))->not->toBeNull();
});

it('loggar trash.emptied_all med användarens ULID och returvärdet', function () {
    withoutVite();

    [$konto, $ägare, $container] = helTomKontext();
    $raderad = Container::factory()->for($konto, 'account')->create();
    $raderad->delete();

    $loggat = [];
    Log::shouldReceive('info')->andReturnUsing(function (string $meddelande, array $kontext = []) use (&$loggat): void {
        $loggat[] = [$meddelande, $kontext];
    });

    actingAs($ägare)
        ->delete('/trash')
        ->assertRedirect('/trash')
        ->assertSessionHas('status', 'trash-emptied');

    expect($loggat)->toBe([['trash.emptied_all', [
        'user_ulid' => $ägare->ulid,
        'result' => ['emptied' => 1, 'purged' => 1, 'skipped' => false],
    ]]]);
});

it('leder tillbaka till /trash med samma q och type', function () {
    withoutVite();

    [, $ägare] = kontoMedMedlem();

    from('/trash?q=motor&type=item')
        ->actingAs($ägare)
        ->delete('/trash?q=motor&type=item')
        ->assertRedirect('/trash?q=motor&type=item')
        ->assertSessionHas('status', 'trash-emptied');
});

it('skickar en utloggad besökare till inloggningen från DELETE /trash', function () {
    withoutVite();

    delete('/trash')->assertRedirect('/login');
});

it('har ingen tömning i /api eller MCP', function () {
    $webb = Route::getRoutes()->getByName('trash.empty');

    expect($webb)->not->toBeNull()
        ->and($webb->uri())->toBe('trash')
        ->and($webb->methods())->toContain('DELETE');

    $api = collect(Route::getRoutes()->getRoutes())
        ->first(fn ($rutt) => $rutt->uri() === 'api/trash' && in_array('DELETE', $rutt->methods(), true));

    expect($api)->toBeNull();

    $mcp = '';

    foreach (File::allFiles(app_path('Mcp')) as $fil) {
        $mcp .= File::get($fil->getPathname());
    }

    expect($mcp)->not->toContain('EmptyAllTrash');
});

it('deklarerar canEmpty, knappen, dialogen och anropet i Trash/Index.vue', function () {
    $vy = File::get(resource_path('js/pages/Trash/Index.vue'));

    expect($vy)
        ->toContain('canEmpty: { type: Boolean, required: true }')
        ->toContain('UiButton')
        ->toContain('variant="danger"')
        ->toContain('v-if="canEmpty"')
        ->toContain("t('trash.empty_action')")
        ->toContain('UiConfirmDialog')
        ->toContain("t('trash.empty_confirm_title')")
        ->toContain("t('trash.overview.empty_confirm_body')")
        ->toContain("t('trash.empty_confirm_submit')")
        ->toContain('tone="danger"')
        ->toContain("router.delete(query === '' ? '/trash' : `/trash?\${query}`")
        ->toContain('page.props.errors.trash');
});

it('har den nya dialogen, flashkoden och hjälpartikeln', function () {
    $en = require lang_path('en/ui.php');

    expect($en['trash']['overview']['empty_confirm_body'])->toBe(
        'Everything in the trash of your own containers and your inbox is removed for good, including deleted containers, categories and tags. Things deleted in containers others have shared with you stay. This cannot be undone.'
    );
    expect($en['trash']['empty_confirm_body'])->toBe(
        'Everything in the trash of this container is removed for good. This cannot be undone.'
    );
    expect($en['flash']['trash-emptied-partly'])->toBe(
        'Some things were kept because deletion is paused on the account.'
    );

    $artikel = File::get(lang_path('en/help/articles/do-deleted-files-still-count-towards-my-storage.md'));

    expect($artikel)->toContain(
        "You can empty the trash yourself to free up space immediately: under Trash for everything in your own containers at once, or in a container's own trash."
    );
    expect($artikel)->not->toContain("You can empty the trash yourself to free up space immediately.\n");
});

it('ritar varningen för trash-emptied-partly i FlashMessage', function () {
    $flash = File::get(resource_path('js/components/FlashMessage.vue'));

    expect($flash)
        ->toContain("const FLASH_WARNINGS = new Set(['trash-emptied-partly']);")
        ->toContain('FLASH_WARNINGS.has(code.value)')
        ->toContain('border-warning bg-warning-soft');
});

it('säger att tömningen finns i TrashController och hänvisar till tillägget', function () {
    $controller = File::get(app_path('Http/Controllers/TrashController.php'));
    $översikt = File::get(app_path('Http/Controllers/TrashOverviewController.php'));
    $vy = File::get(resource_path('js/pages/Trash/Index.vue'));

    expect($controller)
        ->toContain('EmptyTrash')
        ->toContain('EmptyAllTrash')
        ->toContain('Tillägg 2026-12-18');
    expect($controller)->not->toContain('ingen tömning');

    expect($översikt)->toContain('Tillägg 2026-12-18');
    expect($vy)->toContain('Tillägg 2026-12-18');
});
