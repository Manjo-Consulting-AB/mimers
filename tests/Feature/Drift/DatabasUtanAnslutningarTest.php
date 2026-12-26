<?php

use App\Http\Middleware\ScrubSentryEvent;
use App\Support\Database\ConnectionLimit;
use App\Support\Mcp\ContainerGate;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Sentry\Event;
use Sentry\EventHint;

use function Pest\Laravel\call;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

/*
 * Issue 2838 · En databas utan lediga anslutningar ger 503, inte 500.
 */

// Provet räknar frågor, så tiden fryses (FragerakningTest).
beforeEach(fn () => Carbon::setTestNow(Carbon::now()));

function anslutningsfel(int $nummer = 1040, string $sqlstate = 'HY000', string $sql = 'select 1'): QueryException
{
    $pdo = new PDOException("SQLSTATE[$sqlstate] [$nummer] Too many connections", $nummer);
    $pdo->errorInfo = [$sqlstate, $nummer, 'Too many connections'];

    return new QueryException('mariadb', $sql, [], $pdo);
}

function dubblettfel(): QueryException
{
    $pdo = new PDOException('SQLSTATE[23000]: Duplicate entry');
    $pdo->errorInfo = ['23000', 1062, 'Duplicate entry'];

    return new QueryException('mariadb', 'insert into users', [], $pdo);
}

/** Rutter utanför web- och api-grupperna, så att inget annat hinner fråga databasen. */
function rutaSomKastar(string $uri, Closure $undantag): void
{
    Route::match(['GET', 'POST'], $uri, fn () => throw $undantag());
}

function vantaSvarsrubriker($svar): void
{
    $svar->assertStatus(503)->assertHeader('Retry-After', '60');

    expect($svar->headers->get('Cache-Control'))->toContain('no-store');
}

it('känner igen numren, i errorInfo eller som kod', function (int $nummer, string $sqlstate) {
    $iErrorInfo = new PDOException('x');
    $iErrorInfo->errorInfo = [$sqlstate, $nummer, 'x'];

    expect(ConnectionLimit::matches(anslutningsfel($nummer, $sqlstate)))->toBeTrue()
        ->and(ConnectionLimit::matches($iErrorInfo))->toBeTrue()
        ->and(ConnectionLimit::matches(new PDOException('x', $nummer)))->toBeTrue()
        ->and(ConnectionLimit::matches(new RuntimeException('omslag', 0, anslutningsfel($nummer, $sqlstate))))->toBeTrue();
})->with([
    [1040, 'HY000'],
    [1040, '08004'],
    [1203, 'HY000'],
    [1226, 'HY000'],
]);

it('känner inte igen andra fel, och läser inte texten', function () {
    expect(ConnectionLimit::matches(dubblettfel()))->toBeFalse()
        ->and(ConnectionLimit::matches(new PDOException('SQLSTATE[HY000] [1040] Too many connections')))->toBeFalse()
        ->and(ConnectionLimit::matches(new RuntimeException('Too many connections', 1040)))->toBeFalse();
});

it('ger ett annat databasfel samma 500 som förut', function () {
    config(['app.debug' => false]);
    rutaSomKastar('/api/_test/dubblett', dubblettfel(...));

    $svar = getJson('/api/_test/dubblett')->assertStatus(500)->assertHeaderMissing('Retry-After');

    expect($svar->json('error.code'))->toBe('server.error');
});

it('svarar 503 med server.unavailable i höljet', function (string $uri, bool $debug) {
    config(['app.debug' => $debug, 'mcp.enabled' => true]);
    rutaSomKastar($uri, anslutningsfel(...));

    $svar = getJson($uri);

    vantaSvarsrubriker($svar);
    $svar->assertExactJson(['error' => ['code' => 'server.unavailable', 'data' => ['retry_after_seconds' => 60]]]);
})->with(['/api/_test/full', '/mcp'])->with([false, true]);

it('svarar 503 på /mcp när felet fångas inne i ett verktyg', function () {
    config(['app.debug' => false, 'mcp.enabled' => true]);

    [$agent, $token] = mcpAgentMedToken();
    mcpEgenContainer($agent);
    app()->bind(ContainerGate::class, fn () => throw anslutningsfel());

    $svar = mcpVerktyg($token, 'containers_list');

    vantaSvarsrubriker($svar);
    $svar->assertJsonPath('error.code', 'server.unavailable')
        ->assertJsonPath('error.data.retry_after_seconds', 60);
});

it('ger webben den fristående sidan utan en enda databasfråga', function (string $sprak) {
    config(['app.debug' => false]);
    app()->setLocale($sprak);
    rutaSomKastar('/_test/full', anslutningsfel(...));

    $fragor = 0;
    DB::listen(function () use (&$fragor) {
        $fragor++;
    });

    $svar = get('/_test/full?a=1');

    vantaSvarsrubriker($svar);
    $svar->assertSee('<html lang="'.$sprak.'">', false)
        ->assertSee(__('ui.error.503'))
        ->assertSee(__('ui.error.503_saved'))
        ->assertSee(__('ui.error.503_retry'))
        ->assertSee('_test/full?a=1', false)
        ->assertDontSee('data-page', false);

    expect($fragor)->toBe(0);
})->with(['en', 'sv']);

it('svarar 503 på en riktig webbrutt när varje fråga faller', function () {
    config(['app.debug' => false]);
    [, $user] = kontoMedMedlem();

    // Faller varje fråga måste sidan klara sig helt utan databasen.
    DB::beforeExecuting(fn () => throw new PDOException('x', 1040));

    $svar = Pest\Laravel\actingAs($user)->get('/settings');

    vantaSvarsrubriker($svar);
    $svar->assertSee(__('ui.error.503'));
});

it('ger ett Inertia-anrop 503 utan omdirigering och utan död länk', function (string $metod) {
    config(['app.debug' => false]);
    rutaSomKastar('/_test/full-inertia', anslutningsfel(...));

    $svar = call($metod, '/_test/full-inertia', server: ['HTTP_X_INERTIA' => 'true']);

    vantaSvarsrubriker($svar);
    $svar->assertHeaderMissing('Location')
        ->assertHeaderMissing('X-Inertia')
        ->assertSee(__('ui.error.503'))
        ->assertDontSee('<a ', false);
})->with(['GET', 'POST']);

it('leder försök igen efter ett formulär tillbaka till formuläret', function () {
    config(['app.debug' => false]);
    rutaSomKastar('/_test/full-formular', anslutningsfel(...));

    call('POST', '/_test/full-formular', server: ['HTTP_REFERER' => url('/settings/profile')])
        ->assertSee('href="'.url('/settings/profile').'"', false);

    call('POST', '/_test/full-formular', server: ['HTTP_REFERER' => 'https://annan.example/x'])
        ->assertDontSee('annan.example');
});

it('har texterna ordagrant på båda språken', function () {
    expect([__('ui.error.503', [], 'en'), __('ui.error.503_saved', [], 'en'), __('ui.error.503_retry', [], 'en')])
        ->toBe(['Mimers is busy right now. Try again in a minute.', 'Nothing you have saved is lost.', 'Try again'])
        ->and([__('ui.error.503', [], 'sv'), __('ui.error.503_saved', [], 'sv'), __('ui.error.503_retry', [], 'sv')])
        ->toBe(['Mimers är överbelastat just nu. Försök igen om en minut.', 'Inget du har sparat har försvunnit.', 'Försök igen']);
});

it('samlar anslutningsfelen i ett Sentry-ärende per miljö', function () {
    config(['sentry.environment' => 'staging']);

    $avtryck = fn (Throwable $e) => ScrubSentryEvent::beforeSend(
        Event::createEvent(),
        EventHint::fromArray(['exception' => $e]),
    )->getFingerprint();

    expect($avtryck(anslutningsfel(sql: 'select * from cache')))
        ->toBe(['database-connection-limit', 'staging'])
        ->toBe($avtryck(anslutningsfel(sql: 'select * from sessions')))
        ->and($avtryck(dubblettfel()))->toBe([]);
});
