<?php

// rott-pa-basen: issue 551 (M104), ny testfil — ingen befintlig test rörs.

use App\Exceptions\Api\ApiException;
use App\Models\Container;
use App\Models\Passkey;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Auth\TwoFactorRequirement;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
 * Issue 551 · En passkey uppfyller tvåfaktorkravet bara i en webbsession som
 * loggades in med passkey (ADR-0105 § 3). Agenter och API-token räknas aldrig.
 */

/** @return array{0: Container, 1: User, 2: array<string, string>} */
function passkeyKravBas(bool $totp = false, bool $passkey = true): array
{
    [$konto] = kontoMedMedlem();
    $container = Container::factory()->for($konto, 'account')->create(['require_two_factor' => true]);
    [, $mottagare, $headers] = kontoMedMedlem();
    beviljaAccess($container, $mottagare, 'write', 'guest');

    if ($totp) {
        $mottagare->forceFill(['totp_confirmed_at' => now()])->save();
    }

    if ($passkey) {
        Passkey::factory()->for($mottagare)->create();
    }

    return [$container, $mottagare, $headers];
}

it('släpper in en mottagare med bara passkey i en passkey-session', function () {
    [$container, $mottagare] = passkeyKravBas();

    actingAs($mottagare)->withSession(['auth.method' => 'passkey'])
        ->get("/containers/{$container->ulid}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Containers/Overview'));
});

it('släpper inte in samma mottagare i en lösenords- eller mail-länkssession', function (string $metod) {
    [$container, $mottagare] = passkeyKravBas();

    actingAs($mottagare)->withSession(['auth.method' => $metod])
        ->get("/containers/{$container->ulid}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Containers/Locked'));

    expect(TwoFactorRequirement::satisfiedBy($mottagare))->toBeFalse();
})->with(['password', 'magic_link']);

it('släpper inte in en passkey-session utan någon passkey kvar', function () {
    [$container, $mottagare] = passkeyKravBas(passkey: false);

    actingAs($mottagare)->withSession(['auth.method' => 'passkey'])
        ->get("/containers/{$container->ulid}")
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Containers/Locked'));
});

it('släpper inte in samma mottagares API-token', function () {
    [$container, , $headers] = passkeyKravBas();

    getJson("/api/containers/{$container->ulid}", $headers)->assertForbidden();
});

it('släpper in en mottagare med TOTP på webben och via token', function () {
    [$container, $mottagare, $headers] = passkeyKravBas(totp: true, passkey: false);

    getJson("/api/containers/{$container->ulid}", $headers)->assertOk();

    actingAs($mottagare)->get("/containers/{$container->ulid}")
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Containers/Overview'));
});

it('nekar ägarbyte till ett konto där användaren bara har passkey', function () {
    [$säljarkonto, , $säljarHeaders] = kontoMedMedlem();
    Subscription::factory()->for($säljarkonto)->for(Plan::where('code', 'pro')->firstOrFail())->create();
    $container = Container::factory()->for($säljarkonto, 'account')->create(['require_two_factor' => true]);
    [$köparkonto, $köpare] = kontoMedMedlem();
    Passkey::factory()->for($köpare)->create();

    $response = postJson("/api/containers/{$container->ulid}/transfers", ['to_account' => $köparkonto->ulid], $säljarHeaders);

    $response->assertStatus(422);
    expect($response->json('error.code'))->toBe('transfer.recipient_two_factor_required');
});

it('nekar en ägare utan TOTP att ta bort sin sista passkey när ett krav gäller', function () {
    [$konto, $ägare] = kontoMedMedlem();
    Container::factory()->for($konto, 'account')->create(['require_two_factor' => true]);
    $passkey = Passkey::factory()->for($ägare)->create();

    actingAs($ägare)->withSession(['auth.method' => 'passkey']);
    $svar = deleteJson("/settings/security/passkeys/{$passkey->ulid}");

    $svar->assertStatus(422);
    expect($svar->json('error.code'))->toBe('two_factor.last_strong_method');
    expect(Passkey::query()->count())->toBe(1);
    expect(DB::table('security_log')->where('action', 'auth.passkey_removed')->count())->toBe(0);
});

it('låter en ägare ta bort en passkey när hen har en till eller TOTP', function () {
    [$konto, $ägare] = kontoMedMedlem();
    Container::factory()->for($konto, 'account')->create(['require_two_factor' => true]);
    [$första] = [Passkey::factory()->for($ägare)->create()];
    Passkey::factory()->for($ägare)->create();

    actingAs($ägare);
    deleteJson("/settings/security/passkeys/{$första->ulid}")->assertNoContent();

    $sista = $ägare->passkeys()->firstOrFail();
    $ägare->forceFill(['totp_confirmed_at' => now()])->save();
    deleteJson("/settings/security/passkeys/{$sista->ulid}")->assertNoContent();
});

it('nekar en ägare utan passkey att stänga av TOTP när ett krav gäller', function () {
    [$konto, $ägare] = kontoMedMedlem();
    Container::factory()->for($konto, 'account')->create(['require_two_factor' => true]);
    $ägare->forceFill(['totp_confirmed_at' => now()])->save();

    expect(fn () => TwoFactorRequirement::assertMayDisable($ägare))->toThrow(ApiException::class);

    Passkey::factory()->for($ägare)->create();
    TwoFactorRequirement::assertMayDisable($ägare);
    expect($ägare->fresh()->totp_confirmed_at)->not->toBeNull();
});

it('låter en ägare med bara passkey slå på kravet bara i en passkey-session', function () {
    [$konto, $ägare] = kontoMedMedlem();
    $container = Container::factory()->for($konto, 'account')->create();
    Passkey::factory()->for($ägare)->create();

    actingAs($ägare)->withSession(['auth.method' => 'password']);
    expect(fn () => TwoFactorRequirement::assertOwnerEnrolled($ägare))->toThrow(ApiException::class);

    actingAs($ägare)->withSession(['auth.method' => 'passkey'])->get("/containers/{$container->ulid}");
    TwoFactorRequirement::assertOwnerEnrolled($ägare);
});

it('använder inte hasConfirmedTwoFactor i de fem åtkomstfilerna', function () {
    foreach ([
        'app/Actions/Access/ResolveItemScope.php',
        'app/Policies/ContainerPolicy.php',
        'app/Models/Container.php',
        'app/Actions/OwnershipTransfer/AcceptOwnershipTransfer.php',
        'app/Support/Agent/ItemAudience.php',
    ] as $fil) {
        expect(file_get_contents(base_path($fil)))->not->toContain('hasConfirmedTwoFactor');
    }
});
