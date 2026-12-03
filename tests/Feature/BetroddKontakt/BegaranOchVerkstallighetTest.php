<?php

use App\Actions\Account\DeleteAccount;
use App\Actions\Notification\CreateNotification;
use App\Actions\TrustedContact\ExecuteTrustedContactRequest;
use App\Actions\TrustedContact\ListTrustedContacts;
use App\Actions\TrustedContact\RejectTrustedContactRequest;
use App\Actions\TrustedContact\RequestTrustedContactAccess;
use App\Actions\User\DeleteUser;
use App\Console\ExecutesTrustedContactRequests;
use App\Exceptions\Api\ApiException;
use App\Mail\NotificationMail;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\EstateCase;
use App\Models\Item;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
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

it('lägger den sista påminnelsen ett dygn före due_at vid timvisa körningar', function () {
    [$konto] = begaranKonto();
    [$person] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person);

    // Klockan 01:30 är det fall en daglig körning lade den sista påminnelsen
    // bara en timme före `due_at`, och en timvis körning utan marginal 23,5
    // timmar före.
    $dueAt = now()->startOfDay()->addDays(10)->addHour()->addMinutes(30);

    $request = TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_PENDING,
        'requested_at' => $dueAt->copy()->subDays(30),
        'due_at' => $dueAt,
    ]);

    // Schemat kör timvis på hela timmen; här simuleras det från två dygn
    // före till due_at.
    for (
        $nu = $dueAt->copy()->startOfHour()->subHours(28);
        $nu->lt($dueAt);
        $nu = $nu->copy()->addHour()
    ) {
        travelTo($nu);
        begaranKörJobbet();
    }

    $final = NotificationModel::query()
        ->where('type', NotificationModel::TYPE_TRUSTED_CONTACT_REQUESTED)
        ->where('payload->stage', 'final')
        ->sole();

    // Fönstret är en timme brett: 24–25 timmar före, aldrig kortare.
    expect($final->created_at->diffInMinutes($dueAt))->toBeGreaterThanOrEqual(24 * 60)
        ->and($final->created_at->diffInMinutes($dueAt))->toBeLessThanOrEqual(25 * 60);

    // Och schemat är timvis — annars vore bredden på fönstret en slump.
    expect(File::get(base_path('routes/console.php')))->toMatch(
        '/Schedule::call\(fn \(\) => app\(ExecutesTrustedContactRequests::class\)->handle\(\)\)\s*->hourly\(\)/',
    );
});

it('låter ett fel på en påminnelse inte stoppa de andra', function () {
    [$konto] = begaranKonto();
    [$person] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person);

    $första = TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_PENDING,
        'requested_at' => now()->subDays(7),
        'due_at' => now()->addDays(23),
    ]);

    $andra = TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_PENDING,
        'requested_at' => now()->subDays(7),
        'due_at' => now()->addDays(23),
    ]);

    $logg = Log::spy();

    // Den första raden kastar när påminnelsen ska skickas, som en trasig rad
    // kan göra. Den andra raden ska ändå få sin påminnelse i samma körning.
    app()->instance(
        CreateNotification::class,
        Mockery::mock(CreateNotification::class, fn ($mock) => $mock
            ->shouldReceive('handle')
            ->andReturnUsing(function (
                string $type,
                Account $account,
                ?User $user = null,
                mixed $container = null,
                mixed $subject = null,
                array $payload = [],
                ?string $dedupeKey = null,
                ?array $channels = null,
            ) use ($första): NotificationModel {
                if (($payload['request'] ?? null) === $första->ulid) {
                    throw new RuntimeException('trasig rad');
                }

                return new NotificationModel;
            })),
    );

    begaranKörJobbet();

    expect($första->fresh()->last_reminded_at)->toBeNull()
        ->and($andra->fresh()->last_reminded_at)->not->toBeNull();

    $logg->shouldHaveReceived('error')->once()->withArgs(
        fn (string $meddelande, array $kontext) => $meddelande === 'trusted_contact.reminder_failed'
            && ($kontext['request'] ?? null) === $första->ulid,
    );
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

it('ger containerbred läsrätt även när en itemgrant eller utgången rad finns', function () {
    [$konto, $agare] = begaranKonto();
    $container = begaranContainer($konto);
    [$person] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person, TrustedContact::PERMISSION_READ);

    // En itemgrant ([[ADR-0028 Åtkomst på itemnivå]]) gäller ett item, inte
    // containern.
    $item = Item::factory()->create(['container_id' => $container->id]);
    ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'item_id' => $item->id,
        'grantee_type' => 'user',
        'grantee_id' => $person->id,
        'level' => 'read',
        'kind' => 'member',
    ]);

    // En containerbred rad som redan löpt ut ger ingen rätt i dag.
    ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'item_id' => null,
        'grantee_type' => 'user',
        'grantee_id' => $person->id,
        'level' => 'read',
        'kind' => 'member',
        'expires_at' => now()->subDay(),
    ]);

    $request = TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_PENDING,
        'requested_at' => now()->subDays(30),
        'due_at' => now()->subMinute(),
    ]);

    $agare->forceFill(['last_active_at' => now()->subDays(60)])->save();

    begaranKörJobbet();

    $containerbred = ContainerAccess::query()
        ->where('container_id', $container->id)
        ->where('grantee_type', 'user')
        ->where('grantee_id', $person->id)
        ->whereNull('item_id')
        ->whereNull('expires_at')
        ->sole();

    expect($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_EXECUTED)
        ->and($containerbred->level)->toBe('read')
        ->and($containerbred->granted_by_user_id)->toBe($agare->id);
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

it('låter inte ett nytt försök kringgå aktivitetsspärren', function () {
    [$konto, $agare] = begaranKonto();
    $container = begaranContainer($konto);
    [$person, $personkonto] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person, TrustedContact::PERMISSION_TRANSFER);
    begaranTotp($person);

    // Kvoten strypte begäran på den automatiska vägen. Användaren har aldrig
    // godkänt den, så `decided_at` är null.
    $request = TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_BLOCKED_BY_QUOTA,
        'requested_at' => now()->subDays(30),
        'due_at' => now()->subDay(),
        'decided_at' => null,
    ]);

    // Användaren har varit aktiv EFTER begäran. Att kontakten frigör utrymme
    // och trycker "Try again" är inte användarens svar.
    $agare->forceFill(['last_active_at' => now()->subDay()])->save();

    actingAs($person)
        ->post("/settings/security/trusted-contact-requests/{$request->ulid}/retry")
        ->assertRedirect();

    expect($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_AWAITING_APPROVAL)
        ->and($container->fresh()->account_id)->toBe($konto->id)
        ->and(OwnershipTransfer::query()->count())->toBe(0);
});

it('verkställer ett nytt försök när användaren godkänt begäran', function () {
    [$konto, $agare] = begaranKonto();
    $container = begaranContainer($konto);
    [$person, $personkonto] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person, TrustedContact::PERMISSION_TRANSFER);
    begaranTotp($person);

    $agare->forceFill(['last_active_at' => now()->subDays(60)])->save();

    // Användaren godkände, men kvoten strypte verkställigheten.
    $request = TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_BLOCKED_BY_QUOTA,
        'requested_at' => now()->subDays(30),
        'due_at' => now()->subDay(),
        'decided_at' => now()->subDays(2),
    ]);

    actingAs($person)
        ->post("/settings/security/trusted-contact-requests/{$request->ulid}/retry")
        ->assertRedirect();

    expect($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_EXECUTED)
        ->and($container->fresh()->account_id)->toBe($personkonto->id);
});

it('stänger en begäran som aldrig kan verkställas', function () {
    [$konto, $agare] = begaranKonto();
    [$person] = begaranPerson();

    // Ett valt omfång utan containrar: ingenting finns att verkställa, och
    // det blir inte bättre av att tiden går.
    $kontakt = TrustedContact::factory()->accepted($person)->create([
        'account_id' => $konto->id,
        'scope' => TrustedContact::SCOPE_SELECTED,
        'permission' => TrustedContact::PERMISSION_READ,
    ]);

    $request = TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_APPROVED,
        'decided_at' => now(),
    ]);

    $outcome = app(ExecuteTrustedContactRequest::class)->handle($request, explicit: true);

    // Raden stängs i stället för att ligga kvar som `approved` och blockera
    // nya begäranden.
    expect($outcome)->toBe(ExecuteTrustedContactRequest::OUTCOME_UNAVAILABLE)
        ->and($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_CANCELLED);
});

it('överlåter inte till ett konto med bekräftat dödsfall', function () {
    [$konto, $agare] = begaranKonto();
    $container = begaranContainer($konto);
    [$person, $personkonto] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person, TrustedContact::PERMISSION_TRANSFER);
    $agare->forceFill(['last_active_at' => now()->subDays(60)])->save();
    $personkonto->forceFill(['deceased_status' => Account::DECEASED_STATUS_CONFIRMED])->save();

    $request = TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_PENDING,
        'requested_at' => now()->subDays(30),
        'due_at' => now()->subMinute(),
    ]);

    NotificationFacade::fake();

    $outcome = app(ExecuteTrustedContactRequest::class)->handle($request);

    expect($outcome)->toBe(ExecuteTrustedContactRequest::OUTCOME_UNAVAILABLE)
        ->and($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_CANCELLED)
        ->and($container->fresh()->account_id)->toBe($konto->id)
        ->and(OwnershipTransfer::query()->count())->toBe(0);

    NotificationFacade::assertNothingSent();
});

it('ger ägaren rätt besked när en invändning stoppar godkännandet', function () {
    [$konto, $agare] = begaranKonto();
    [$person] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person);

    EstateCase::factory()->create([
        'account_id' => $konto->id,
        'objection_at' => now(),
        'closed_at' => null,
    ]);

    $request = TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_PENDING,
        'requested_at' => now()->subDay(),
        'due_at' => now()->addDays(29),
    ]);

    actingAs($agare)
        ->post("/settings/security/trusted-contact-requests/{$request->ulid}/approve")
        ->assertSessionHas('status', 'trusted-contact-request-approved-objection');

    expect($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_APPROVED);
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

it('skickar datum som den absoluta datumformen kan läsa', function () {
    [$konto] = begaranKonto();
    [$person] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person);

    $open = TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_PENDING,
        'requested_at' => now()->subDays(2),
        'due_at' => now()->addDays(28),
    ]);

    TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_REJECTED,
        'decided_at' => now()->subDay(),
    ]);

    $kontaktens = app(ListTrustedContacts::class)->ofUser($person)[0];

    // `due_at` och cooldownen är tidsstämplar. Skickades de som `Y-m-d` gav
    // den relativa formen ingenting, och skickas de som ett DATE kan den
    // absoluta formen inte läsa dem.
    expect($kontaktens['request']['due_at'])->toBe($open->due_at->toIso8601String())
        ->and($kontaktens['cooldown_until'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/');

    // Vyerna formaterar ett ögonblick, inte en förfallodag: den relativa
    // formen läser bara `Y-m-d` och dessutom orden "on In 24 days" är fel i
    // meningen den hamnar i.
    foreach ([
        'components/Settings/TrustedContactSection.vue',
        'components/Settings/TrustedContactOfSection.vue',
        'pages/TrustedContacts/Decision.vue',
    ] as $fil) {
        $kod = File::get(resource_path("js/{$fil}"));

        expect($kod)->toContain('absoluteDateTime');
        expect($kod)->not->toContain('dueDate(');
    }
});

it('gör inte typen till en webhooktyp', function () {
    expect(WebhookEndpoint::EVENT_TYPES)
        ->not->toContain(NotificationModel::TYPE_TRUSTED_CONTACT_REQUESTED);
});

/*
 * Arkitektens svar, punkt 1: `last_active_at` skrivs strypt till ett dygn,
 * så "aktiv efter begäran" prövas mot `requested_at − 24 h`.
 */
it('räknar en aktivitet inom strypningens dygn före begäran som aktivitet', function () {
    [$konto, $agare] = begaranKonto();
    $container = begaranContainer($konto);
    [$person] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person, TrustedContact::PERMISSION_TRANSFER, waitDays: 7);

    // Ägaren är aktiv kl. 09 och värdet skrivs. Senare aktivitet samma dygn
    // stryps och syns aldrig i kolumnen.
    travelTo(now()->startOfDay()->setTime(9, 0));
    $agare->forceFill(['last_active_at' => now()])->save();

    // Begäran kl. 10.
    travelTo(now()->setTime(10, 0));
    $request = TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_PENDING,
        'requested_at' => now(),
        'due_at' => now()->addDays(7),
    ]);

    // due_at passeras utan ny skrivning.
    travel(8)->days();
    begaranKörJobbet();

    expect($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_AWAITING_APPROVAL)
        ->and($container->fresh()->account_id)->toBe($konto->id)
        ->and(OwnershipTransfer::query()->count())->toBe(0);
});

it('verkställer när den senaste aktiviteten ligger mer än ett dygn före begäran', function () {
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

    $agare->forceFill([
        'last_active_at' => now()->subDays(30)->subHours(ExecuteTrustedContactRequest::ACTIVITY_RESOLUTION_HOURS + 1),
    ])->save();

    begaranKörJobbet();

    expect($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_EXECUTED)
        ->and($container->fresh()->account_id)->toBe($personkonto->id);
});

/*
 * Arkitektens svar, punkt 2: hinder i ägarbytet som inte är en kvot håller
 * kvar begäran.
 */
it('håller kvar begäran utan loggfel när mottagarens konto är fryst och verkställer när frysningen hävs', function () {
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

    $agare->forceFill(['last_active_at' => now()->subDays(60)])->save();
    $personkonto->forceFill(['status' => 'read_only'])->save();

    $logg = Log::spy();

    expect(app(ExecuteTrustedContactRequest::class)->handle($request))
        ->toBe(ExecuteTrustedContactRequest::OUTCOME_HELD);

    begaranKörJobbet();

    expect($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_PENDING)
        ->and($container->fresh()->account_id)->toBe($konto->id)
        ->and(OwnershipTransfer::query()->count())->toBe(0);

    $logg->shouldNotHaveReceived('error');

    // Frysningen hävs; nästa körning verkställer av sig själv.
    $personkonto->forceFill(['status' => 'active'])->save();

    begaranKörJobbet();

    expect($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_EXECUTED)
        ->and($container->fresh()->account_id)->toBe($personkonto->id);
});

it('ger ägaren ett eget besked när ett godkännande hålls kvar av kontaktens konto', function () {
    [$konto, $agare] = begaranKonto();
    $container = begaranContainer($konto);
    [$person, $personkonto] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person, TrustedContact::PERMISSION_TRANSFER);

    $request = TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_AWAITING_APPROVAL,
    ]);

    $personkonto->forceFill(['status' => 'read_only'])->save();

    actingAs($agare)
        ->post("/settings/security/trusted-contact-requests/{$request->ulid}/approve")
        ->assertRedirect()
        ->assertSessionHas('status', 'trusted-contact-request-approved-held');

    expect($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_APPROVED)
        ->and($container->fresh()->account_id)->toBe($konto->id);
});

it('nekar en ägarbytesbegäran redan vid begäran när en container kräver TOTP och kontakten bara har passkey', function () {
    [$konto] = begaranKonto();
    $container = begaranContainer($konto);
    $container->forceFill(['require_two_factor' => true])->save();
    [$person] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person, TrustedContact::PERMISSION_TRANSFER);
    $kontakt->containers()->attach($container);
    Passkey::factory()->for($person)->create();

    actingAs($person)
        ->withSession(['auth.method' => 'passkey'])
        ->post("/settings/security/trusted-contacts/{$kontakt->ulid}/request")
        ->assertSessionHasErrors([
            'trusted_contact' => __('ui.error.trusted_contact.two_factor_totp_required'),
        ]);

    expect(TrustedContactRequest::query()->count())->toBe(0);

    // Med bekräftad TOTP går begäran igenom.
    begaranTotp($person);

    actingAs($person)
        ->post("/settings/security/trusted-contacts/{$kontakt->ulid}/request")
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(TrustedContactRequest::query()->count())->toBe(1);
});

/*
 * Arkitektens svar, punkt 3: notisen skrivs i begärans transaktion, och
 * raderingarna fälls inte av RESTRICT.
 */
it('skapar varken begäran eller säkerhetsloggrad när notisen kastar', function () {
    [$konto] = begaranKonto();
    [$person] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person);
    begaranTotp($person);

    app()->instance(
        CreateNotification::class,
        Mockery::mock(CreateNotification::class, fn ($mock) => $mock
            ->shouldReceive('handle')
            ->andThrow(new RuntimeException('notisen gick inte att skriva'))),
    );

    expect(fn () => app(RequestTrustedContactAccess::class)->handle($person, $kontakt))
        ->toThrow(RuntimeException::class);

    expect(TrustedContactRequest::query()->count())->toBe(0)
        ->and(SecurityLog::query()
            ->where('action', SecurityLog::ACTION_TRUSTED_CONTACT_REQUESTED)
            ->exists())->toBeFalse();
});

it('raderar begärandena när ägarens konto raderas', function () {
    [$konto] = begaranKonto();
    [$person] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person);

    TrustedContactRequest::factory()->create(['trusted_contact_id' => $kontakt->id]);

    app(DeleteAccount::class)->handle($konto, DeleteAccount::REASON_OWNER_DELETED);

    expect(DB::table('trusted_contact_request')->count())->toBe(0)
        ->and(DB::table('trusted_contact')->where('id', $kontakt->id)->exists())->toBeFalse();
});

it('raderar begärandena när kontaktpersonen raderas', function () {
    [$konto] = begaranKonto();
    [$person] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person);

    TrustedContactRequest::factory()->create(['trusted_contact_id' => $kontakt->id]);

    app(DeleteUser::class)->handle($person);

    expect(DB::table('trusted_contact_request')->count())->toBe(0)
        ->and(DB::table('trusted_contact')->where('id', $kontakt->id)->exists())->toBeFalse()
        ->and(DB::table('user')->where('id', $person->id)->exists())->toBeFalse();
});

it('flyttar ett omförsök som hålls kvar till pending så att jobbet prövar det igen', function () {
    [$konto, $agare] = begaranKonto();
    $container = begaranContainer($konto);
    [$person, $personkonto] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person, TrustedContact::PERMISSION_TRANSFER);
    begaranTotp($person);

    $agare->forceFill(['last_active_at' => now()->subDays(60)])->save();
    $personkonto->forceFill(['status' => 'read_only'])->save();

    $request = TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_BLOCKED_BY_QUOTA,
        'requested_at' => now()->subDays(30),
        'due_at' => now()->subDay(),
        'decided_at' => null,
    ]);

    actingAs($person)
        ->post("/settings/security/trusted-contact-requests/{$request->ulid}/retry")
        ->assertRedirect()
        ->assertSessionHas('status', 'trusted-contact-request-held');

    expect($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_PENDING)
        ->and($container->fresh()->account_id)->toBe($konto->id);

    // Frysningen hävs; den timvisa körningen verkställer av sig själv.
    $personkonto->forceFill(['status' => 'active'])->save();

    begaranKörJobbet();

    expect($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_EXECUTED)
        ->and($container->fresh()->account_id)->toBe($personkonto->id);
});

it('flyttar ett omförsök som hålls kvar till approved när användaren svarat', function () {
    [$konto] = begaranKonto();
    $container = begaranContainer($konto);
    [$person, $personkonto] = begaranPerson();
    $kontakt = begaranKontakt($konto, $person, TrustedContact::PERMISSION_TRANSFER);
    begaranTotp($person);

    $personkonto->forceFill(['status' => 'read_only'])->save();

    $request = TrustedContactRequest::factory()->create([
        'trusted_contact_id' => $kontakt->id,
        'status' => TrustedContactRequest::STATUS_BLOCKED_BY_QUOTA,
        'requested_at' => now()->subDays(30),
        'due_at' => now()->subDay(),
        'decided_at' => now()->subDays(2),
    ]);

    actingAs($person)
        ->post("/settings/security/trusted-contact-requests/{$request->ulid}/retry")
        ->assertRedirect()
        ->assertSessionHas('status', 'trusted-contact-request-held');

    expect($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_APPROVED)
        ->and($container->fresh()->account_id)->toBe($konto->id);

    $personkonto->forceFill(['status' => 'active'])->save();

    begaranKörJobbet();

    expect($request->fresh()->status)->toBe(TrustedContactRequest::STATUS_EXECUTED);
});
