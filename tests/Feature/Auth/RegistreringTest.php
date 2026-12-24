<?php

use App\Models\Account;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\assertGuest;
use function Pest\Laravel\postJson;

/*
 * Issue 4 · Autentisering med lösenord.
 *
 * Registrering skapar alltid ett `account` med `type = 'personal'`
 * och en `account_user`-rad med `role = 'owner'` — annars äger den nya
 * användaren ingenting, se issue #17 § Beslut som redan är fattade och
 * [[ADR-0002 Konto äger container]]. Se
 * App\Actions\Auth\CreatesUserWithPersonalAccount, delad av webbens och
 * API:ets registreringskontroller.
 *
 * Issue 3b (#51): registreringen frågar även efter `name`, som sätts på
 * både `user.name` och `account.name` — se testerna längre ned i den
 * här filen.
 */

/*
 * Issue 263 (#789): webbens registrering kräver en voucher i läget
 * `invite_only`, som är förvalet. Proven här prövar registreringen i sig —
 * namn, personkonto, roll — och inte grinden, och öppnar därför läget.
 * Grinden prövas i tests/Feature/Auth/PrivatBetaWebbTest.php.
 */
beforeEach(function () {
    config(['konton.registration' => 'open']);
});

it('skapar en användare med ett eget personkonto som ägare vid webbregistrering', function () {
    Notification::fake();

    $response = postJson('/register', [
        'terms_accepted' => true,
        'name' => 'Ny Person',
        'email' => 'ny@example.com',
        'password' => 'giltigt-losenord',
    ]);

    // M190: registreringen skapar ingen användare; kontot skapas när adressen är bekräftad.
    $response->assertRedirect('/register/confirm');
    expect(User::query()->where('email', 'ny@example.com')->exists())->toBeFalse();

    bekraftaWebbregistrering();

    $user = User::query()->where('email', 'ny@example.com')->firstOrFail();
    assertGuest();

    $account = $user->accounts()->firstOrFail();
    expect($account->type)->toBe('personal');

    $roll = DB::table('account_user')
        ->where('account_id', $account->id)
        ->where('user_id', $user->id)
        ->value('role');

    expect($roll)->toBe('owner');
});

it('skapar en användare med ett eget personkonto som ägare vid API-registrering och returnerar 202 utan token', function () {
    Notification::fake();

    $response = postJson('/api/register', [
        'terms_accepted' => true,
        'name' => 'Api Person',
        'email' => 'api-ny@example.com',
        'password' => 'giltigt-losenord',
    ]);

    $response->assertStatus(202);
    expect($response->json())->toBe(['status' => 'verification_pending']);
    expect(DB::table('personal_access_tokens')->count())->toBe(0);

    $user = User::query()->where('email', 'api-ny@example.com')->firstOrFail();

    $account = $user->accounts()->firstOrFail();
    expect($account->type)->toBe('personal');

    $roll = DB::table('account_user')
        ->where('account_id', $account->id)
        ->where('user_id', $user->id)
        ->value('role');

    expect($roll)->toBe('owner');

    // API-registrering loggar inte in en session — den ger en token.
    assertGuest();

    Notification::assertSentTo($user, VerifyEmail::class);
});

it('svarar webbregistrering med redan upptagen e-post som en ny adress — ingen krasch, inget fel', function () {
    User::factory()->create(['email' => 'upptagen@example.com']);

    postJson('/register', [
        'terms_accepted' => true,
        'name' => 'Redan Registrerad',
        'email' => 'upptagen@example.com',
        'password' => 'giltigt-losenord',
    ])->assertRedirect('/register/confirm');
});

it('svarar API-registrering med redan upptagen e-post som en ny adress — 202 verification_pending', function () {
    User::factory()->create(['email' => 'upptagen-api@example.com']);

    $response = postJson('/api/register', [
        'terms_accepted' => true,
        'name' => 'Redan Registrerad',
        'email' => 'upptagen-api@example.com',
        'password' => 'giltigt-losenord',
    ]);

    $response->assertStatus(202);
    expect($response->json())->toBe(['status' => 'verification_pending']);
});

it('rör inte accounts-tabellen när adressen redan finns', function () {
    User::factory()->create(['email' => 'finns-redan@example.com']);

    postJson('/register', [
        'terms_accepted' => true,
        'name' => 'Redan Registrerad',
        'email' => 'finns-redan@example.com',
        'password' => 'giltigt-losenord',
    ]);

    expect(Account::query()->count())->toBe(0);
});

it('registrering sparar användarens namn', function () {
    Notification::fake();

    postJson('/register', [
        'terms_accepted' => true,
        'name' => 'Anna Andersson',
        'email' => 'anna@example.com',
        'password' => 'giltigt-losenord',
    ]);

    bekraftaWebbregistrering();

    $user = User::query()->where('email', 'anna@example.com')->firstOrFail();

    expect($user->name)->toBe('Anna Andersson');
});

it('registrering döper personkontot till användarens namn', function () {
    Notification::fake();

    postJson('/register', [
        'terms_accepted' => true,
        'name' => 'Bertil Berg',
        'email' => 'bertil@example.com',
        'password' => 'giltigt-losenord',
    ]);

    bekraftaWebbregistrering();

    $user = User::query()->where('email', 'bertil@example.com')->firstOrFail();
    $account = $user->accounts()->firstOrFail();

    // Beslut 4: personkontot döps till namnet, inte till e-postadressen.
    expect($account->name)->toBe('Bertil Berg');
});

it('registrering utan namn avvisas', function () {
    $response = postJson('/api/register', [
        'terms_accepted' => true,
        'email' => 'utan-namn@example.com',
        'password' => 'giltigt-losenord',
    ]);

    $response->assertStatus(422);
    expect($response->json('error.code'))->toBe('validation.failed');
    expect($response->json('error.data.fields.name.0.code'))->toBe('validation.required');
});

it('registrering med tomt namn avvisas', function () {
    $response = postJson('/api/register', [
        'terms_accepted' => true,
        'name' => '',
        'email' => 'tomt-namn@example.com',
        'password' => 'giltigt-losenord',
    ]);

    $response->assertStatus(422);
    expect($response->json('error.code'))->toBe('validation.failed');
    expect($response->json('error.data.fields.name.0.code'))->toBe('validation.required');
});
