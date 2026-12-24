<?php

use App\Actions\Voucher\GenerateVoucher;
use App\Console\PrunesExpiredPendingRegistrations;
use App\Http\Controllers\InvitationResponseController;
use App\Models\Invitation;
use App\Models\PendingRegistration;
use App\Models\SecurityLog;
use App\Models\User;
use App\Notifications\ConfirmRegistrationNotification;
use App\Notifications\RegistrationAttemptNotification;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticated;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\flushSession;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\withSession;

/*
 * M190 · Vägen in (#2780). En webbregistrering skapar kontot först när
 * adressen är bekräftad, se [[ADR-0137 Vägen in]] § 2 och 3.
 *
 * Hjälparna har prefixet `vagenIn`.
 */

beforeEach(function () {
    config(['konton.registration' => 'open']);
});

function vagenInUppgifter(string $email, array $extra = []): array
{
    return array_merge([
        'name' => 'Ny Person',
        'email' => $email,
        'password' => 'giltigt-losenord',
        'terms_accepted' => true,
    ], $extra);
}

/**
 * Registrerar och returnerar [token, kod] ur mejlet, eller null för en
 * befintlig adress.
 *
 * @return array{0: string, 1: string}|null
 */
function vagenInRegistrera(string $email, array $extra = []): ?array
{
    Notification::fake();

    post('/register', vagenInUppgifter($email, $extra))->assertRedirect('/register/confirm');

    $skickat = null;
    Notification::assertSentOnDemand(ConfirmRegistrationNotification::class, function ($n) use (&$skickat) {
        $skickat = [basename($n->url), $n->code];

        return true;
    });

    return $skickat;
}

it('skapar ingen användare vid registreringen och mejlar bara en ny adress', function () {
    [$token, $kod] = vagenInRegistrera('ny@example.com');

    expect(User::query()->count())->toBe(0)
        ->and($token)->toHaveLength(64)
        ->and($kod)->toMatch('/^\d{6}$/');

    $rad = PendingRegistration::query()->firstOrFail();
    expect($rad->email)->toBe('ny@example.com')
        ->and($rad->token_hash)->toBe(hash('sha256', $token))
        ->and(Hash::check($kod, $rad->code_hash))->toBeTrue()
        ->and($rad->expires_at->diffInMinutes(now(), true))->toBeGreaterThan(58)
        ->and($rad->password_hash)->not->toBe('giltigt-losenord');
    assertGuest();
});

it('ger en befintlig adress samma svar och en rad, men mejlet saknar kod', function () {
    Notification::fake();
    $befintlig = User::factory()->create(['email' => 'finns@example.com']);

    post('/register', vagenInUppgifter('finns@example.com'))->assertRedirect('/register/confirm');

    expect(PendingRegistration::query()->count())->toBe(1)
        ->and(User::query()->count())->toBe(1);
    Notification::assertSentTo($befintlig, RegistrationAttemptNotification::class);
    Notification::assertNotSentTo(new AnonymousNotifiable, ConfirmRegistrationNotification::class);
    get('/register/confirm')->assertOk();
});

it('bekräftar med rätt kod i samma session, loggar in och raderar raden', function () {
    [, $kod] = vagenInRegistrera('kod@example.com');

    post('/register/confirm', ['code' => substr($kod, 0, 3).' '.substr($kod, 3)])
        ->assertRedirect(route('dashboard'));

    assertAuthenticated();
    $user = User::query()->where('email', 'kod@example.com')->firstOrFail();
    expect($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check('giltigt-losenord', $user->password_hash))->toBeTrue()
        ->and($user->terms_accepted_at)->not->toBeNull()
        ->and(PendingRegistration::query()->count())->toBe(0)
        ->and($user->accounts()->count())->toBe(1)
        ->and(SecurityLog::query()->where('action', SecurityLog::ACTION_LOGIN)->where('user_id', $user->id)->count())->toBe(1);
});

it('räknar fel koder och låser koden vid fem fel', function () {
    [, $kod] = vagenInRegistrera('fel@example.com');
    $fel = $kod === '000000' ? '111111' : '000000';

    foreach (range(1, 4) as $_) {
        post('/register/confirm', ['code' => $fel])->assertSessionHasErrors(['code' => __('ui.auth.confirm.code_wrong')]);
    }
    post('/register/confirm', ['code' => $fel])->assertSessionHasErrors(['code' => __('ui.auth.confirm.code_locked')]);

    expect(PendingRegistration::query()->firstOrFail()->attempts)->toBe(5);

    post('/register/confirm', ['code' => $kod])->assertSessionHasErrors(['code' => __('ui.auth.confirm.code_locked')]);
    assertGuest();
    expect(User::query()->count())->toBe(0);
});

it('låter inte koden fungera från en annan session', function () {
    [, $kod] = vagenInRegistrera('annan@example.com');
    flushSession();

    post('/register/confirm', ['code' => $kod])->assertRedirect('/register');
    assertGuest();
    expect(User::query()->count())->toBe(0);
});

it('låter inte koden fungera efter en timme', function () {
    [, $kod] = vagenInRegistrera('sen@example.com');
    Carbon::setTestNow(now()->addMinutes(61));

    post('/register/confirm', ['code' => $kod])->assertRedirect('/register');
    expect(User::query()->count())->toBe(0);
});

it('behandlar en rad för en befintlig adress som en felaktig kod', function () {
    Notification::fake();
    User::factory()->create(['email' => 'redan@example.com']);
    post('/register', vagenInUppgifter('redan@example.com'));

    post('/register/confirm', ['code' => '123456'])->assertSessionHasErrors(['code' => __('ui.auth.confirm.code_wrong')]);
    expect(PendingRegistration::query()->firstOrFail()->attempts)->toBe(1);
});

it('visar länksidan utan att ändra något, också med ett giltigt token', function () {
    [$token] = vagenInRegistrera('lank@example.com');
    $fore = PendingRegistration::query()->firstOrFail()->getAttributes();

    $svar = get('/register/confirm/'.$token);
    $svar->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Auth/ConfirmRegistrationLink')
            ->where('sameBrowser', true));

    flushSession();
    get('/register/confirm/'.$token)->assertInertia(fn (AssertableInertia $page) => $page->where('sameBrowser', false));

    expect(PendingRegistration::query()->firstOrFail()->getAttributes())->toBe($fore)
        ->and(User::query()->count())->toBe(0);
});

it('bekräftar med tokenet i en annan webbläsare', function () {
    [$token] = vagenInRegistrera('token@example.com');
    flushSession();

    post('/register/confirm/'.$token)->assertRedirect(route('dashboard'));
    assertAuthenticated();
    expect(User::query()->where('email', 'token@example.com')->firstOrFail()->email_verified_at)->not->toBeNull()
        ->and(PendingRegistration::query()->count())->toBe(0);
});

it('svarar att länken inte fungerar för ett ogiltigt, förbrukat eller utgånget token', function () {
    [$token] = vagenInRegistrera('forbrukad@example.com');

    post('/register/confirm/'.str_repeat('a', 64))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Auth/ConfirmRegistrationLink')->where('invalid', true));

    post('/register/confirm/'.$token)->assertRedirect();
    auth()->guard('web')->logout();
    flushSession();
    post('/register/confirm/'.$token)->assertInertia(fn (AssertableInertia $page) => $page->where('invalid', true));
    expect(User::query()->count())->toBe(1);

    [$utgangen] = vagenInRegistrera('utgangen@example.com');
    Carbon::setTestNow(now()->addMinutes(61));
    post('/register/confirm/'.$utgangen)->assertInertia(fn (AssertableInertia $page) => $page->where('invalid', true));
    expect(User::query()->where('email', 'utgangen@example.com')->exists())->toBeFalse();
});

it('nekar bekräftelsen som ett ogiltigt token när adressen fått ett konto under tiden', function () {
    [$token] = vagenInRegistrera('hann@example.com');
    User::factory()->create(['email' => 'hann@example.com']);

    post('/register/confirm/'.$token)->assertInertia(fn (AssertableInertia $page) => $page->where('invalid', true));
    expect(User::query()->count())->toBe(1);
});

it('ger ett konto vid två bekräftelser av samma rad', function () {
    [$token] = vagenInRegistrera('dubbel@example.com');
    flushSession();

    post('/register/confirm/'.$token)->assertRedirect();
    auth()->guard('web')->logout();
    flushSession();
    post('/register/confirm/'.$token)->assertInertia(fn (AssertableInertia $page) => $page->where('invalid', true));

    expect(User::query()->where('email', 'dubbel@example.com')->count())->toBe(1);
});

it('prövar inbjudan igen vid bekräftelsen och nekar med ett fel på länksidan', function () {
    config(['konton.registration' => 'invite_only']);
    $inbjudan = Invitation::factory()->create([
        'email' => 'nekad@example.com',
        'token_hash' => hash('sha256', str_repeat('n', 64)),
        'status' => 'pending',
        'expires_at' => now()->addDays(7),
    ]);

    withSession([InvitationResponseController::SESSION_KEY => str_repeat('n', 64)]);
    [$token] = vagenInRegistrera('nekad@example.com');

    $inbjudan->forceFill(['status' => 'revoked'])->save();

    post('/register/confirm/'.$token)
        ->assertRedirect('/register/confirm/'.$token)
        ->assertSessionHasErrors('token');
    assertGuest();
    expect(User::query()->where('email', 'nekad@example.com')->exists())->toBeFalse();
});

it('leder en containerinbjudan till inbjudan, också när länken öppnas i en annan webbläsare', function () {
    config(['konton.registration' => 'invite_only']);
    Invitation::factory()->create([
        'email' => 'inbjuden@example.com',
        'token_hash' => hash('sha256', str_repeat('i', 64)),
        'status' => 'pending',
        'expires_at' => now()->addDays(7),
    ]);

    withSession([InvitationResponseController::SESSION_KEY => str_repeat('i', 64)]);
    [$token] = vagenInRegistrera('inbjuden@example.com');
    flushSession();

    post('/register/confirm/'.$token)
        ->assertRedirect(route('invitations.show'))
        ->assertSessionHas(InvitationResponseController::SESSION_KEY, str_repeat('i', 64));
    assertAuthenticated();
});

it('löser in kupongkoden vid bekräftelsen och inte vid registreringen', function () {
    ['voucher' => $voucher, 'code' => $kupong] = app(GenerateVoucher::class)
        ->handle('pro', 365, 1, false, 'Testare', null);

    [, $kod] = vagenInRegistrera('kupong@example.com', ['voucher_code' => $kupong]);
    expect($voucher->fresh()->used_count)->toBe(0);

    post('/register/confirm', ['code' => $kod]);
    expect($voucher->fresh()->used_count)->toBe(1);
});

it('tillåter ett nytt mejl efter 60 sekunder, högst fem per rad, och gör det gamla oanvändbart', function () {
    [, $kod] = vagenInRegistrera('igen@example.com');

    post('/register/confirm/resend')->assertSessionHasErrors(['resend' => __('ui.auth.confirm.wait')]);

    foreach (range(2, 5) as $_) {
        Carbon::setTestNow(now()->addSeconds(61));
        post('/register/confirm/resend')->assertRedirect('/register/confirm');
    }

    Carbon::setTestNow(now()->addSeconds(61));
    post('/register/confirm/resend')->assertSessionHasErrors(['resend' => __('ui.auth.confirm.no_more')]);

    $rad = PendingRegistration::query()->firstOrFail();
    expect($rad->sent_count)->toBe(5)
        ->and(Hash::check($kod, $rad->code_hash))->toBeFalse();
});

it('nollställer försöken vid ett nytt mejl och svarar lika för en befintlig adress', function () {
    Notification::fake();
    User::factory()->create(['email' => 'har@example.com']);
    post('/register', vagenInUppgifter('har@example.com'));
    post('/register/confirm', ['code' => '000000']);
    Carbon::setTestNow(now()->addSeconds(61));

    post('/register/confirm/resend')->assertRedirect('/register/confirm');
    expect(PendingRegistration::query()->firstOrFail()->attempts)->toBe(0);
});

it('fyller i namn och adress på /register och ersätter den gamla raden vid en ny registrering', function () {
    [$token] = vagenInRegistrera('forst@example.com');

    get('/register')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('prefill.email', 'forst@example.com')
        ->where('prefill.name', 'Ny Person'));

    vagenInRegistrera('andra@example.com');
    expect(PendingRegistration::query()->pluck('email')->all())->toBe(['andra@example.com']);

    flushSession();
    post('/register/confirm/'.$token)->assertInertia(fn (AssertableInertia $page) => $page->where('invalid', true));
});

it('skickar GET /register/confirm till /register utan rad', function () {
    get('/register/confirm')->assertRedirect('/register');
});

it('har en egen begränsare på de tre POST-rutterna', function () {
    [, $kod] = vagenInRegistrera('spar@example.com');

    foreach (range(1, 10) as $_) {
        post('/register/confirm', ['code' => '000000']);
    }

    // Den elfte begäran stoppas innan den prövas, också med rätt kod.
    post('/register/confirm', ['code' => $kod])->assertSessionHasErrors();
    post('/register/confirm/resend')->assertSessionHasErrors();
    post('/register/confirm/'.str_repeat('a', 64))->assertRedirect();

    assertGuest();
    expect(User::query()->count())->toBe(0);
});

it('skickar en redan inloggad vidare från alla rutter', function () {
    actingAs(User::factory()->create());

    get('/register/confirm')->assertRedirect();
    get('/register/confirm/abc')->assertRedirect();
    post('/register/confirm/resend')->assertRedirect();
});

it('gallrar utgångna rader', function () {
    PendingRegistration::factory()->create(['expires_at' => now()->subMinute()]);
    $kvar = PendingRegistration::factory()->create();

    expect(app(PrunesExpiredPendingRegistrations::class)->handle())->toBe(1)
        ->and(PendingRegistration::query()->pluck('id')->all())->toBe([$kvar->id]);
});

it('krypterar kupongkod och inbjudningstoken och döljer känsliga fält', function () {
    $rad = PendingRegistration::factory()->create(['voucher_code' => 'HEMLIG', 'invitation_token' => 'TOKEN']);

    expect(DB::table('pending_registration')->value('voucher_code'))->not->toBe('HEMLIG')
        ->and($rad->fresh()->voucher_code)->toBe('HEMLIG')
        ->and(array_keys($rad->toArray()))->not->toContain('password_hash', 'code_hash', 'token_hash', 'voucher_code', 'invitation_token');
});
