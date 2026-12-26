<?php

use App\Actions\Inbox\ResolveInbox;
use App\Models\Account;
use App\Models\Attachment;
use App\Models\Item;
use App\Models\LegalHold;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\withoutVite;

/*
 * Issue 2837 · Sidan efter en radering — `/account-deleted`, se
 * App\Http\Controllers\Settings\UserDeletionController::deleted(),
 * App\Support\User\DeletionReceipt och
 * resources/js/pages/Settings/UserDeleted.vue.
 *
 * Hjälparna `raderingsyta*` bor i PersonraderingsytaTest.
 */

/**
 * Begär raderingen som personen och bekräftar den som gäst.
 *
 * @param  array<string, mixed>  $data
 */
function kvittoRadera(User $person, array $data = []): void
{
    actingAs($person);

    $länk = raderingsytaBegär($person);

    auth()->forgetGuards();

    post($länk, $data)->assertRedirect('/account-deleted');
}

/**
 * @param  array<string, bool>  $väntat
 */
function kvittoSidan(array $väntat): void
{
    get('/account-deleted')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Settings/UserDeleted')
            ->where('receipt', array_merge([
                'attachments' => false,
                'items' => false,
                'containers' => false,
                'account' => true,
                'subscription' => false,
                'left_accounts' => false,
            ], $väntat)));
}

beforeEach(function () {
    Notification::fake();
    withoutVite();
});

it('visar alla fem raderna för ett konto med innehåll och betalt abonnemang', function () {
    $person = User::factory()->create();
    $konto = raderingsytaEgetKonto($person);
    $container = raderingsytaContainer($konto);
    $item = Item::factory()->create(['container_id' => $container->id]);
    Attachment::factory()->create(['item_id' => $item->id, 'billed_account_id' => $konto->id]);
    Subscription::factory()->paid()->create(['account_id' => $konto->id, 'external_ref' => 'sub_kvitto']);

    kvittoRadera($person);
    assertGuest();

    kvittoSidan(['attachments' => true, 'items' => true, 'containers' => true, 'subscription' => true]);
});

it('räknar med papperskorgens innehåll och bilagor direkt på containern', function () {
    $person = User::factory()->create();
    $konto = raderingsytaEgetKonto($person);
    $container = raderingsytaContainer($konto);
    Attachment::factory()->create([
        'item_id' => null,
        'container_id' => $container->id,
        'billed_account_id' => $konto->id,
    ])->delete();
    $container->delete();

    kvittoRadera($person);

    kvittoSidan(['attachments' => true, 'containers' => true]);
});

it('visar bara account för ett tomt konto utan abonnemang', function () {
    $person = User::factory()->create();
    raderingsytaEgetKonto($person);

    kvittoRadera($person);

    kvittoSidan([]);
});

it('räknar inte inboxens dolda item som ett objekt', function () {
    $person = User::factory()->create();
    raderingsytaEgetKonto($person);
    app(ResolveInbox::class)->handle($person);

    kvittoRadera($person);

    kvittoSidan([]);
});

it('ger attachments men inte items för en bilaga i inboxen', function () {
    $person = User::factory()->create();
    $konto = raderingsytaEgetKonto($person);
    $item = app(ResolveInbox::class)->handle($person);
    Attachment::factory()->create(['item_id' => $item->id, 'billed_account_id' => $konto->id]);

    kvittoRadera($person);

    kvittoSidan(['attachments' => true]);
});

it('ger ingen attachments-rad för bilagor i någon annans container', function () {
    $person = User::factory()->create();
    raderingsytaEgetKonto($person);
    $delat = raderingsytaDelatKonto($person);
    $item = Item::factory()->create(['container_id' => raderingsytaContainer($delat)->id]);
    Attachment::factory()->create([
        'item_id' => $item->id,
        'billed_account_id' => $delat->id,
        'uploaded_by_user_id' => $person->id,
    ]);

    kvittoRadera($person);

    kvittoSidan(['left_accounts' => true]);
});

it('bär bara ja och nej i sessionens underlag', function () {
    $person = User::factory()->create();
    raderingsytaEgetKonto($person);

    kvittoRadera($person);

    $underlag = session('user_deletion_receipt');

    expect($underlag)->toBeArray()->not->toBeEmpty();

    foreach ($underlag as $värde) {
        expect($värde)->toBeBool();
    }
});

it('skickar en omladdning och ett direkt besök till startsidan', function () {
    get('/account-deleted')->assertStatus(302)->assertRedirect('/');

    $person = User::factory()->create();
    raderingsytaEgetKonto($person);

    kvittoRadera($person);

    get('/account-deleted')->assertOk();
    get('/account-deleted')->assertStatus(302)->assertRedirect('/');
});

it('leder aldrig till sidan vid spärr, saknad bekräftelse eller ogiltig länk', function () {
    $person = User::factory()->create();
    $konto = raderingsytaEgetKonto($person);

    actingAs($person);
    $länk = raderingsytaBegär($person);

    // Saknad bekräftelse: en medlem i en delad container.
    beviljaAccess(raderingsytaContainer($konto), User::factory()->create(), 'read', 'managed');
    post($länk)->assertSessionHasErrors('confirm_warnings')->assertSessionMissing('user_deletion_receipt');
    get('/account-deleted')->assertRedirect('/');

    // Spärrad radering.
    LegalHold::factory()->create(['account_id' => $konto->id]);
    post($länk, ['confirm_warnings' => true])
        ->assertRedirect(route('settings.delete-user.confirm', ['token' => basename($länk)]))
        ->assertSessionMissing('user_deletion_receipt');
    get('/account-deleted')->assertRedirect('/');

    // Ogiltig länk.
    post(route('settings.delete-user.destroy', ['token' => Str::random(64)]))
        ->assertNotFound()
        ->assertSessionMissing('user_deletion_receipt');
    get('/account-deleted')->assertRedirect('/');

    expect(Account::query()->whereKey($konto->id)->exists())->toBeTrue();
});

it('låter en annan inloggad vara inloggad och se samma sida', function () {
    $person = User::factory()->create();
    raderingsytaEgetKonto($person);

    actingAs($person);
    $länk = raderingsytaBegär($person);

    $annan = User::factory()->create();
    actingAs($annan);

    post($länk)->assertRedirect('/account-deleted');
    kvittoSidan([]);
    assertAuthenticatedAs($annan);
});

it('svarar med noindex och no-store', function () {
    $person = User::factory()->create();
    raderingsytaEgetKonto($person);

    kvittoRadera($person);

    $svar = get('/account-deleted')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertSee('<meta name="robots" content="noindex">', false);

    expect($svar->headers->get('Cache-Control'))->toContain('no-store');
});

it('har ingen automatisk vidarekoppling och stänger av animationen vid reducerad rörelse', function () {
    $kod = File::get(resource_path('js/pages/Settings/UserDeleted.vue'));

    expect($kod)->not->toContain('setTimeout');
    expect($kod)->not->toContain('setInterval');
    expect($kod)->not->toContain('router.');
    expect($kod)->not->toContain('location');
    expect($kod)->toContain('index * 500');
    expect($kod)->toMatch('/@media \(prefers-reduced-motion: reduce\) \{\s*\.receipt-row \{\s*animation: none;/');
});

it('bär texterna ordagrant på båda språken och inget user-deleted-besked', function () {
    $texter = [
        'heading' => ['Your account has been deleted', 'Ditt konto är raderat'],
        'attachments' => ['Attachments deleted', 'Bilagor raderade'],
        'items' => ['Items deleted', 'Objekt raderade'],
        'containers' => ['Containers deleted', 'Containrar raderade'],
        'account' => ['Account closed', 'Kontot stängt'],
        'subscription' => ['Your subscription is being cancelled. You will not be charged again.', 'Ditt abonnemang avslutas. Inget mer dras.'],
        'left_accounts' => ['Accounts you shared with others are still there, without you.', 'Konton du delade med andra finns kvar, utan dig.'],
        'shared_content' => ['Anything you added to containers that others shared with you stays with them.', 'Det du har lagt till i containrar som andra delat med dig finns kvar hos dem.'],
        'thanks' => ['Thank you for the time together.', 'Tack för tiden tillsammans.'],
        'home' => ['Go to the start page', 'Till startsidan'],
    ];

    foreach ($texter as $nyckel => [$en, $sv]) {
        expect(Lang::get("ui.settings.security.deleted.{$nyckel}", [], 'en'))->toBe($en);
        expect(Lang::get("ui.settings.security.deleted.{$nyckel}", [], 'sv'))->toBe($sv);
    }

    expect(Lang::has('ui.flash.user-deleted', 'en', false))->toBeFalse();
    expect(Lang::has('ui.flash.user-deleted', 'sv', false))->toBeFalse();
});
