<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\from;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\withoutVite;

/*
 * Issue 51 § Beslut 6 · Felsidorna och felkodshöljet.
 *
 * respond()-closuren i bootstrap/app.php rör varken /api eller JSON-anrop,
 * så höljet `{ "error": { "code", "data" } }` ska vara exakt som förut. Det
 * är det andra testet nedan till för: den här issuen lägger kod i samma
 * withExceptions-block som API:ets felformat, och en flyttad rad där hade
 * tystnat först i produktion.
 */

it('renderar Error med status 404 på en webbrutt när debug är av', function () {
    withoutVite();
    config(['app.debug' => false]);

    get('/finns-inte')
        ->assertNotFound()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Error')
            ->where('status', 404)
            ->where('auth.user', null)
            ->has('auth.accounts', 0)
        );
});

it('delar de gemensamma propsen även för en inloggad besökare på en obefintlig URL', function () {
    withoutVite();
    config(['app.debug' => false]);

    $user = User::factory()->create();
    Account::factory()->create()->users()->attach($user, ['role' => 'owner']);

    // Utan fallback-rutten i routes/web.php körs aldrig
    // HandleInertiaRequests för en URL utan rutt, och Error.vue kraschar i
    // webbläsaren på `props.auth.user` — Inertias assertion läser bara
    // server-payloaden och kör ingen Vue, så bara den här kontrollen fångar
    // att nyckeln verkligen finns.
    actingAs($user)->get('/finns-inte')
        ->assertNotFound()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Error')
            ->where('status', 404)
            ->where('auth.user.ulid', $user->ulid)
        );
});

it('låter Laravels egen felsida stå kvar när debug är på', function () {
    withoutVite();
    config(['app.debug' => true]);

    // Ingen Inertia-rot: svaret är Laravels felsida med stacktrace, och
    // `data-page` är det attribut @inertia sätter på rotnoden.
    get('/finns-inte')
        ->assertNotFound()
        ->assertDontSee('data-page', false);
});

it('lämnar felkodshöljet på /api orört', function () {
    [, , $headers] = kontoMedMedlem();

    $främmande = Container::factory()->for(Account::factory()->create(), 'account')->create();

    getJson('/api/containers/'.Str::ulid(), $headers)
        ->assertNotFound()
        ->assertJsonPath('error.code', 'resource.not_found')
        ->assertSee('"data":{}', false);

    getJson('/api/containers/'.$främmande->ulid, $headers)
        ->assertForbidden()
        ->assertJsonPath('error.code', 'auth.forbidden')
        ->assertSee('"data":{}', false);
});

it('svarar på 419 med en omdirigering och en flash i stället för en felsida', function () {
    withoutVite();
    config(['app.debug' => false]);

    Route::get('/test-419', fn () => abort(419));

    from('/login')
        ->get('/test-419')
        ->assertRedirect('/login')
        ->assertSessionHas('status', 'session-expired');
});

/*
 * Issue 2884 · 404-sidan. En modell som saknas kastar 404 i routbindningen,
 * före SetLocale och HandleInertiaRequests; respond() kör dem då själv.
 */

it('delar auth och translations när en container eller ett objekt saknas', function (string $adress) {
    withoutVite();
    config(['app.debug' => false]);

    [$account, $user] = kontoMedMedlem();
    $container = Container::factory()->for($account, 'account')->create();

    actingAs($user)->get(str_replace(['{container}', '{saknas}'], [$container->ulid, (string) Str::ulid()], $adress))
        ->assertNotFound()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Error')
            ->where('status', 404)
            ->where('auth.user.ulid', $user->ulid)
            ->has('translations.error.not_found.heading')
        );
})->with([
    'container' => '/containers/{saknas}',
    'objekt' => '/containers/{container}/items/{saknas}',
]);

it('ger rubriken på svenska till den som valt svenska', function () {
    withoutVite();
    config(['app.debug' => false]);

    $user = User::factory()->create(['locale' => 'sv']);
    // Svenskan i appen ges bara till testarna, se LocaleResolver::allowsSwedish().
    config(['languages.swedish_testers' => [mb_strtolower($user->email)]]);

    actingAs($user)->get('/containers/'.Str::ulid())
        ->assertNotFound()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('translations.error.not_found.heading', 'Den här sidan finns inte i inventariet.')
        );
});

it('lämnar containerns delade props tomma för den som saknar åtkomst', function () {
    withoutVite();
    config(['app.debug' => false]);

    [, $främling] = kontoMedMedlem();
    $container = Container::factory()->for(Account::factory()->create(), 'account')->create();

    actingAs($främling)->get('/containers/'.$container->ulid.'/items/'.Str::ulid())
        ->assertNotFound()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Error')
            ->where('containerCounts', null)
            ->where('containerMonthCosts', null)
            ->where('containerAgentsAvailable', false)
        );
});

it('svarar 404 och inte 500 när svaret ges före sessionen', function () {
    withoutVite();
    config(['app.debug' => false, 'mcp.enabled' => false]);

    get('/oauth/authorize')->assertNotFound();
});

it('har 404-sidans texter ordagrant på båda språken', function (string $språk, array $texter) {
    expect(trans('ui.error.not_found', [], $språk))->toBe($texter);
})->with([
    'engelska' => ['en', [
        'heading' => "This page isn't in the inventory.",
        'guest_body' => 'We looked in the garage, the attic and the boat. Mimers keeps track of the things you own. This page was never one of them.',
        'body' => 'It may have been removed, or the link may be wrong.',
        'cta' => 'Get started for free',
        'home' => 'Start page',
        'pricing' => 'Pricing',
        'help' => 'Help',
    ]],
    'svenska' => ['sv', [
        'heading' => 'Den här sidan finns inte i inventariet.',
        'guest_body' => 'Vi har letat i garaget, på vinden och i båten. Mimers håller reda på det du äger. Den här sidan hörde aldrig dit.',
        'body' => 'Den kan ha tagits bort, eller så är länken fel.',
        'cta' => 'Kom igång gratis',
        'home' => 'Startsidan',
        'pricing' => 'Priser',
        'help' => 'Hjälp',
    ]],
]);

/* Källkodsprov: sidan ritas i klienten. */
it('ritar registreringsknappen och kartan bara för en gäst', function () {
    $kod = File::get(resource_path('js/pages/Error.vue'));
    $mall = substr($kod, (int) strpos($kod, '<template>'));
    [$gäst, $övriga] = explode('v-else-if="notFound"', $mall);

    expect($gäst)->toContain('v-if="notFound && guest"')
        ->toContain('href="/register"')
        ->toContain('<EmptyMap />');
    expect($övriga)->not->toContain('/register')
        ->not->toContain('EmptyMap');
});

it('kräver landingEnabled för länkarna till startsidan och priserna', function () {
    expect(File::get(resource_path('js/pages/Error.vue')))
        ->toContain('<Link v-if="landingEnabled" :href="home"')
        ->toContain('<Link v-if="landingEnabled" :href="pricing"');
});
