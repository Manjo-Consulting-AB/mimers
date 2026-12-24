<?php

use App\Actions\Auth\CreatesUserWithPersonalAccount;
use App\Actions\Plan\GrantInternalPro;
use App\Models\Account;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

/*
 * Issue 656 · Internt Pro. Se [[M24 Desktopdesignen]] § Internt Pro.
 *
 * Pro ges som data — en vanlig subscription-rad — och inte som ett undantag i
 * planlogiken (Beslut 1). Proven läser därför currentPlan() på kontot, samma
 * väg varje annan kontroll går, i stället för att titta på raden direkt.
 */

/**
 * En användare som äger ett personkonto, skapad förbi registreringen — alltså
 * utan Pro. Används av proven som prövar actionen och migrationen direkt.
 *
 * @return array{User, Account}
 */
function interntProKonto(string $email): array
{
    $user = User::factory()->create(['email' => $email]);
    $account = Account::factory()->create();
    $account->users()->attach($user, ['role' => 'owner']);

    return [$user, $account];
}

/**
 * Den signerade länken ur verifieringsmejlet för en given användare.
 */
function interntProVerifieringslank(User $user): string
{
    return URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification())],
    );
}

it('ger en intern användare Pro först när webbregistreringen bekräftas', function () {
    Notification::fake();
    config(['konton.registration' => 'open']);

    postJson('/register', [
        'terms_accepted' => true,
        'name' => 'Tony',
        'email' => 'tony@manjo.me',
        'password' => 'giltigt-losenord',
    ])->assertRedirect('/register/confirm');

    // Före bekräftelsen finns ingen användare, och därmed inget Pro.
    expect(User::query()->where('email', 'tony@manjo.me')->exists())->toBeFalse()
        ->and(Subscription::query()->where('external_ref', 'internal')->count())->toBe(0);

    bekraftaWebbregistrering();

    $user = User::query()->where('email', 'tony@manjo.me')->firstOrFail();
    $konto = $user->accounts()->firstOrFail();

    expect(Subscription::query()->where('account_id', $konto->id)->where('external_ref', 'internal')->count())->toBe(1);
    expect($konto->currentPlan()->code)->toBe('pro');
});

it('ger inte en intern användare Pro vid API-registrering', function () {
    Notification::fake();
    config(['konton.registration' => 'open']);

    postJson('/api/register', [
        'terms_accepted' => true,
        'name' => 'Tony',
        'email' => 'tony@manjo.me',
        'password' => 'giltigt-losenord',
    ])->assertStatus(202);

    $user = User::query()->where('email', 'tony@manjo.me')->firstOrFail();
    $konto = $user->accounts()->firstOrFail();

    expect(Subscription::query()->where('external_ref', 'internal')->count())->toBe(0);
    expect($konto->currentPlan()->code)->toBe('free');
});

it('ger en intern användare Pro när hon följer verifieringslänken', function () {
    $user = app(CreatesUserWithPersonalAccount::class)->handle(
        'Tony',
        'tony@manjo.me',
        'giltigt-losenord',
        null,
    );
    $konto = $user->accounts()->firstOrFail();

    expect($konto->subscription()->exists())->toBeFalse();

    actingAs($user);
    get(interntProVerifieringslank($user))->assertRedirect(route('dashboard'));

    $subscription = Subscription::query()->where('account_id', $konto->id)->firstOrFail();

    expect($subscription->plan->code)->toBe('pro');
    expect($subscription->status)->toBe('active');
    expect($subscription->external_ref)->toBe('internal');
    expect($subscription->source)->toBe('internal');
    expect($subscription->current_period_end->format('Y-m-d H:i:s'))->toBe('2037-12-31 00:00:00');
    expect($konto->fresh()->currentPlan()->code)->toBe('pro');
});

it('ger en vanlig användare ingen subscription-rad när hon verifierar', function () {
    $user = app(CreatesUserWithPersonalAccount::class)->handle(
        'Vanlig',
        'nagon@example.com',
        'giltigt-losenord',
        null,
    );

    actingAs($user);
    get(interntProVerifieringslank($user))->assertRedirect(route('dashboard'));

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    expect(Subscription::query()->count())->toBe(0);
    expect($user->accounts()->firstOrFail()->currentPlan()->code)->toBe('free');
});

it('jämför e-posten utan hänsyn till skiftläge vid verifiering', function () {
    $user = app(CreatesUserWithPersonalAccount::class)->handle(
        'Mia',
        'Tony@Manjo.Me',
        'giltigt-losenord',
        null,
    );

    actingAs($user);
    get(interntProVerifieringslank($user))->assertRedirect(route('dashboard'));

    expect($user->accounts()->firstOrFail()->currentPlan()->code)->toBe('pro');
});

it('skriver ingenting för en intern men overifierad användare', function () {
    [$user, $konto] = interntProKonto('tony@manjo.me');
    $user->forceFill(['email_verified_at' => null])->save();

    (new GrantInternalPro)->handle($user->fresh());

    expect(Subscription::query()->where('account_id', $konto->id)->count())->toBe(0);
    expect($konto->fresh()->currentPlan()->code)->toBe('free');
});

it('ger exakt en subscription-rad när verifieringslänken följs två gånger', function () {
    $user = app(CreatesUserWithPersonalAccount::class)->handle(
        'Tony',
        'tony@manjo.me',
        'giltigt-losenord',
        null,
    );
    $konto = $user->accounts()->firstOrFail();

    actingAs($user);
    get(interntProVerifieringslank($user));
    get(interntProVerifieringslank($user->fresh()));

    expect(Subscription::query()->where('account_id', $konto->id)->count())->toBe(1);
    expect($konto->fresh()->currentPlan()->code)->toBe('pro');
});

it('är idempotent', function () {
    [$user, $konto] = interntProKonto('tony@manjo.me');

    $action = new GrantInternalPro;
    $action->handle($user);
    $action->handle($user);

    expect(Subscription::query()->where('account_id', $konto->id)->count())->toBe(1);
});

it('nollställer fristen på ett konto som nedgraderats tidigare', function () {
    [$user, $konto] = interntProKonto('tony@manjo.me');
    $pro = Plan::query()->where('code', 'pro')->firstOrFail();

    // StartDowngrade har satt fristen: raden är cancelled med grace_until tre
    // månader fram. ReadPlanUsage räknar graceDaysLeft ur den, så ett Pro-konto
    // med fristen kvar visar en nedräkning av något som inte gäller.
    Subscription::factory()->for($konto)->for($pro)->cancelled()->create([
        'grace_until' => now()->addMonths(3),
    ]);

    (new GrantInternalPro)->handle($user);

    $subscription = Subscription::query()->where('account_id', $konto->id)->firstOrFail();

    expect($subscription->grace_until)->toBeNull();
    expect($konto->fresh()->currentPlan()->code)->toBe('pro');
});

it('ger en befintlig intern användare Pro genom migrationen', function () {
    [, $interntKonto] = interntProKonto('tony@manjo.me');
    [, $annatKonto] = interntProKonto('nagon@example.com');

    $migration = require database_path('migrations/2026_10_03_010000_grant_internal_pro.php');
    $migration->up();

    expect($interntKonto->fresh()->currentPlan()->code)->toBe('pro');
    expect($annatKonto->fresh()->currentPlan()->code)->toBe('free');
});

it('sätter ett slutdatum som MariaDB:s timestamp tar emot', function () {
    config(['konton.internal_pro_emails' => ['mia@manjo.me']]);
    [$user, $account] = interntProKonto('mia@manjo.me');

    (new GrantInternalPro)->handle($user);

    // timestamp-kolumner når till 2038-01-19; SQLite avvisar inget, så gränsen prövas här.
    expect($account->subscription()->first()->current_period_end->lt('2038-01-19'))->toBeTrue();
});
