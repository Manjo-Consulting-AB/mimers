<?php

use App\Actions\Family\AcceptFamilyInvitation;
use App\Actions\Family\InviteFamilyMember;
use App\Exceptions\Api\ApiException;
use App\Models\Account;
use App\Models\FamilyInvitation;
use App\Models\FamilyMember;
use App\Models\Plan;
use App\Models\SecurityLog;
use App\Models\Subscription;
use App\Models\UsageCounter;
use App\Models\User;
use App\Notifications\FamilyInvitationNotification;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;

/*
 * M177 · Pro+ Familj · issue 794 (inbjudan, anslutning och tak). Se
 * [[ADR-0128 Pro+ Familj]] § Utformat av Claude och [[Planer och kvoter]]
 * § family_member och § family_invitation.
 *
 * Hjälparna har prefixet familjInbjudan — Pest delar namnrymd över hela
 * sviten.
 */

beforeEach(function () {
    withoutVite();
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Ett konto med en ägare och en prenumeration på $plan (tom sträng = ingen).
 *
 * @return array{0: Account, 1: User}
 */
function familjInbjudanKonto(string $namn = 'Familjen', string $plan = 'pro_plus'): array
{
    $account = Account::factory()->create(['name' => $namn]);
    $user = User::factory()->create(['name' => 'Betalaren']);
    $account->users()->attach($user, ['role' => 'owner']);

    if ($plan !== '') {
        Subscription::factory()
            ->for($account, 'account')
            ->for(Plan::query()->where('code', $plan)->firstOrFail(), 'plan')
            ->create();
    }

    return [$account, $user];
}

/**
 * En mottagare: konto med ägare.
 *
 * @return array{0: Account, 1: User}
 */
function familjInbjudanMottagare(string $epost = 'mottagare@example.com', string $namn = 'Mottagaren'): array
{
    $account = Account::factory()->create(['name' => 'Mitt konto']);
    $user = User::factory()->create(['email' => $epost, 'name' => $namn]);
    $account->users()->attach($user, ['role' => 'owner']);

    return [$account, $user];
}

/**
 * En inbjudan med känt klartexttoken.
 */
function familjInbjudanMedToken(Account $betalare, ?User $inbjudare, string $token, array $over = []): FamilyInvitation
{
    return FamilyInvitation::factory()->create(array_merge([
        'payer_account_id' => $betalare->id,
        'invited_by_user_id' => $inbjudare?->id,
        'email' => 'mottagare@example.com',
        'token_hash' => hash('sha256', $token),
    ], $over));
}

/**
 * Klartexttokenet ur inbjudningsmejlets URL — sista segmentet.
 */
function familjInbjudanTokenUrUrl(string $url): string
{
    return basename((string) parse_url($url, PHP_URL_PATH));
}

/**
 * Fångar en ApiException ur ett anrop.
 */
function familjInbjudanFanga(callable $anrop): ?ApiException
{
    try {
        $anrop();
    } catch (ApiException $e) {
        return $e;
    }

    return null;
}

it('bjuder in med hashat token, tak och mejlet som beskriver familjen', function () {
    NotificationFacade::fake();
    Carbon::setTestNow('2026-12-19 12:00:00');

    [$betalare, $betalarUser] = familjInbjudanKonto('Familjen Svensson');

    actingAs($betalarUser)
        ->post('/settings/family/invitations', [
            'email' => 'Mottagare@Example.com',
            'storage_cap_bytes' => 1024,
        ])
        ->assertRedirectContains('/settings/plan?account=')
        ->assertSessionHas('status', 'family-invitation-sent');

    $inbjudan = FamilyInvitation::query()->sole();

    expect($inbjudan->payer_account_id)->toBe($betalare->id)
        ->and($inbjudan->invited_by_user_id)->toBe($betalarUser->id)
        ->and($inbjudan->email)->toBe('mottagare@example.com')
        ->and($inbjudan->storage_cap_bytes)->toBe(1024)
        ->and($inbjudan->accepted_at)->toBeNull()
        ->and($inbjudan->revoked_at)->toBeNull()
        ->and($inbjudan->expires_at->toDateTimeString())->toBe('2027-01-02 12:00:00');

    $token = null;

    NotificationFacade::assertSentOnDemand(
        FamilyInvitationNotification::class,
        function (FamilyInvitationNotification $notis, array $kanaler, AnonymousNotifiable $mottagare) use (&$token, $inbjudan): bool {
            $token = familjInbjudanTokenUrUrl($notis->url);

            expect($mottagare->routes['mail'])->toBe('mottagare@example.com')
                ->and($notis->url)->toStartWith(rtrim((string) config('app.url'), '/').'/family/invitations/')
                ->and(strlen($token))->toBe(64)
                ->and($inbjudan->token_hash)->toBe(hash('sha256', $token))
                ->and($inbjudan->token_hash)->not->toBe($token)
                ->and($notis->inviter)->toBe('Betalaren')
                ->and($notis->account)->toBe('Familjen Svensson');

            $html = $notis->toMail(new AnonymousNotifiable)->render()->toHtml();

            expect($html)
                ->toContain('Betalaren')
                ->toContain('Familjen Svensson')
                ->toContain('own account')
                ->toContain('nothing is shared')
                ->toContain('how much storage')
                ->toContain('subscription of your own');

            return true;
        },
    );

    expect($token)->not->toBeNull();
});

it('nekar den femte inbjudan med family.limit_reached och räknar obesvarade inbjudningar', function () {
    [$betalare, $betalarUser] = familjInbjudanKonto();

    foreach (range(1, 3) as $nummer) {
        [, $medlem] = familjInbjudanMottagare("medlem{$nummer}@example.com");
        FamilyMember::factory()->for($betalare, 'payer')->for($medlem, 'account')->create();
    }

    familjInbjudanMedToken($betalare, $betalarUser, 'forsta-token', ['email' => 'fjarde@example.com']);

    NotificationFacade::fake();

    actingAs($betalarUser)
        ->post('/settings/family/invitations', ['email' => 'femte@example.com'])
        ->assertSessionHasErrors('family');

    expect(FamilyInvitation::query()->count())->toBe(1);

    $fel = familjInbjudanFanga(fn () => app(InviteFamilyMember::class)
        ->handle($betalare->fresh(), $betalarUser, 'femte@example.com'));

    expect($fel?->errorCode())->toBe('family.limit_reached')
        ->and($fel?->data())->toBe(['limit' => 4, 'used' => 4]);
});

it('räknar inte utgångna eller återkallade inbjudningar mot taket', function () {
    [$betalare, $betalarUser] = familjInbjudanKonto();

    foreach (range(1, 3) as $nummer) {
        [, $medlem] = familjInbjudanMottagare("medlem{$nummer}@example.com");
        FamilyMember::factory()->for($betalare, 'payer')->for($medlem, 'account')->create();
    }

    familjInbjudanMedToken($betalare, $betalarUser, 'gammal-ett', [
        'expires_at' => now()->subDay(),
    ]);
    familjInbjudanMedToken($betalare, $betalarUser, 'gammal-tva', [
        'revoked_at' => now(),
    ]);

    NotificationFacade::fake();

    actingAs($betalarUser)
        ->post('/settings/family/invitations', ['email' => 'ny@example.com'])
        ->assertRedirectContains('/settings/plan?account=')
        ->assertSessionHasNoErrors();

    expect(FamilyInvitation::query()->where('email', 'ny@example.com')->exists())->toBeTrue();
});

it('nekar Pro, Free och ett konto med eget medlemskap med family.not_payer', function (string $plan) {
    [$betalare, $betalarUser] = familjInbjudanKonto('Inte Pro+', $plan);

    actingAs($betalarUser)
        ->post('/settings/family/invitations', ['email' => 'ny@example.com'])
        ->assertSessionHasErrors('family');

    $fel = familjInbjudanFanga(fn () => app(InviteFamilyMember::class)
        ->handle($betalare, $betalarUser, 'ny@example.com'));

    expect($fel?->errorCode())->toBe('family.not_payer');
    expect(FamilyInvitation::query()->count())->toBe(0);
})->with(['pro', '']);

it('nekar en medlem att bjuda in med family.not_payer i actionen och 403 på rutten', function () {
    [$betalare] = familjInbjudanKonto();
    [, $medlemUser] = familjInbjudanMottagare();
    $medlemskonto = $medlemUser->accounts()->firstOrFail();

    FamilyMember::factory()->for($betalare, 'payer')->for($medlemskonto, 'account')->create();

    $fel = familjInbjudanFanga(fn () => app(InviteFamilyMember::class)
        ->handle($medlemskonto, $medlemUser, 'ny@example.com'));

    expect($fel?->errorCode())->toBe('family.not_payer');

    actingAs($medlemUser)
        ->post('/settings/family/invitations', ['email' => 'ny@example.com'])
        ->assertForbidden();

    expect(FamilyInvitation::query()->count())->toBe(0);
});

it('accepterar inbjudan via länken med inbjudans tak och rör inte egen prenumeration', function () {
    [$betalare, $betalarUser] = familjInbjudanKonto('Familjen Svensson');
    [$mottagarKonto, $mottarUser] = familjInbjudanMottagare('annan-adress@example.com');

    $egenPlan = Plan::query()->where('code', 'pro')->firstOrFail();
    $egenPrenumeration = Subscription::factory()
        ->for($mottagarKonto, 'account')
        ->for($egenPlan, 'plan')
        ->create([
            'status' => 'active',
            'current_period_end' => now()->addMonths(5),
        ]);

    $inbjudan = familjInbjudanMedToken($betalare, $betalarUser, 'accept-token', [
        'email' => 'ursprunglig@example.com',
        'storage_cap_bytes' => 12345,
    ]);

    actingAs($mottarUser)
        ->get('/family/invitations/accept-token')
        ->assertInertia(fn (AssertableInertia $sida) => $sida
            ->where('state', 'ready')
            ->where('invitation.inviter', 'Betalaren')
            ->where('invitation.account', 'Familjen Svensson')
            ->where('invitation.cap', '12.1 KB')
        );

    actingAs($mottarUser)
        ->post('/family/invitations/accept')
        ->assertRedirectContains('/settings/plan?account=')
        ->assertSessionHas('status', 'family-invitation-accepted');

    $rad = FamilyMember::query()->where('account_id', $mottagarKonto->id)->sole();

    expect($rad->payer_account_id)->toBe($betalare->id)
        ->and($rad->storage_cap_bytes)->toBe(12345)
        ->and($rad->joined_at)->not->toBeNull()
        ->and($inbjudan->refresh()->accepted_at)->not->toBeNull();

    $logg = SecurityLog::query()
        ->where('action', SecurityLog::ACTION_FAMILY_MEMBER_JOINED)
        ->sole();

    expect($logg->user_id)->toBe($mottarUser->id)
        ->and($logg->account_id)->toBe($betalare->id)
        ->and($logg->meta['member'])->toBe($rad->ulid)
        ->and($logg->meta['invitation'])->toBe($inbjudan->ulid)
        ->and(json_encode($logg->meta))->not->toContain('ursprunglig@example.com');

    $egenPrenumeration->refresh();

    expect($egenPrenumeration->plan_id)->toBe($egenPlan->id)
        ->and($egenPrenumeration->status)->toBe('active')
        ->and($mottagarKonto->fresh()->ownPlan()->code)->toBe('pro')
        ->and($mottagarKonto->fresh()->currentPlan()->code)->toBe('pro_plus');
});

it('visar unverified och nekar accept först med bekräftad e-post', function () {
    [$betalare, $betalarUser] = familjInbjudanKonto();
    [$mottagarKonto, $mottarUser] = familjInbjudanMottagare();

    familjInbjudanMedToken($betalare, $betalarUser, 'unverified-token');

    $mottarUser->forceFill(['email_verified_at' => null])->save();

    actingAs($mottarUser)
        ->get('/family/invitations/unverified-token')
        ->assertInertia(fn (AssertableInertia $sida) => $sida->where('state', 'unverified'));

    actingAs($mottarUser)
        ->post('/family/invitations/accept')
        ->assertSessionHasErrors('invitation');

    expect(FamilyMember::query()->count())->toBe(0);

    $mottarUser->forceFill(['email_verified_at' => now()])->save();

    actingAs($mottarUser)
        ->post('/family/invitations/accept')
        ->assertRedirectContains('/settings/plan?account=');

    expect(FamilyMember::query()->where('account_id', $mottagarKonto->id)->exists())->toBeTrue();
});

it('nekar utgången, återkallad och använd inbjudan med family.invitation_invalid', function (string $tillstand) {
    [$betalare, $betalarUser] = familjInbjudanKonto();
    [, $mottarUser] = familjInbjudanMottagare();

    $over = match ($tillstand) {
        'utgången' => ['expires_at' => now()->subMinute()],
        'återkallad' => ['revoked_at' => now()],
        'använd' => ['accepted_at' => now()],
        default => throw new InvalidArgumentException($tillstand),
    };

    familjInbjudanMedToken($betalare, $betalarUser, 'ogiltig-token', $over);

    $fel = familjInbjudanFanga(fn () => app(AcceptFamilyInvitation::class)
        ->handle($mottarUser, 'ogiltig-token'));

    expect($fel?->errorCode())->toBe('family.invitation_invalid');

    actingAs($mottarUser)
        ->get('/family/invitations/ogiltig-token')
        ->assertInertia(fn (AssertableInertia $sida) => $sida->where('state', 'unavailable'));

    actingAs($mottarUser)
        ->post('/family/invitations/accept')
        ->assertSessionHasErrors('invitation');

    expect(FamilyMember::query()->count())->toBe(0);
})->with(['utgången', 'återkallad', 'använd']);

it('nekar ett konto som redan är medlem eller själv har medlemmar med family.already_member', function () {
    [$betalare, $betalarUser] = familjInbjudanKonto();
    [$annanBetalare, $annanBetalarUser] = familjInbjudanKonto('Annan familj');

    // Konto som redan är medlem i en familj.
    [$medlemsKonto, $medlemsUser] = familjInbjudanMottagare('medlem@example.com');
    FamilyMember::factory()->for($betalare, 'payer')->for($medlemsKonto, 'account')->create();
    familjInbjudanMedToken($betalare, $betalarUser, 'redan-medlem');

    $fel = familjInbjudanFanga(fn () => app(AcceptFamilyInvitation::class)
        ->handle($medlemsUser, 'redan-medlem'));

    expect($fel?->errorCode())->toBe('family.already_member');

    // Konto som själv har medlemmar (är betalare).
    [, $medlem] = familjInbjudanMottagare('egen-medlem@example.com');
    FamilyMember::factory()->for($annanBetalare, 'payer')->for($medlem, 'account')->create();
    familjInbjudanMedToken($betalare, $betalarUser, 'redan-betalare');

    actingAs($annanBetalarUser)
        ->withSession(['family_invitation' => 'redan-betalare'])
        ->post('/family/invitations/accept')
        ->assertSessionHasErrors('invitation');

    expect(FamilyMember::query()->where('account_id', $annanBetalare->id)->exists())->toBeFalse();
});

it('accepterar inbjudan även när potten eller taket redan är över gränsen', function () {
    [$betalare, $betalarUser] = familjInbjudanKonto();
    [$mottagarKonto, $mottarUser] = familjInbjudanMottagare();

    UsageCounter::factory()->create([
        'account_id' => $betalare->id,
        'storage_bytes' => 60 * 1024 * 1024 * 1024,
        'metadata_bytes' => 0,
        'container_count' => 0,
    ]);
    UsageCounter::factory()->create([
        'account_id' => $mottagarKonto->id,
        'storage_bytes' => 5000,
        'metadata_bytes' => 0,
        'container_count' => 0,
    ]);

    familjInbjudanMedToken($betalare, $betalarUser, 'over-limit-token', [
        'storage_cap_bytes' => 100,
    ]);

    actingAs($mottarUser)
        ->get('/family/invitations/over-limit-token')
        ->assertInertia(fn (AssertableInertia $sida) => $sida->where('state', 'ready'));

    actingAs($mottarUser)
        ->post('/family/invitations/accept')
        ->assertRedirectContains('/settings/plan?account=');

    $rad = FamilyMember::query()->where('account_id', $mottagarKonto->id)->sole();

    expect($rad->storage_cap_bytes)->toBe(100)
        ->and($mottagarKonto->fresh()->status)->toBe('active');
});

it('drar tillbaka en obesvarad inbjudan och låter mottagaren avböja från sidan', function () {
    [$betalare, $betalarUser] = familjInbjudanKonto();

    $inbjudan = familjInbjudanMedToken($betalare, $betalarUser, 'tillbaka-token');

    actingAs($betalarUser)
        ->delete("/settings/family/invitations/{$inbjudan->ulid}")
        ->assertRedirectContains('/settings/plan?account=')
        ->assertSessionHas('status', 'family-invitation-revoked');

    expect($inbjudan->refresh()->revoked_at)->not->toBeNull();

    $andra = familjInbjudanMedToken($betalare, $betalarUser, 'avboj-token');
    [, $mottarUser] = familjInbjudanMottagare();

    actingAs($mottarUser)
        ->get('/family/invitations/avboj-token')
        ->assertInertia(fn (AssertableInertia $sida) => $sida->where('state', 'ready'));

    actingAs($mottarUser)
        ->post('/family/invitations/decline')
        ->assertRedirectContains('/settings/plan')
        ->assertSessionHas('status', 'family-invitation-declined');

    expect($andra->refresh()->revoked_at)->not->toBeNull();
});

it('ändrar och tar bort taket och tillåter ett tak under förbrukningen', function () {
    [$betalare, $betalarUser] = familjInbjudanKonto();
    [$medlemsKonto] = familjInbjudanMottagare();

    $rad = FamilyMember::factory()
        ->for($betalare, 'payer')
        ->for($medlemsKonto, 'account')
        ->create(['storage_cap_bytes' => null]);

    UsageCounter::factory()->create([
        'account_id' => $medlemsKonto->id,
        'storage_bytes' => 1000,
        'metadata_bytes' => 0,
        'container_count' => 0,
    ]);

    actingAs($betalarUser)
        ->patch("/settings/family/members/{$rad->ulid}", ['storage_cap_bytes' => 500])
        ->assertRedirectContains('/settings/plan?account=')
        ->assertSessionHas('status', 'family-member-updated');

    expect($rad->refresh()->storage_cap_bytes)->toBe(500)
        ->and(UsageCounter::query()->where('account_id', $medlemsKonto->id)->value('storage_bytes'))->toBe(1000);

    actingAs($betalarUser)
        ->patch("/settings/family/members/{$rad->ulid}", ['storage_cap_bytes' => null])
        ->assertRedirectContains('/settings/plan?account=');

    expect($rad->refresh()->storage_cap_bytes)->toBeNull();
});

it('nekar ett tak över planens storage_bytes', function () {
    [$betalare, $betalarUser] = familjInbjudanKonto();
    [$medlemsKonto] = familjInbjudanMottagare();
    $rad = FamilyMember::factory()->for($betalare, 'payer')->for($medlemsKonto, 'account')->create();

    $forStort = $betalare->ownPlan()->planLimit('storage_bytes') + 1;

    actingAs($betalarUser)
        ->patch("/settings/family/members/{$rad->ulid}", ['storage_cap_bytes' => $forStort])
        ->assertSessionHasErrors('storage_cap_bytes');

    actingAs($betalarUser)
        ->post('/settings/family/invitations', [
            'email' => 'ny@example.com',
            'storage_cap_bytes' => $forStort,
        ])
        ->assertSessionHasErrors('storage_cap_bytes');

    expect($rad->refresh()->storage_cap_bytes)->toBeNull()
        ->and(FamilyInvitation::query()->count())->toBe(0);
});

it('ger en medlem 403 på betalarens handlingar', function () {
    [$betalare] = familjInbjudanKonto();
    [, $medlemUser] = familjInbjudanMottagare();
    $medlemsKonto = $medlemUser->accounts()->firstOrFail();
    $medlemsrad = FamilyMember::factory()->for($betalare, 'payer')->for($medlemsKonto, 'account')->create();
    $inbjudan = familjInbjudanMedToken($betalare, null, 'nagon-token');

    actingAs($medlemUser)->post('/settings/family/invitations', ['email' => 'ny@example.com'])->assertForbidden();
    actingAs($medlemUser)->delete("/settings/family/invitations/{$inbjudan->ulid}")->assertForbidden();
    actingAs($medlemUser)->patch("/settings/family/members/{$medlemsrad->ulid}", ['storage_cap_bytes' => 10])->assertForbidden();
    actingAs($medlemUser)->delete("/settings/family/members/{$medlemsrad->ulid}")->assertForbidden();
});

it('ger 404 för en annan familjs rader och inbjudningar', function () {
    [$betalare, $betalarUser] = familjInbjudanKonto('En familj');
    [, $annanBetalarUser] = familjInbjudanKonto('Annan familj');
    $annanBetalare = $annanBetalarUser->accounts()->firstOrFail();

    $annanInbjudan = familjInbjudanMedToken($annanBetalare, $annanBetalarUser, 'annan-token');
    [, $annanMedlem] = familjInbjudanMottagare('annan-medlem@example.com');
    $annanMedlemsrad = FamilyMember::factory()->for($annanBetalare, 'payer')->for($annanMedlem, 'account')->create();

    actingAs($betalarUser)
        ->delete("/settings/family/invitations/{$annanInbjudan->ulid}")
        ->assertNotFound();

    actingAs($betalarUser)
        ->patch("/settings/family/members/{$annanMedlemsrad->ulid}", ['storage_cap_bytes' => 10])
        ->assertNotFound();

    actingAs($betalarUser)
        ->delete("/settings/family/members/{$annanMedlemsrad->ulid}")
        ->assertNotFound();

    expect($annanInbjudan->refresh()->revoked_at)->toBeNull()
        ->and(FamilyMember::query()->whereKey($annanMedlemsrad->id)->exists())->toBeTrue();
});

it('renderar familjeavsnittet på plansidan', function () {
    [$betalare, $betalarUser] = familjInbjudanKonto();

    actingAs($betalarUser)
        ->get('/settings/plan')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $sida) => $sida
            ->component('Settings/Plan')
            ->where('family.view', 'payer')
        );
});

it('visar unavailable för ett okänt token och kräver inloggning', function () {
    $mottagare = User::factory()->create();

    actingAs($mottagare)
        ->get('/family/invitations/finns-inte')
        ->assertInertia(fn (AssertableInertia $sida) => $sida
            ->where('state', 'unavailable')
            ->where('invitation', null)
        );

    auth()->logout();

    get('/family/invitations/finns-inte')->assertRedirect(route('login'));
});
