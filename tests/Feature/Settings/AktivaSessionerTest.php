<?php

use App\Models\SecurityLog;
use App\Models\User;
use App\Support\Security\DeviceName;
use App\Support\Security\IpGroup;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\withCookie;

/*
 * Aktiva sessioner, ADR-0104 § 2. `/settings/security` listar användarens
 * egna webbsessioner ur tabellen `sessions` och låter henne radera de andra.
 *
 * Sessionerna fylls på för hand: testmiljön kör `SESSION_DRIVER=array`
 * (phpunit.xml). Sessions-id:n är fyrtio alfanumeriska tecken — kortare
 * förkastas tyst av Store::setId(), och kakan blir verkningslös.
 *
 * Hjälparna heter aktivaSessioner* — Pests funktioner är globala.
 */

const AKTIVA_SESSIONER_UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

function aktivaSessionerRad(User $user, string $tecken, ?int $senast = null, string $ip = '203.0.113.7'): string
{
    $id = str_repeat($tecken, 40);

    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $user->id,
        'ip_address' => $ip,
        'user_agent' => AKTIVA_SESSIONER_UA,
        'payload' => '',
        'last_activity' => $senast ?? now()->timestamp,
    ]);

    return $id;
}

/** @return array<string, mixed> */
function aktivaSessionerProppar(User $user, string $egetId): array
{
    withCookie(config('session.cookie'), $egetId);

    /** @var array{props: array<string, mixed>} $sida */
    $sida = actingAs($user)->get('/settings/security')->assertOk()->viewData('page');

    return $sida['props'];
}

it('listar användarens egna, ej utgångna sessioner nyast först och märker den aktuella', function () {
    $user = User::factory()->create();
    $annan = User::factory()->create();

    $egen = aktivaSessionerRad($user, 'e', now()->subMinutes(1)->timestamp);
    $nyast = aktivaSessionerRad($user, 'n', now()->timestamp);
    aktivaSessionerRad($user, 'u', now()->subMinutes(config('session.lifetime') + 5)->timestamp);
    aktivaSessionerRad($annan, 'a');

    $proppar = aktivaSessionerProppar($user, $egen);

    expect($proppar['sessions'])->toHaveCount(2)
        ->and($proppar['sessions'][0]['key'])->toBe(hash('sha256', $nyast))
        ->and($proppar['sessions'][0]['current'])->toBeFalse()
        ->and($proppar['sessions'][1]['key'])->toBe(hash('sha256', $egen))
        ->and($proppar['sessions'][1]['current'])->toBeTrue()
        ->and($proppar['sessions'][0]['device_name'])->toBeString()
        ->and($proppar['sessions'][0]['network'])->toBe(IpGroup::from('203.0.113.7'));

    // Ingen hel IP-adress i proppen.
    expect(json_encode($proppar['sessions']))->not->toContain('203.0.113.7');
});

it('lägger inget sessions-id i den serialiserade Inertia-sidan', function () {
    $user = User::factory()->create();
    $annan = User::factory()->create();

    $ider = [
        aktivaSessionerRad($user, 'e'),
        aktivaSessionerRad($user, 'f'),
        aktivaSessionerRad($annan, 'a'),
    ];

    withCookie(config('session.cookie'), $ider[0]);
    $html = actingAs($user)->get('/settings/security')->assertOk()->getContent();

    foreach ($ider as $id) {
        expect($html)->not->toContain($id);
    }
});

it('raderar en egen, annan session och loggar `auth.session_revoked` utan id', function () {
    $user = User::factory()->create();
    $egen = aktivaSessionerRad($user, 'e');
    $annan = aktivaSessionerRad($user, 'f');

    withCookie(config('session.cookie'), $egen);
    actingAs($user)->delete('/settings/security/sessions/'.hash('sha256', $annan))->assertRedirect();

    expect(DB::table('sessions')->where('id', $annan)->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', $egen)->exists())->toBeTrue();

    $logg = SecurityLog::query()->where('action', 'auth.session_revoked')->sole();

    expect($logg->user_id)->toBe($user->id)
        ->and($logg->device_name)->toBe(DeviceName::from(AKTIVA_SESSIONER_UA))
        ->and($logg->ip_group)->toBe(IpGroup::from('203.0.113.7'))
        ->and($logg->meta)->toBe([]);

    $rad = json_encode($logg->getAttributes());
    expect(str_contains($rad, $annan))->toBeFalse()
        ->and(str_contains($rad, hash('sha256', $annan)))->toBeFalse();
});

it('loggar ut webbläsaren vid nästa begäran när raden raderats', function () {
    config(['session.driver' => 'database', 'session.encrypt' => false]);

    $user = User::factory()->create();
    $egen = aktivaSessionerRad($user, 'e');
    $andra = str_repeat('o', 40);

    // En riktig session: payloaden bär inloggningsnyckeln som SessionGuard läser.
    $nyckel = 'login_web_'.sha1(SessionGuard::class);
    DB::table('sessions')->insert([
        'id' => $andra,
        'user_id' => $user->id,
        'ip_address' => '198.51.100.9',
        'user_agent' => AKTIVA_SESSIONER_UA,
        'payload' => base64_encode(json_encode(['_token' => str_repeat('t', 40), $nyckel => $user->id])),
        'last_activity' => now()->timestamp,
    ]);

    withCookie(config('session.cookie'), $andra);
    get('/settings/security')->assertOk();

    DB::table('sessions')->where('id', $andra)->delete();
    // Samma kaka, raden saknas: ny, tom session. Testprocessen delar
    // containern mellan begäranden, så den inläsade sessionen och vakten
    // glöms uttryckligen — en riktig webbläsare möter en ny process.
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    auth()->forgetGuards();
    withCookie(config('session.cookie'), $andra);
    get('/settings/security')->assertRedirect('/login');

    expect($egen)->not->toBe($andra);
});

it('svarar 404 för den aktuella sessionen, en annans session och en okänd hash utan att radera', function () {
    $user = User::factory()->create();
    $annan = User::factory()->create();
    $egen = aktivaSessionerRad($user, 'e');
    $andra = aktivaSessionerRad($user, 'f');
    $främmande = aktivaSessionerRad($annan, 'a');

    withCookie(config('session.cookie'), $egen);
    actingAs($user);

    delete('/settings/security/sessions/'.hash('sha256', $egen))->assertNotFound();
    delete('/settings/security/sessions/'.hash('sha256', $främmande))->assertNotFound();
    delete('/settings/security/sessions/'.hash('sha256', 'okänd'))->assertNotFound();
    // Själva sessions-id:t är ingen nyckel.
    delete('/settings/security/sessions/'.$andra)->assertNotFound();

    expect(DB::table('sessions')->count())->toBe(3)
        ->and(SecurityLog::query()->where('action', 'auth.session_revoked')->count())->toBe(0);
});

it('kräver ägarkontrollen: utan `user_id`-urvalet fälls en annan användares session', function () {
    // Mutationsprovet. Raderingen får bara hitta kandidater bland användarens
    // egna rader; tas `user_id`-villkoret bort i RevokeSession::sessionsOf()
    // och den främmande raden går att radera, och provet ovan fäller.
    $kod = File::get(app_path('Actions/Security/RevokeSession.php'));

    expect($kod)->toContain("->where('user_id', \$user->id)");
});

it('ger Delete-knappen en träffyta på 44 px och ingen på den aktuella raden', function () {
    $vy = File::get(resource_path('js/pages/Settings/Security.vue'));

    expect($vy)->toContain('v-if="!session.current" #meta');
    // UiButton bär `min-h-11` själv (UiButton.vue).
    expect(File::get(resource_path('js/components/UiButton.vue')))->toMatch('/\bmin-h-11\b/');
});

// --- M126 · 623 · remember-token och *Sign out everywhere else* -----------

/*
 * [[ADR-0116 Känd webbläsare och Kom ihåg mig]] § 7: varje väg som tar bort
 * en session byter också remember-token, annars kommer sessionen tillbaka ur
 * en remember-kaka.
 */
it('byter remember-token när en annan session raderas', function () {
    $user = User::factory()->create();
    $user->forceFill(['remember_token' => 'gammal-remember-token'])->save();

    $egen = aktivaSessionerRad($user, 'e');
    $annan = aktivaSessionerRad($user, 'f');

    withCookie(config('session.cookie'), $egen);
    actingAs($user)->delete('/settings/security/sessions/'.hash('sha256', $annan))->assertRedirect();

    expect($user->fresh()->remember_token)->not->toBe('gammal-remember-token')
        ->and($user->fresh()->remember_token)->not->toBeNull();
});

it('lämnar remember-token orörd när hashen inte träffar någon session', function () {
    $user = User::factory()->create();
    $user->forceFill(['remember_token' => 'orord-remember-token'])->save();

    $egen = aktivaSessionerRad($user, 'e');

    withCookie(config('session.cookie'), $egen);
    actingAs($user)->delete('/settings/security/sessions/'.hash('sha256', 'okänd'))->assertNotFound();

    expect($user->fresh()->remember_token)->toBe('orord-remember-token');
});

it('Sign out everywhere else tar bort andra sessioner, behåller den aktuella och byter remember-token', function () {
    $user = User::factory()->create();
    $user->forceFill(['remember_token' => 'gammal-remember-token'])->save();

    $egen = aktivaSessionerRad($user, 'e');
    $annan = aktivaSessionerRad($user, 'f');
    $tredje = aktivaSessionerRad($user, 'g');

    withCookie(config('session.cookie'), $egen);
    actingAs($user)->delete('/settings/security/sessions')->assertRedirect();

    expect(DB::table('sessions')->where('id', $egen)->exists())->toBeTrue()
        ->and(DB::table('sessions')->where('id', $annan)->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', $tredje)->exists())->toBeFalse()
        ->and($user->fresh()->remember_token)->not->toBe('gammal-remember-token')
        ->and($user->fresh()->remember_token)->not->toBeNull();

    $logg = SecurityLog::query()->where('action', 'auth.session_revoked')->sole();

    expect($logg->user_id)->toBe($user->id)
        ->and($logg->meta)->toBe(['scope' => 'others']);

    // Aldrig ett sessions-id eller en hash i raden.
    $rad = json_encode($logg->getAttributes());
    expect(str_contains($rad, $annan))->toBeFalse()
        ->and(str_contains($rad, hash('sha256', $annan)))->toBeFalse();
});

it('Sign out everywhere else gör remember-kakorna ogiltiga även utan andra sessioner', function () {
    $user = User::factory()->create();
    $user->forceFill(['remember_token' => 'gammal-remember-token'])->save();

    $egen = aktivaSessionerRad($user, 'e');

    withCookie(config('session.cookie'), $egen);
    actingAs($user)->delete('/settings/security/sessions')->assertRedirect();

    expect(DB::table('sessions')->where('id', $egen)->exists())->toBeTrue()
        ->and($user->fresh()->remember_token)->not->toBe('gammal-remember-token');

    // Raden skrivs ändå: det som hände var att remember-kakorna slutar gälla.
    expect(SecurityLog::query()->where('action', 'auth.session_revoked')->sole()->meta)
        ->toBe(['scope' => 'others']);
});

it('visar Sign out everywhere else alltid, med förklaringen om Remember me', function () {
    $vy = File::get(resource_path('js/pages/Settings/Security.vue'));

    // Knappen står utanför sessionernas v-if — en ihågkommen webbläsare utan
    // aktiv session syns inte i listan.
    expect($vy)->toContain('settings.security.sessions.sign_out_others')
        ->and($vy)->toContain('settings.security.sessions.sign_out_others_note')
        ->and($vy)->toContain("router.delete('/settings/security/sessions'");

    expect(trans('ui.settings.security.sessions.sign_out_others', [], 'en'))
        ->toBe('Sign out everywhere else');
});

it('säger vid Sign out everywhere else att agenter och API-token inte påverkas', function () {
    expect(trans('ui.settings.security.sessions.sign_out_others_note', [], 'en'))
        ->toBe('Browsers that have ticked Remember me are signed out too. This browser stays signed in until its session expires. Connected agents and API tokens keep working; you disconnect agents on their own page.');
});
