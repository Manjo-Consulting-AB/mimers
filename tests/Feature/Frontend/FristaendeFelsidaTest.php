<?php

use App\Models\Agent;
use App\Models\Attachment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\call;
use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;

/*
 * Issue 2892 · Den fristående felsidan, för fel som kastas innan de delade
 * propparna finns.
 */

// Provet räknar frågor, så tiden fryses (FragerakningTest).
beforeEach(function () {
    Carbon::setTestNow(Carbon::now());
    withoutVite();
    config(['app.debug' => false]);
});

it('ger den fristående sidan utan en databasfråga när routbindningen kastar', function () {
    [, $user] = kontoMedMedlem();
    $fragor = 0;
    $harKastat = false;

    DB::listen(function () use (&$fragor) {
        $fragor++;
    });
    Route::bind('trasig', function () use (&$fragor, &$harKastat) {
        // Bara frågorna efter kastet räknas, alltså felsidans.
        $harKastat = true;
        $fragor = 0;

        throw new RuntimeException('bindning');
    });
    Route::middleware('web')->get('/_test/bindning/{trasig}', fn () => 'nej');

    actingAs($user)->get('/_test/bindning/1')
        ->assertStatus(500)
        ->assertSee(__('ui.error.500'))
        ->assertDontSee('data-page', false);

    expect($harKastat)->toBeTrue()
        ->and($fragor)->toBe(0);
});

it('ger 403 den fristående sidan på en rutt utan session', function () {
    config(['mcp.enabled' => true]);
    $bilaga = Attachment::factory()->create();
    // Raden skrivs direkt: en riktig anslutning går genom webben och lämnar
    // delade proppar kvar i testprocessen.
    [$konto, $user] = kontoMedMedlem();
    $agent = new Agent;
    $agent->user_id = $user->id;
    $agent->account_id = $konto->id;
    $agent->oauth_client_id = (string) Str::uuid();
    $agent->name = 'Claude';
    $agent->save();

    // Utan signatur, som en utgången länk.
    get('/mcp-files/'.$bilaga->ulid.'/'.$agent->ulid)
        ->assertForbidden()
        ->assertSee(__('ui.error.403'))
        ->assertDontSee('data-page', false);
});

it('ger 404 före sessionen texten och inte nyckeln', function () {
    config(['mcp.enabled' => false]);

    get('/oauth/authorize')
        ->assertNotFound()
        ->assertSee(__('ui.error.not_found.heading'))
        ->assertSee(__('ui.error.not_found.body'))
        ->assertDontSee('error.not_found')
        ->assertDontSee('data-page', false);
});

it('ger den fristående sidan och rapporterar felet när en delad propp kastar', function () {
    Exceptions::fake();
    [, $user] = kontoMedMedlem();

    Route::middleware('web')->get('/_test/propp', function () {
        Inertia::share('trasig', fn () => throw new RuntimeException('propp'));

        throw new RuntimeException('controller');
    });

    actingAs($user)->get('/_test/propp')
        ->assertStatus(500)
        ->assertSee(__('ui.error.500'))
        ->assertDontSee('data-page', false);

    Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'propp');
});

it('ritar Error med delade proppar vid 500 i en controller', function () {
    [, $user] = kontoMedMedlem();
    Route::middleware('web')->get('/_test/controller', fn () => throw new RuntimeException('controller'));

    actingAs($user)->get('/_test/controller')
        ->assertStatus(500)
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Error')
            ->where('status', 500)
            ->where('auth.user.ulid', $user->ulid)
        );
});

it('har rätt text för varje status på båda språken', function (string $sprak, int $status) {
    app()->setLocale($sprak);
    Route::get('/_test/status', fn () => abort($status));

    $svar = get('/_test/status')
        ->assertStatus($status)
        ->assertSee('<html lang="'.$sprak.'">', false)
        ->assertSee('<title>'.__('ui.error.title', ['status' => $status]).'</title>', false)
        ->assertSee('<p>'.$status.'</p>', false)
        ->assertSee('href="'.url('/').'"', false)
        ->assertSee(__('ui.common.home'));

    if ($status === 404) {
        $svar->assertSee(__('ui.error.not_found.heading'))->assertSee(__('ui.error.not_found.body'));
    } else {
        $svar->assertSee(__('ui.error.'.$status));
    }
})->with(['en', 'sv'])->with([403, 404, 429, 500]);

it('utelämnar länken för ett Inertia-anrop', function (string $metod) {
    Route::match(['GET', 'POST'], '/_test/inertia', fn () => abort(500));

    call($metod, '/_test/inertia', server: ['HTTP_X_INERTIA' => 'true'])
        ->assertStatus(500)
        ->assertSee(__('ui.error.500'))
        ->assertDontSee('<a ', false);
})->with(['GET', 'POST']);
