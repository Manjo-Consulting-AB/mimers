<?php

use App\Actions\TrustedContact\ExecuteTrustedContactRequest;
use App\Actions\TrustedContact\RejectTrustedContactRequest;
use App\Console\ExecutesTrustedContactRequests;
use App\Exceptions\Api\ApiException;
use App\Mail\NotificationMail;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\EstateCase;
use App\Models\Notification as NotificationModel;
use App\Models\NotificationDelivery;
use App\Models\OwnershipTransfer;
use App\Models\Passkey;
use App\Models\SecurityLog;
use App\Models\TrustedContact;
use App\Models\TrustedContactRequest;
use App\Models\UsageCounter;
use App\Models\User;
use App\Models\WebhookEndpoint;
use App\Notifications\TrustedContactRequestDecidedNotification;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\Facades\URL;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travel;
use function Pest\Laravel\travelTo;
use function Pest\Laravel\withoutVite;

/*
 * M119 · Begäran och verkställigheten (issue 589 · GitHub #2014). Se
 * [[ADR-0112 Konto efter dödsfall]] § 3–5 och § 8, [[Konton och åtkomst]]
 * § trusted_contact_request och [[ADR-0092 Tvåfaktor som krav för delade
 * containrar]].
 *
 * Varje "Klart när"-punkt har ett namngivet prov här:
 *
 *  - en kontakt utan bekräftad tvåfaktor och utan passkey-session kan inte
 *    begära,
 *  - användaren får besked direkt, påminnelser var sjunde dag och en sista
 *    ett dygn före `due_at`,
 *  - en begäran där användaren varit aktiv efter `requested_at` verkställs
 *    inte utan går till `awaiting_approval`,
 *  - en nekad kontakt kan begära igen tidigast efter 30 dagar,
 *  - en `transfer` som inte ryms i kvoten blir `blocked_by_quota` och går att
 *    försöka igen,
 *  - en verkställd `transfer` skriver `container.transferred` med
 *    `meta.via = 'trusted_contact'` och ger ingen bonus; en verkställd `read`
 *    skapar en `container_access` med `read`,
 *  - en öppen invändning i ett `estate_case` stoppar verkställigheten.
 *
 * Hjälparna har prefixet `begaran` — Pests funktioner är globala och hela
 * sviten körs i en process.
 */

beforeEach(function () {
    withoutVite();
});

/**
 * Ett ägarkonto med sin enda person som ägare.
 *
 * @return array{0: Account, 1: User}
 */
function begaranKonto(string $namn = 'Hemmet', string $epost = 'agare@example.com'): array
{
    $konto = Account::factory()->create(['name' => $namn]);
    $agare = User::factory()->create(['email' => $epost, 'name' => 'Ägaren']);
    $konto->users()->attach($agare, ['role' => 'owner']);

    return [$konto, $agare];
}

/**
 * En person med ett eget personkonto — mottagaren av ett ägarbyte.
 *
 * @return array{0: User, 1: Account}
 */
function begaranPerson(string $namn = 'Kontakten', string $epost = 'kontakt@example.com'): array
{
    $person = User::factory()->create(['email' => $epost, 'name' => $namn]);
    $konto = Account::factory()->create(['name' => $namn.'s konto']);
    $konto->users()->attach($person, ['role' => 'owner']);

    return [$person, $konto];
}

function begaranTotp(User $user): User
{
    $user->forceFill(['totp_confirmed_at' => now()])->save();

    return $user;
}

/**
 * En accepterad betrodd kontakt.
 */
function begaranKontakt(
    Account $konto,
    User $person,
    string $permission = TrustedContact::PERMISSION_READ,
    int $waitDays = 30,
): TrustedContact {
    return TrustedContact::factory()
        ->accepted($person)
        ->create([
            'account_id' => $konto->id,
            'permission' => $permission,
            'wait_days' => $waitDays,
        ]);
}

function begaranContainer(Account $konto, string $namn = 'Båten'): Container
{
    return Container::factory()->for($konto, 'account')->create(['name' => $namn]);
}

function begaranKörJobbet(): void
{
    app(ExecutesTrustedContactRequests::class)->handle();
}

it('nekar en kontakt utan bekräftad tvåfaktor och utan passkey-session', function () {
    [$konto] = begaranKonto();
    [$person] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person);

    actingAs($person)
        ->post("/settings/security/trusted-contacts/{$kontakt->ulid}/request")
        ->assertSessionHasErrors('trusted_contact');

    expect(TrustedContactRequest::query()->count())->toBe(0);
});

it('tillåter en begäran med bekräftad tvåfaktor', function () {
    [$konto] = begaranKonto();
    [$person] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person);
    begaranTotp($person);

    actingAs($person)
        ->post("/settings/security/trusted-contacts/{$kontakt->ulid}/request")
        ->assertRedirect();

    $request = TrustedContactRequest::query()->sole();

    expect($request->status)->toBe(TrustedContactRequest::STATUS_PENDING)
        ->and($request->due_at->toDateString())->toBe(now()->addDays(30)->toDateString());

    expect(SecurityLog::query()
        ->where('action', SecurityLog::ACTION_TRUSTED_CONTACT_REQUESTED)
        ->exists())->toBeTrue();
});

it('tillåter en begäran i en passkey-session', function () {
    [$konto] = begaranKonto();
    [$person] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person);
    Passkey::factory()->for($person)->create();

    actingAs($person)
        ->withSession(['auth.method' => 'passkey'])
        ->post("/settings/security/trusted-contacts/{$kontakt->ulid}/request")
        ->assertRedirect();

    expect(TrustedContactRequest::query()->count())->toBe(1);
});

it('ger besked direkt i båda kanalerna', function () {
    [$konto] = begaranKonto();
    [$person] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person);
    begaranTotp($person);

    actingAs($person)
        ->post("/settings/security/trusted-contacts/{$kontakt->ulid}/request")
        ->assertRedirect();

    $notis = NotificationModel::query()
        ->where('type', NotificationModel::TYPE_TRUSTED_CONTACT_REQUESTED)
        ->where('payload->stage', 'requested')
        ->sole();

    expect($notis->user_id)->toBe($konto->users()->wherePivot('role', 'owner')->sole()->id)
        ->and($notis->deliveries()->pluck('channel')->sort()->values()->all())
        ->toBe([NotificationDelivery::CHANNEL_EMAIL, NotificationDelivery::CHANNEL_IN_APP]);
});

it('påminner var sjunde dag och en sista gång ett dygn före due_at', function () {
    [$konto] = begaranKonto();
    [$person] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person);

    $request = TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_PENDING,
        'requested_at' => now()->subDays(7),
        'due_at' => now()->addDays(23),
    ]);

    begaranKörJobbet();

    expect(NotificationModel::query()
        ->where('type', NotificationModel::TYPE_TRUSTED_CONTACT_REQUESTED)
        ->where('payload->stage', 'reminder')
        ->count())->toBe(1);

    // En vecka till: nästa påminnelse.
    travel(7)->days();
    begaranKörJobbet();

    expect(NotificationModel::query()
        ->where('type', NotificationModel::TYPE_TRUSTED_CONTACT_REQUESTED)
        ->where('payload->stage', 'reminder')
        ->count())->toBe(2);

    // Sista påminnelsen: inom ett dygn före due_at.
    travelTo($request->fresh()->due_at->copy()->subHours(20));
    begaranKörJobbet();

    expect(NotificationModel::query()
        ->where('type', NotificationModel::TYPE_TRUSTED_CONTACT_REQUESTED)
        ->where('payload->stage', 'final')
        ->count())->toBe(1);
});

it('verkställer inte när användaren varit aktiv efter begäran', function () {
    [$konto, $agare] = begaranKonto();
    $container = begaranContainer($konto);
    [$person, $personkonto] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person, TrustedContact::PERMISSION_TRANSFER);

    $request = TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_PENDING,
        'requested_at' => now()->subDays(30),
        'due_at' => now()->subMinute(),
    ]);

    // Aktiv EFTER begäran: livscykelns mått, samma kolumn.
    $agare->forceFill(['last_active_at' => now()->subMinute()])->save();

    begaranKörJobbet();

    expect($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_AWAITING_APPROVAL)
        ->and($container->fresh()->account_id)->toBe($konto->id)
        ->and(OwnershipTransfer::query()->count())->toBe(0);

    // Användaren kan fortfarande godkänna uttryckligen.
    actingAs($agare)
        ->post("/settings/security/trusted-contact-requests/{$request->ulid}/approve")
        ->assertRedirect();

    expect($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_EXECUTED)
        ->and($container->fresh()->account_id)->toBe($personkonto->id);
});

it('låter en nekad kontakt begära igen först efter 30 dagar', function () {
    [$konto, $agare] = begaranKonto();
    [$person] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person);
    begaranTotp($person);

    $request = TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_PENDING,
    ]);

    NotificationFacade::fake();

    actingAs($agare)
        ->post("/settings/security/trusted-contact-requests/{$request->ulid}/reject")
        ->assertRedirect();

    expect($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_REJECTED);

    NotificationFacade::assertSentTo($person, TrustedContactRequestDecidedNotification::class);

    // Inom cooldownen: nej.
    actingAs($person)
        ->post("/settings/security/trusted-contacts/{$kontakt->ulid}/request")
        ->assertSessionHasErrors('trusted_contact');

    expect(TrustedContactRequest::query()->count())->toBe(1);

    // Efter 30 dagar: ja.
    travel(31)->days();

    actingAs($person)
        ->post("/settings/security/trusted-contacts/{$kontakt->ulid}/request")
        ->assertRedirect();

    expect(TrustedContactRequest::query()->count())->toBe(2);
});

it('verkställer ett ägarbyte utan bonus och skriver via trusted_contact', function () {
    [$konto, $agare] = begaranKonto();
    $container = begaranContainer($konto);
    [$person, $personkonto] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person, TrustedContact::PERMISSION_TRANSFER);

    $request = TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_PENDING,
        'requested_at' => now()->subDays(30),
        'due_at' => now()->subMinute(),
    ]);

    // Inaktiv sedan länge: MAX(user.last_active_at) finns inte alls.
    $agare->forceFill(['last_active_at' => now()->subDays(60)])->save();

    NotificationFacade::fake();

    begaranKörJobbet();

    $request->refresh();

    expect($request->status)->toBe(TrustedContactRequest::STATUS_EXECUTED)
        ->and($request->executed_at)->not->toBeNull()
        ->and($container->fresh()->account_id)->toBe($personkonto->id)
        ->and($personkonto->fresh()->transfer_bonus_granted_at)->toBeNull();

    $transfer = OwnershipTransfer::query()->sole();

    expect($transfer->status)->toBe('accepted')
        ->and($transfer->grants_bonus)->toBeFalse();

    expect(AuditLog::query()
        ->where('action', AuditLog::ACTION_CONTAINER_TRANSFERRED)
        ->where('meta->via', ExecuteTrustedContactRequest::VIA)
        ->where('meta->pro_bonus_granted', false)
        ->exists())->toBeTrue();

    expect(SecurityLog::query()
        ->where('action', SecurityLog::ACTION_TRUSTED_CONTACT_EXECUTED)
        ->exists())->toBeTrue();

    NotificationFacade::assertSentTo($person, TrustedContactRequestDecidedNotification::class);
});

it('skapar en läsrätt med read och ägaren som granted_by', function () {
    [$konto, $agare] = begaranKonto();
    $container = begaranContainer($konto);
    [$person] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person, TrustedContact::PERMISSION_READ);

    $request = TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_PENDING,
        'requested_at' => now()->subDays(30),
        'due_at' => now()->subMinute(),
    ]);

    $agare->forceFill(['last_active_at' => now()->subDays(60)])->save();

    begaranKörJobbet();

    $access = ContainerAccess::query()->sole();

    expect($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_EXECUTED)
        ->and($access->container_id)->toBe($container->id)
        ->and($access->grantee_type)->toBe('user')
        ->and($access->grantee_id)->toBe($person->id)
        ->and($access->level)->toBe('read')
        ->and($access->granted_by_user_id)->toBe($agare->id);
});

it('blir blocked_by_quota och går att försöka igen', function () {
    [$konto, $agare] = begaranKonto();
    $container = begaranContainer($konto);
    [$person, $personkonto] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person, TrustedContact::PERMISSION_TRANSFER);
    begaranTotp($person);

    $agare->forceFill(['last_active_at' => now()->subDays(60)])->save();

    // Gratisplanen har ett containertak; räknaren står full.
    UsageCounter::factory()->create([
        'account_id' => $personkonto->id,
        'container_count' => 1,
    ]);

    $request = TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_PENDING,
        'requested_at' => now()->subDays(30),
        'due_at' => now()->subMinute(),
    ]);

    begaranKörJobbet();

    expect($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_BLOCKED_BY_QUOTA)
        ->and($container->fresh()->account_id)->toBe($konto->id);

    // Plats frigörs och kontakten försöker igen.
    UsageCounter::query()->where('account_id', $personkonto->id)->update(['container_count' => 0]);

    actingAs($person)
        ->post("/settings/security/trusted-contact-requests/{$request->ulid}/retry")
        ->assertRedirect();

    expect($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_EXECUTED)
        ->and($container->fresh()->account_id)->toBe($personkonto->id);
});

it('stoppar verkställigheten när en invändning är öppen', function () {
    [$konto, $agare] = begaranKonto();
    $container = begaranContainer($konto);
    [$person, $personkonto] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person, TrustedContact::PERMISSION_TRANSFER);

    EstateCase::factory()->create([
        'account_id' => $konto->id,
        'objection_at' => now(),
        'closed_at' => null,
    ]);

    $request = TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_PENDING,
        'requested_at' => now()->subDays(30),
        'due_at' => now()->subMinute(),
    ]);

    $agare->forceFill(['last_active_at' => now()->subDays(60)])->save();

    begaranKörJobbet();

    expect($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_PENDING)
        ->and($container->fresh()->account_id)->toBe($konto->id)
        ->and(OwnershipTransfer::query()->count())->toBe(0);

    // Invändningen hävs — nästa körning verkställer.
    EstateCase::query()->where('account_id', $konto->id)->update(['objection_at' => null]);

    begaranKörJobbet();

    expect($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_EXECUTED)
        ->and($container->fresh()->account_id)->toBe($personkonto->id);
});

it('avbryter en väntande begäran när kontakten tas bort', function () {
    [$konto, $agare] = begaranKonto();
    [$person] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person);

    $request = TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_PENDING,
    ]);

    actingAs($agare)
        ->withSession(['auth.login_at' => now()->subMinutes(1)->getTimestamp()])
        ->delete("/settings/security/trusted-contacts/{$kontakt->ulid}")
        ->assertRedirect();

    expect($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_CANCELLED);
});

it('nekar en begäran som redan besvarats', function () {
    [$konto] = begaranKonto();
    [$person] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person);

    $request = TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_EXECUTED,
    ]);

    expect(fn () => app(RejectTrustedContactRequest::class)->handle($request))
        ->toThrow(ApiException::class);
});

it('renderar mejlet med en signerad beslutsadress', function () {
    [$konto] = begaranKonto();
    [$person] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person);

    $request = TrustedContactRequest::factory()->create(['trusted_contact_id' => $kontakt->id]);

    $html = (new NotificationMail(
        $konto->users()->wherePivot('role', 'owner')->sole(),
        NotificationModel::TYPE_TRUSTED_CONTACT_REQUESTED,
        [
            'request' => $request->ulid,
            'contact' => $person->name,
            'account' => $konto->name,
            'stage' => 'requested',
        ],
    ))->render();

    expect($html)->toContain('/trusted-contact-requests/'.$request->ulid.'/decide')
        ->toContain('signature=');
});

it('låter ägaren svara från mejlets signerade länk utan att logga in', function () {
    [$konto] = begaranKonto();
    [$person] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person);

    $request = TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_PENDING,
    ]);

    NotificationFacade::fake();

    $url = URL::temporarySignedRoute(
        'trusted-contact-requests.decide',
        now()->addDay(),
        ['trustedContactRequest' => $request->ulid],
    );

    get($url)->assertOk()->assertInertia(fn ($page) => $page
        ->component('TrustedContacts/Decision')
        ->where('state', 'open'));

    post($url, ['decision' => 'reject'])->assertOk()->assertInertia(fn ($page) => $page
        ->component('TrustedContacts/Decided')
        ->where('state', 'recorded'));

    expect($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_REJECTED);

    // Utan signaturen går länken inte.
    get('/trusted-contact-requests/'.$request->ulid.'/decide')->assertForbidden();
});

it('gör inte typen till en webhooktyp', function () {
    expect(WebhookEndpoint::EVENT_TYPES)
        ->not->toContain(NotificationModel::TYPE_TRUSTED_CONTACT_REQUESTED);
});
