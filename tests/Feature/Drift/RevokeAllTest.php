<?php

use App\Models\Agent;
use App\Models\SecurityLog;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\artisan;
use function Pest\Laravel\getJson;
use function Pest\Laravel\withCookie;

/**
 * Issue 548 · `security:revoke-all` — [[Incidentplan]] steg 2.
 *
 * Sviten kör `SESSION_DRIVER=array`; här byts det mot `database` så att en
 * webbsession är en rad som kommandot kan radera.
 */
uses(RefreshDatabase::class);

/**
 * En webbsession i databasen för användaren: rad och kaka som hör ihop.
 * Sessionsid:n är 40 tecken, annars förkastas de tyst.
 *
 * @return array{0: string, 1: string}
 */
function webbsessionFor(User $user, string $tecken): array
{
    $id = str_repeat($tecken, 40);
    $payload = base64_encode(json_encode([
        'login_web_'.sha1(SessionGuard::class) => $user->getKey(),
    ]));

    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $user->id,
        'payload' => $payload,
        'last_activity' => now()->timestamp,
    ]);

    return [config('session.cookie'), $id];
}

/**
 * Testprocessen är en och samma applikation för alla anrop, och sessionens
 * lager håller kvar det förra anropets data. Utan det här ser nästa anrop en
 * inloggning som databasen redan raderat.
 */
function glomSessionen(): void
{
    auth()->forgetGuards();
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
}

it('gör en webbsession ogiltig: kakan leder till inloggningen', function () {
    config(['session.driver' => 'database', 'session.encrypt' => false]);
    $user = User::factory()->create();
    [$kaka, $sessionsId] = webbsessionFor($user, 's');

    withCookie($kaka, $sessionsId)->get('/containers')->assertOk();

    artisan('security:revoke-all', ['--force' => true])->assertExitCode(0);

    glomSessionen();
    expect(DB::table('sessions')->count())->toBe(0);
    withCookie($kaka, $sessionsId)->get('/containers')->assertRedirect('/login');
});

it('gör en Sanctum-token ogiltig: 401', function () {
    $user = User::factory()->create();
    $token = $user->createToken('mobil')->plainTextToken;

    getJson('/api/containers', ['Authorization' => "Bearer {$token}"])->assertOk();

    artisan('security:revoke-all', ['--force' => true])->assertExitCode(0);

    glomSessionen();
    expect(DB::table('personal_access_tokens')->count())->toBe(0);
    getJson('/api/containers', ['Authorization' => "Bearer {$token}"])->assertUnauthorized();
});

it('gör en OAuth-token och dess refresh-token ogiltiga: 401 och invalid_grant', function () {
    config(['mcp.enabled' => true]);
    mcpSakerstallNycklar();

    [, $user] = mcpKonto('pro');
    $flode = mcpAnslut($user);
    mcpProvrutt();

    glomSessionen();
    getJson('/__mcp-prova', ['Authorization' => 'Bearer '.$flode['access_token']])->assertOk();

    artisan('security:revoke-all', ['--force' => true])->assertExitCode(0);

    glomSessionen();
    expect(DB::table('oauth_access_tokens')->count())->toBe(0)
        ->and(DB::table('oauth_refresh_tokens')->count())->toBe(0);
    getJson('/__mcp-prova', ['Authorization' => 'Bearer '.$flode['access_token']])->assertUnauthorized();
    mcpFornya($flode['client'], $flode['refresh_token'])->assertStatus(400);
});

it('frågar utan --force och ändrar ingenting vid nej', function () {
    $user = User::factory()->create();
    $user->createToken('mobil');
    webbsessionFor($user, 'n');

    artisan('security:revoke-all')
        ->expectsConfirmation('Revoke every login?', 'no')
        ->assertExitCode(0);

    expect(DB::table('sessions')->count())->toBe(1)
        ->and(DB::table('personal_access_tokens')->count())->toBe(1)
        ->and(SecurityLog::query()->where('action', 'system.revoke_all')->count())->toBe(0);
});

it('raderar efter ja och skriver antalen före frågan', function () {
    $user = User::factory()->create();
    $user->createToken('mobil');
    webbsessionFor($user, 'y');

    artisan('security:revoke-all')
        ->expectsOutputToContain('sessions: 1')
        ->expectsOutputToContain('personal_access_tokens: 1')
        ->expectsConfirmation('Revoke every login?', 'yes')
        ->assertExitCode(0);

    expect(DB::table('sessions')->count())->toBe(0)
        ->and(DB::table('personal_access_tokens')->count())->toBe(0);
});

it('lämnar agenternas rader och rättigheter kvar', function () {
    config(['mcp.enabled' => true]);
    mcpSakerstallNycklar();

    [, $user] = mcpKonto('pro');
    mcpAnslut($user);
    $grants = DB::table('agent_account_grant')->count();

    artisan('security:revoke-all', ['--force' => true])->assertExitCode(0);

    expect(Agent::query()->count())->toBe(1)
        ->and(DB::table('agent_account_grant')->count())->toBe($grants);
});

it('skriver system.revoke_all med antalen och inget mer', function () {
    $user = User::factory()->create();
    $user->createToken('a');
    $user->createToken('b');
    webbsessionFor($user, 'l');

    artisan('security:revoke-all', ['--force' => true])->assertExitCode(0);

    $rad = SecurityLog::query()->where('action', 'system.revoke_all')->sole();

    expect($rad->meta)->toBe([
        'sessions' => 1,
        'personal_access_tokens' => 2,
        'oauth_access_tokens' => 0,
        'oauth_refresh_tokens' => 0,
        'remember_tokens' => 0,
    ])->and($rad->user_id)->toBeNull();
});

/*
 * M126 · 623 · [[ADR-0116 Känd webbläsare och Kom ihåg mig]] § 7: kommandot
 * glömmer också varje ihågkommen webbläsare, och utdata räknar dem.
 */
it('nollställer remember-token för alla och räknar dem i utdata', function () {
    $kryssad = User::factory()->create();
    $kryssad->forceFill(['remember_token' => 'gammal-token'])->save();
    $utan = User::factory()->create();

    artisan('security:revoke-all', ['--force' => true])
        ->expectsOutputToContain('remember_tokens: 1')
        ->assertExitCode(0);

    expect($kryssad->fresh()->remember_token)->toBeNull()
        ->and($utan->fresh()->remember_token)->toBeNull();

    $rad = SecurityLog::query()->where('action', 'system.revoke_all')->sole();

    expect($rad->meta['remember_tokens'])->toBe(1);
});
