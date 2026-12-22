<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\get;
use function Pest\Laravel\withCookie;

/*
 * Innehållet i `sessions.payload` är krypterat som förval. Testmiljön kör
 * `SESSION_DRIVER=array` (phpunit.xml), så de två sista proven byter till
 * `database` och sätter krypteringen på uttryckligen, som förvalet gör.
 */

function sessionskrypteringKonfig(): array
{
    $miljo = getenv('SESSION_ENCRYPT');
    putenv('SESSION_ENCRYPT');
    unset($_ENV['SESSION_ENCRYPT'], $_SERVER['SESSION_ENCRYPT']);

    try {
        return require base_path('config/session.php');
    } finally {
        if ($miljo !== false) {
            putenv('SESSION_ENCRYPT='.$miljo);
        }
    }
}

function sessionskrypteringRutter(): void
{
    config([
        'session.driver' => 'database',
        'session.encrypt' => true,
    ]);

    Route::middleware('web')->get('/_sessionskryptering/satt', function () {
        session(['hemlighet' => 'tulpanlok-4711']);

        return response('ok');
    });
    Route::middleware('web')->get('/_sessionskryptering/las', fn () => response((string) session('hemlighet', 'tomt')));
}

it('krypterar sessionen som förval och har det i .env.example', function () {
    expect(sessionskrypteringKonfig()['encrypt'])->toBeTrue()
        ->and(file_get_contents(base_path('.env.example')))->toContain("\nSESSION_ENCRYPT=true\n");
});

it('lägger inget värde i klartext i sessions.payload men läser det i nästa anrop', function () {
    sessionskrypteringRutter();

    get('/_sessionskryptering/satt')->assertOk();

    $rad = DB::table('sessions')->first();
    expect($rad)->not->toBeNull();

    $payload = (string) $rad->payload;
    expect($payload)->not->toContain('tulpanlok-4711')
        ->and((string) base64_decode($payload, false))->not->toContain('tulpanlok-4711');

    withCookie(config('session.cookie'), $rad->id);
    get('/_sessionskryptering/las')->assertOk()->assertSee('tulpanlok-4711');
});

it('ger en tom session, inte ett fel, för en okrypterad rad från före bytet', function () {
    // vakt: krypteringen sätts uttryckligen i provet, så det är grönt redan på basen; det låser att gamla klartextrader inte kraschar.
    sessionskrypteringRutter();

    $id = str_repeat('o', 40);
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => null,
        'ip_address' => '203.0.113.7',
        'user_agent' => 'test',
        'payload' => base64_encode(serialize(['hemlighet' => 'tulpanlok-4711'])),
        'last_activity' => now()->timestamp,
    ]);

    withCookie(config('session.cookie'), $id);
    get('/_sessionskryptering/las')->assertOk()->assertSee('tomt');
});
