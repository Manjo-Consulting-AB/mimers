<?php

use App\Actions\TrustedContact\AddTrustedContact;
use App\Actions\TrustedContact\RecentLogin;
use App\Actions\TrustedContact\RevokeTrustedContact;
use App\Actions\TrustedContact\UpdateTrustedContact;
use App\Actions\User\DeleteUser;
use App\Exceptions\Api\ApiException;
use App\Models\Account;
use App\Models\Container;
use App\Models\SecurityLog;
use App\Models\TrustedContact;
use App\Models\User;
use App\Notifications\TrustedContactChangedNotification;
use App\Notifications\TrustedContactInvitationNotification;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\post;
use function Pest\Laravel\withoutVite;

/*
 * M119 · Att utse en betrodd kontakt (issue 588 · GitHub #2013). Se
 * [[ADR-0112 Konto efter dödsfall]] § 2, [[Konton och åtkomst]]
 * § trusted_contact och [[ADR-0054 Inboxen]] § 2.
 *
 * Varje "Klart när"-punkt har ett namngivet prov här:
 *
 *  - en sjätte kontakt nekas,
 *  - inboxen kan inte väljas, varken med `selected` eller genom att räknas in
 *    i `all`,
 *  - en ändring utan nyligen bekräftad inloggning nekas; med den skickas
 *    mejlet och `trusted_contact.added` skrivs,
 *  - en icke accepterad kontakt har `contact_user_id = NULL`, och accepten
 *    kräver verifierad e-post,
 *  - `transfer` till två kontakter för samma container nekas med
 *    `trusted_contact.transfer_conflict`,
 *  - kontakten kan avböja från sin egen säkerhetssida,
 *  - `DeleteUser`/`DeleteAccount` lämnar inga rader kvar.
 *
 * Hjälparna har prefixet `betrodd` — Pests funktioner är globala och hela
 * sviten körs i en process.
 */

beforeEach(function () {
    withoutVite();
});

/**
 * Ett konto med sin enda person som ägare.
 *
 * @return array{0: Account, 1: User}
 */
function betroddKonto(string $epost = 'agare@example.com', string $namn = 'Hemmet'): array
{
    $konto = Account::factory()->create(['name' => $namn]);
    $agare = User::factory()->create(['email' => $epost, 'name' => 'Ägaren']);
    $konto->users()->attach($agare, ['role' => 'owner']);

    return [$konto, $agare];
}

/**
 * Sessionsstämpeln som gör inloggningen "nyligen bekräftad" för
 * App\Actions\TrustedContact\RecentLogin, se [[ADR-0112 Konto efter
 * dödsfall]] § 2. Stämpeln skrivs av App\Listeners\RecordSessionLogin vid
 * en riktig inloggning; här sätts den direkt i testet.
 *
 * @return array<string, int>
 */
function betroddInloggning(?DateTimeInterface $när = null): array
{
    return [RecentLogin::SESSION_KEY => ($när ?? now())->getTimestamp()];
}

function betroddContainer(Account $konto, string $namn = 'Båten'): Container
{
    return Container::factory()->for($konto, 'account')->create(['name' => $namn]);
}

/**
 * Inboxen är en container med `inbox_user_id` — det ENDA som gör den till en
 * inbox (ADR-0054 § 1). Kolumnen är inte massassignbar, så den sätts
 * uttryckligen.
 */
function betroddInbox(Account $konto, User $user): Container
{
    $inbox = Container::factory()->for($konto, 'account')->create(['name' => 'Inbox']);
    $inbox->inbox_user_id = $user->id;
    $inbox->save();

    return $inbox;
}

/**
 * @param  array<string, mixed>  $over
 * @return array<string, mixed>
 */
function betroddPayload(array $over = []): array
{
    return array_merge([
        'email' => 'kontakt@example.com',
        'scope' => TrustedContact::SCOPE_ALL,
        'permission' => TrustedContact::PERMISSION_READ,
        'wait_days' => 30,
    ], $over);
}

/**
 * Tokenet ur inbjudningsmejlets URL. Sista segmentet är klartexttokenet —
 * det enda stället det finns.
 */
function betroddTokenUrUrl(string $url): string
{
    $sokvag = (string) parse_url($url, PHP_URL_PATH);

    return basename($sokvag);
}

it('nekar en sjätte levande kontakt', function () {
    [$konto, $agare] = betroddKonto();

    foreach (range(1, 5) as $nummer) {
        TrustedContact::factory()->create([
            'account_id' => $konto->id,
            'email' => "kontakt{$nummer}@example.com",
        ]);
    }

    actingAs($agare)
        ->withSession(betroddInloggning())
        ->post('/settings/security/trusted-contacts', betroddPayload(['email' => 'sjatte@example.com']))
        ->assertSessionHasErrors('trusted_contact');

    expect(TrustedContact::query()->whereNull('revoked_at')->count())->toBe(5);
});

it('räknar inte en återkallad kontakt mot taket', function () {
    [$konto, $agare] = betroddKonto();

    foreach (range(1, 4) as $nummer) {
        TrustedContact::factory()->create([
            'account_id' => $konto->id,
            'email' => "kontakt{$nummer}@example.com",
        ]);
    }

    TrustedContact::factory()->revoked()->create([
        'account_id' => $konto->id,
        'email' => 'borttagen@example.com',
    ]);

    Notification::fake();

    actingAs($agare)
        ->withSession(betroddInloggning())
        ->post('/settings/security/trusted-contacts', betroddPayload(['email' => 'femte@example.com']))
        ->assertRedirect();

    expect(TrustedContact::query()->whereNull('revoked_at')->count())->toBe(5);
});

it('låter inte inboxen väljas med omfånget selected', function () {
    [$konto, $agare] = betroddKonto();
    $inbox = betroddInbox($konto, $agare);

    Notification::fake();

    actingAs($agare)
        ->withSession(betroddInloggning())
        ->post('/settings/security/trusted-contacts', betroddPayload([
            'scope' => TrustedContact::SCOPE_SELECTED,
            'containers' => [$inbox->ulid],
        ]))
        ->assertSessionHasErrors('trusted_contact');

    expect(TrustedContact::query()->count())->toBe(0);
});

it('räknar aldrig in inboxen i omfånget all', function () {
    [$konto, $agare] = betroddKonto();
    $inbox = betroddInbox($konto, $agare);
    $bat = betroddContainer($konto, 'Båten');

    Notification::fake();

    actingAs($agare)
        ->withSession(betroddInloggning())
        ->post('/settings/security/trusted-contacts', betroddPayload(['scope' => TrustedContact::SCOPE_ALL]))
        ->assertRedirect();

    $kontakt = TrustedContact::query()->firstOrFail();
    $namn = $kontakt->containersInScope()->pluck('name')->all();

    expect($namn)->toBe([$bat->name])
        ->and($namn)->not->toContain($inbox->name);
});

it('nekar en kontakt utan nyligen bekräftad inloggning', function () {
    [, $agare] = betroddKonto();

    Notification::fake();

    actingAs($agare)
        ->post('/settings/security/trusted-contacts', betroddPayload())
        ->assertSessionHasErrors('trusted_contact');

    expect(TrustedContact::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

it('nekar en inloggning som bara finns i säkerhetsloggen', function () {
    [, $agare] = betroddKonto();

    // En färsk auth.login-rad räcker inte. Stämpeln hör till sessionen som
    // gör ändringen, och den här sessionen har ingen — som en inloggning
    // från en annan enhet.
    SecurityLog::factory()->create([
        'user_id' => $agare->id,
        'account_id' => null,
        'action' => SecurityLog::ACTION_LOGIN,
        'created_at' => now(),
    ]);

    Notification::fake();

    actingAs($agare)
        ->post('/settings/security/trusted-contacts', betroddPayload())
        ->assertSessionHasErrors('trusted_contact');

    expect(TrustedContact::query()->count())->toBe(0);
});

it('nekar en inloggning som är äldre än fönstret', function () {
    [, $agare] = betroddKonto();

    Notification::fake();

    actingAs($agare)
        ->withSession(betroddInloggning(now()->subMinutes(30)))
        ->post('/settings/security/trusted-contacts', betroddPayload())
        ->assertSessionHasErrors('trusted_contact');

    expect(TrustedContact::query()->count())->toBe(0);
});

it('släpper igenom en färsk sessionsstämpel', function () {
    [, $agare] = betroddKonto();

    Notification::fake();

    actingAs($agare)
        ->withSession(betroddInloggning(now()->subMinutes(14)))
        ->post('/settings/security/trusted-contacts', betroddPayload())
        ->assertRedirect();

    expect(TrustedContact::query()->count())->toBe(1);
});

it('stämplar sessionen vid en riktig inloggning', function () {
    User::factory()->create(['email' => 'inloggad@example.com']);

    post('/login', ['email' => 'inloggad@example.com', 'password' => 'password'])
        ->assertSessionHas(RecentLogin::SESSION_KEY);
});

it('lägger till kontakten, mejlar adressen, kvitterar till ägaren och loggar added', function () {
    [$konto, $agare] = betroddKonto();

    Notification::fake();

    actingAs($agare)
        ->withSession(betroddInloggning())
        ->post('/settings/security/trusted-contacts', betroddPayload([
            'email' => 'kontakt@example.com',
            'permission' => TrustedContact::PERMISSION_TRANSFER,
            'wait_days' => 14,
        ]))
        ->assertRedirect();

    $kontakt = TrustedContact::query()->firstOrFail();

    expect($kontakt->account_id)->toBe($konto->id)
        ->and($kontakt->contact_user_id)->toBeNull()
        ->and($kontakt->email)->toBe('kontakt@example.com')
        ->and($kontakt->token_hash)->not->toBeNull()
        ->and($kontakt->permission)->toBe(TrustedContact::PERMISSION_TRANSFER)
        ->and($kontakt->wait_days)->toBe(14)
        ->and($kontakt->revoked_at)->toBeNull();

    // Loggen: åtgärden, kontot och personen — aldrig adressen.
    $logg = SecurityLog::query()
        ->where('action', SecurityLog::ACTION_TRUSTED_CONTACT_ADDED)
        ->firstOrFail();

    expect($logg->account_id)->toBe($konto->id)
        ->and($logg->user_id)->toBe($agare->id)
        ->and($logg->meta['trusted_contact'])->toBe($kontakt->ulid)
        ->and(json_encode($logg->meta))->not->toContain('kontakt@example.com');

    Notification::assertSentTo($agare, TrustedContactChangedNotification::class);

    Notification::assertSentOnDemand(
        TrustedContactInvitationNotification::class,
        function (TrustedContactInvitationNotification $notis, array $kanaler, AnonymousNotifiable $mottagare): bool {
            expect($mottagare->routes['mail'])->toBe('kontakt@example.com')
                ->and($notis->url)->toStartWith(rtrim((string) config('app.url'), '/').'/trusted-contacts/invitations/')
                ->and(strlen(betroddTokenUrUrl($notis->url)))->toBe(64)
                ->and($notis->owner)->toBe('Ägaren')
                ->and($notis->account)->toBe('Hemmet');

            return true;
        },
    );
});

it('kräver nyligen bekräftad inloggning också när kontakten ändras och tas bort', function () {
    [$konto, $agare] = betroddKonto();
    $kontakt = TrustedContact::factory()->create(['account_id' => $konto->id]);

    actingAs($agare)
        ->patch("/settings/security/trusted-contacts/{$kontakt->ulid}", [
            'scope' => TrustedContact::SCOPE_ALL,
            'permission' => TrustedContact::PERMISSION_READ,
            'wait_days' => 7,
        ])
        ->assertSessionHasErrors('trusted_contact');

    actingAs($agare)
        ->delete("/settings/security/trusted-contacts/{$kontakt->ulid}")
        ->assertSessionHasErrors('trusted_contact');

    expect($kontakt->refresh()->wait_days)->toBe(30)
        ->and($kontakt->revoked_at)->toBeNull();
});

it('ändrar kontakten, loggar added och mejlar ägaren', function () {
    [$konto, $agare] = betroddKonto();

    $kontakt = TrustedContact::factory()->create([
        'account_id' => $konto->id,
        'email' => 'kontakt@example.com',
        'permission' => TrustedContact::PERMISSION_READ,
        'wait_days' => 30,
    ]);

    Notification::fake();

    actingAs($agare)
        ->withSession(betroddInloggning())
        ->patch("/settings/security/trusted-contacts/{$kontakt->ulid}", [
            'scope' => TrustedContact::SCOPE_SELECTED,
            'permission' => TrustedContact::PERMISSION_READ,
            'wait_days' => 60,
            'containers' => [betroddContainer($konto, 'Båten')->ulid],
        ])
        ->assertRedirect();

    expect($kontakt->refresh()->wait_days)->toBe(60)
        ->and($kontakt->scope)->toBe(TrustedContact::SCOPE_SELECTED)
        ->and($kontakt->containers)->toHaveCount(1);

    expect(SecurityLog::query()->where('action', SecurityLog::ACTION_TRUSTED_CONTACT_ADDED)->exists())->toBeTrue();

    Notification::assertSentTo($agare, TrustedContactChangedNotification::class);
});

it('svarar 404 när en återkallad kontakt ändras', function () {
    [$konto, $agare] = betroddKonto();

    $kontakt = TrustedContact::factory()->revoked()->create(['account_id' => $konto->id]);

    actingAs($agare)
        ->withSession(betroddInloggning())
        ->patch("/settings/security/trusted-contacts/{$kontakt->ulid}", [
            'scope' => TrustedContact::SCOPE_ALL,
            'permission' => TrustedContact::PERMISSION_READ,
            'wait_days' => 7,
        ])
        ->assertNotFound();
});

it('kastar resource.not_found när kontakten återkallats under låset', function () {
    [$konto, $agare] = betroddKonto();

    // Kontrollern hade kunnat se raden som levande; actionen läser om den
    // under låset och ser återkallelsen.
    $kontakt = TrustedContact::factory()->revoked()->create(['account_id' => $konto->id]);

    try {
        app(UpdateTrustedContact::class)->handle($agare, $konto, $kontakt, [
            'scope' => TrustedContact::SCOPE_ALL,
            'permission' => TrustedContact::PERMISSION_READ,
            'wait_days' => 7,
            'containers' => [],
        ]);

        expect(true)->toBeFalse('en återkallad rad skulle ha kastat');
    } catch (ApiException $undantag) {
        expect($undantag->errorCode())->toBe('resource.not_found');
    }
});

it('läser bara containrar som hör till kontaktens konto', function () {
    [$konto, $agare] = betroddKonto();
    [$annatKonto] = betroddKonto('annan@example.com', 'Annat');

    $egen = betroddContainer($konto, 'Egen');
    $frammande = betroddContainer($annatKonto, 'Främmande');

    $kontakt = User::factory()->create(['email' => 'kontakt@example.com']);
    $rad = TrustedContact::factory()->accepted($kontakt)->create([
        'account_id' => $konto->id,
        'scope' => TrustedContact::SCOPE_SELECTED,
    ]);

    // En pivotrad kan i teorin peka utanför kontot; läsningen ska filtrera
    // bort den i stället för att visa en främmande container.
    $rad->containers()->attach([$egen->id, $frammande->id]);

    expect($rad->containersInScope()->pluck('ulid')->all())->toBe([$egen->ulid]);

    actingAs($agare)
        ->get('/settings/security')
        ->assertInertia(fn (AssertableInertia $sida) => $sida
            ->where('trustedContacts.contacts.0.containers', [$egen->ulid])
        );

    actingAs($kontakt)
        ->get('/settings/security')
        ->assertInertia(fn (AssertableInertia $sida) => $sida
            ->where('trustedContactOf.0.containers', ['Egen'])
        );
});

it('visar bara containrar från kontaktens konto på inbjudningssidan', function () {
    [$konto] = betroddKonto();
    [$annatKonto] = betroddKonto('annan@example.com', 'Annat');

    $egen = betroddContainer($konto, 'Egen');
    $frammande = betroddContainer($annatKonto, 'Främmande');

    $rad = TrustedContact::factory()->create([
        'account_id' => $konto->id,
        'email' => 'kontakt@example.com',
        'scope' => TrustedContact::SCOPE_SELECTED,
        'token_hash' => hash('sha256', 'tokentoken'),
    ]);
    $rad->containers()->attach([$egen->id, $frammande->id]);

    $mottagare = User::factory()->create(['email' => 'kontakt@example.com']);

    actingAs($mottagare)
        ->withSession(['trusted_contact_invitation' => 'tokentoken'])
        ->get('/trusted-contacts/invitations')
        ->assertInertia(fn (AssertableInertia $sida) => $sida
            ->where('state', 'ready')
            ->where('invitation.containers', ['Egen'])
        );
});

it('nekar transfer till en container som redan har en levande transfer-kontakt', function () {
    [$konto, $agare] = betroddKonto();
    $container = betroddContainer($konto, 'Båten');

    $forsta = TrustedContact::factory()->create([
        'account_id' => $konto->id,
        'permission' => TrustedContact::PERMISSION_TRANSFER,
        'scope' => TrustedContact::SCOPE_SELECTED,
    ]);
    $forsta->containers()->attach($container);

    Notification::fake();

    actingAs($agare)
        ->withSession(betroddInloggning())
        ->post('/settings/security/trusted-contacts', betroddPayload([
            'email' => 'andra@example.com',
            'permission' => TrustedContact::PERMISSION_TRANSFER,
            'scope' => TrustedContact::SCOPE_SELECTED,
            'containers' => [$container->ulid],
        ]))
        ->assertSessionHasErrors('trusted_contact');

    expect(TrustedContact::query()->count())->toBe(1);
});

it('använder felkoden trusted_contact.transfer_conflict för krocken', function () {
    [$konto, $agare] = betroddKonto();
    $container = betroddContainer($konto, 'Båten');

    $forsta = TrustedContact::factory()->create([
        'account_id' => $konto->id,
        'permission' => TrustedContact::PERMISSION_TRANSFER,
        'scope' => TrustedContact::SCOPE_SELECTED,
    ]);
    $forsta->containers()->attach($container);

    try {
        app(AddTrustedContact::class)->handle($agare, $konto, [
            'email' => 'andra@example.com',
            'scope' => TrustedContact::SCOPE_SELECTED,
            'permission' => TrustedContact::PERMISSION_TRANSFER,
            'wait_days' => 30,
            'containers' => [$container->ulid],
        ]);

        expect(true)->toBeFalse('en transferkrock skulle ha kastat');
    } catch (ApiException $undantag) {
        expect($undantag->errorCode())->toBe('trusted_contact.transfer_conflict');
    }
});

it('låter read till flera kontakter överlappa', function () {
    [$konto, $agare] = betroddKonto();
    $container = betroddContainer($konto, 'Båten');

    $forsta = TrustedContact::factory()->create([
        'account_id' => $konto->id,
        'permission' => TrustedContact::PERMISSION_READ,
        'scope' => TrustedContact::SCOPE_SELECTED,
    ]);
    $forsta->containers()->attach($container);

    $andra = app(AddTrustedContact::class)->handle($agare, $konto, [
        'email' => 'andra@example.com',
        'scope' => TrustedContact::SCOPE_SELECTED,
        'permission' => TrustedContact::PERMISSION_READ,
        'wait_days' => 30,
        'containers' => [$container->ulid],
    ]);

    expect($andra->exists)->toBeTrue();
});

it('visar vems kontakt man blir innan man accepterar', function () {
    [$konto, $agare] = betroddKonto('agare@example.com', 'Hemmet');
    $kontakt = TrustedContact::factory()->create([
        'account_id' => $konto->id,
        'email' => 'kontakt@example.com',
    ]);
    $mottagare = User::factory()->create(['email' => 'kontakt@example.com']);

    $token = 'tokentoken';
    $kontakt->token_hash = hash('sha256', $token);
    $kontakt->save();

    actingAs($mottagare)
        ->withSession(['trusted_contact_invitation' => $token])
        ->get('/trusted-contacts/invitations')
        ->assertInertia(fn (AssertableInertia $sida) => $sida
            ->where('state', 'ready')
            ->where('invitation.owner', 'Ägaren')
            ->where('invitation.account', 'Hemmet')
        );
});

it('visar mismatch för en annan adress', function () {
    [$konto] = betroddKonto();
    TrustedContact::factory()->create([
        'account_id' => $konto->id,
        'email' => 'kontakt@example.com',
        'token_hash' => hash('sha256', 'tokentoken'),
    ]);

    $annan = User::factory()->create(['email' => 'annan@example.com']);

    actingAs($annan)
        ->withSession(['trusted_contact_invitation' => 'tokentoken'])
        ->get('/trusted-contacts/invitations')
        ->assertInertia(fn (AssertableInertia $sida) => $sida->where('state', 'mismatch'));
});

it('visar unavailable utan token i sessionen', function () {
    $annan = User::factory()->create();

    actingAs($annan)
        ->get('/trusted-contacts/invitations')
        ->assertInertia(fn (AssertableInertia $sida) => $sida->where('state', 'unavailable'));
});

it('accepterar först med verifierad e-post och nollar inbjudningskolumnerna', function () {
    [$konto, $agare] = betroddKonto();
    $kontakt = TrustedContact::factory()->create([
        'account_id' => $konto->id,
        'email' => 'kontakt@example.com',
        'token_hash' => hash('sha256', 'tokentoken'),
    ]);

    $mottagare = User::factory()->unverified()->create(['email' => 'kontakt@example.com']);

    actingAs($mottagare)
        ->withSession(['trusted_contact_invitation' => 'tokentoken'])
        ->post('/trusted-contacts/invitations/accept')
        ->assertSessionHasErrors('invitation');

    expect($kontakt->refresh()->contact_user_id)->toBeNull()
        ->and($kontakt->email)->toBe('kontakt@example.com');

    // Samma person verifierar sin adress och försöker igen.
    $mottagare->forceFill(['email_verified_at' => now()])->save();

    actingAs($mottagare)
        ->withSession(['trusted_contact_invitation' => 'tokentoken'])
        ->post('/trusted-contacts/invitations/accept')
        ->assertRedirect('/settings/security');

    $kontakt->refresh();

    expect($kontakt->contact_user_id)->toBe($mottagare->id)
        ->and($kontakt->accepted_at)->not->toBeNull()
        ->and($kontakt->email)->toBeNull()
        ->and($kontakt->token_hash)->toBeNull();

    // Samma token går inte att acceptera igen.
    actingAs($mottagare)
        ->withSession(['trusted_contact_invitation' => 'tokentoken'])
        ->post('/trusted-contacts/invitations/accept')
        ->assertSessionHasErrors('invitation');
});

it('låter mottagaren avböja inbjudan från mejlets sida', function () {
    [$konto] = betroddKonto();
    $kontakt = TrustedContact::factory()->create([
        'account_id' => $konto->id,
        'email' => 'kontakt@example.com',
        'token_hash' => hash('sha256', 'tokentoken'),
    ]);

    $mottagare = User::factory()->create(['email' => 'kontakt@example.com']);

    Notification::fake();

    actingAs($mottagare)
        ->withSession(['trusted_contact_invitation' => 'tokentoken'])
        ->post('/trusted-contacts/invitations/decline')
        ->assertRedirect('/settings/security');

    expect($kontakt->refresh()->revoked_at)->not->toBeNull();

    expect(SecurityLog::query()
        ->where('action', SecurityLog::ACTION_TRUSTED_CONTACT_REMOVED)
        ->where('meta->reason', RevokeTrustedContact::REASON_INVITATION_DECLINED)
        ->exists())->toBeTrue();
});

it('låter kontakten avböja från sin egen säkerhetssida och sätter revoked_at', function () {
    [$konto] = betroddKonto();
    $kontakt = User::factory()->create(['email' => 'kontakt@example.com']);
    $rad = TrustedContact::factory()->accepted($kontakt)->create([
        'account_id' => $konto->id,
        'permission' => TrustedContact::PERMISSION_READ,
    ]);

    // Ingen inloggningsrad i säkerhetsloggen: ett avböjande är ingen känslig
    // ändring och ska inte kräva en färsk inloggning.
    actingAs($kontakt)
        ->delete("/settings/security/trusted-contacts/{$rad->ulid}")
        ->assertRedirect();

    expect($rad->refresh()->revoked_at)->not->toBeNull();

    expect(SecurityLog::query()
        ->where('action', SecurityLog::ACTION_TRUSTED_CONTACT_REMOVED)
        ->where('meta->reason', RevokeTrustedContact::REASON_CONTACT_DECLINED)
        ->exists())->toBeTrue();
});

it('låter ägaren ta bort kontakten och skriver removed', function () {
    [$konto, $agare] = betroddKonto();

    $kontakt = User::factory()->create(['email' => 'kontakt@example.com']);
    $rad = TrustedContact::factory()->accepted($kontakt)->create(['account_id' => $konto->id]);

    Notification::fake();

    actingAs($agare)
        ->withSession(betroddInloggning())
        ->delete("/settings/security/trusted-contacts/{$rad->ulid}")
        ->assertRedirect();

    expect($rad->refresh()->revoked_at)->not->toBeNull();

    expect(SecurityLog::query()
        ->where('action', SecurityLog::ACTION_TRUSTED_CONTACT_REMOVED)
        ->where('meta->reason', RevokeTrustedContact::REASON_OWNER_REMOVED)
        ->exists())->toBeTrue();

    Notification::assertSentTo($agare, TrustedContactChangedNotification::class);
});

it('lämnar inga rader kvar när kontaktens person raderas', function () {
    [$konto] = betroddKonto();
    $kontakt = User::factory()->create(['email' => 'kontakt@example.com']);

    $rad = TrustedContact::factory()->accepted($kontakt)->create(['account_id' => $konto->id]);
    $rad->containers()->attach(betroddContainer($konto, 'Båten'));

    app(DeleteUser::class)->handle($kontakt);

    expect(DB::table('trusted_contact')->where('contact_user_id', $kontakt->id)->count())->toBe(0)
        ->and(DB::table('trusted_contact_container')->where('trusted_contact_id', $rad->id)->count())->toBe(0);
});

it('lämnar inga rader kvar när ägarens konto raderas', function () {
    [$konto, $agare] = betroddKonto();
    $kontakt = User::factory()->create(['email' => 'kontakt@example.com']);

    $rad = TrustedContact::factory()->accepted($kontakt)->create(['account_id' => $konto->id]);
    $rad->containers()->attach(betroddContainer($konto, 'Båten'));

    app(DeleteUser::class)->handle($agare);

    expect(DB::table('trusted_contact')->where('account_id', $konto->id)->count())->toBe(0);
});

it('ger redigeringsformuläret en ny nyckel per kontakt', function () {
    $källa = file_get_contents(resource_path('js/components/Settings/TrustedContactSection.vue'));

    // Formuläret initierar `useForm` en gång. Utan `:key` återanvänder Vue
    // samma instans när ägaren går från Edit på kontakt A till Edit på B, och
    // B sparas då med A:s omfång, behörighet och väntetid.
    expect(preg_match('/<TrustedContactForm\s+v-if="editingContact"(?<tag>[^>]*)>/s', $källa, $träff))->toBe(1)
        ->and($träff['tag'])->toContain(':key="editingContact.ulid"');
});

it('visar ägarens kontakter och kontaktens egen rad på säkerhetssidan', function () {
    [$konto, $agare] = betroddKonto();
    $kontakt = User::factory()->create(['email' => 'kontakt@example.com', 'name' => 'Kontakten']);

    TrustedContact::factory()->accepted($kontakt)->create([
        'account_id' => $konto->id,
        'permission' => TrustedContact::PERMISSION_TRANSFER,
    ]);

    actingAs($agare)
        ->get('/settings/security')
        ->assertInertia(fn (AssertableInertia $sida) => $sida
            ->where('trustedContacts.contacts.0.name', 'Kontakten')
            ->where('trustedContacts.contacts.0.permission', 'transfer')
            ->where('trustedContacts.max', 5)
        );

    actingAs($kontakt)
        ->get('/settings/security')
        ->assertInertia(fn (AssertableInertia $sida) => $sida
            ->where('trustedContactOf.0.owner', 'Ägaren')
            ->where('trustedContactOf.0.account', 'Hemmet')
        );
});
