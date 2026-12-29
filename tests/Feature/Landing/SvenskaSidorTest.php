<?php

use App\Models\User;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\withHeader;
use function Pest\Laravel\withoutVite;
use function Pest\Laravel\withSession;

/*
 * M193 · issue #2869: startsidan och prissidan på svenska,
 * [[ADR-0133 Svenska som andra språk]] § Tillägg 2026-12-26.
 *
 * Länkarna ritas i klienten, så serverns del (proppen `publicPaths`) prövas
 * som svar och komponenternas del i källkoden.
 */

beforeEach(function () {
    config(['pricing.landing_enabled' => true, 'pricing.landing_swedish' => true]);
    withoutVite();
});

/**
 * Proppar och HTML för en adress.
 *
 * @return array{props: array<string, mixed>, html: string}
 */
function svenskaSidanSvar(string $url): array
{
    $svar = get($url)->assertOk();

    return ['props' => $svar->viewData('page')['props'], 'html' => (string) $svar->getContent()];
}

it('har svenskan avstängd som förval', function () {
    expect((require config_path('pricing.php'))['landing_swedish'])->toBeFalse()
        ->and(File::get(base_path('.env.example')))->toContain("\nLANDING_SWEDISH=false\n");
});

it('svarar 404 på de svenska adresserna och visar engelska när en flagga är av', function (string $flagga) {
    config([$flagga => false]);

    get('/sv')->assertNotFound();
    get('/sv/pricing')->assertNotFound();

    withSession(['public_language' => 'sv']);

    $svar = svenskaSidanSvar('/security');

    expect($svar['props']['locale'])->toBe('en')
        ->and($svar['props']['publicPaths']['alternate'])->toBeNull()
        ->and($svar['html'])->toContain('<html lang="en"')
        ->not->toContain('hreflang=');

    actingAs(User::factory()->create());

    get('/sv')->assertNotFound();
    get('/sv/pricing')->assertNotFound();
})->with(['pricing.landing_swedish', 'pricing.landing_enabled']);

it('skriver inga alternates på de engelska sidorna när svenskan är av', function () {
    config(['pricing.landing_swedish' => false]);

    foreach (['/', '/pricing'] as $url) {
        $svar = svenskaSidanSvar($url);

        expect($svar['html'])->not->toContain('hreflang=')
            ->and($svar['props']['publicPaths'])->toBe(['home' => '/', 'pricing' => '/pricing', 'alternate' => null]);
    }
});

it('visar svenska texter för en gäst med samma planer som på engelska', function (string $engelsk, string $svensk, string $komponent, string $nyckel) {
    $en = svenskaSidanSvar($engelsk);
    $sv = svenskaSidanSvar($svensk);

    get($svensk)->assertInertia(fn (AssertableInertia $page) => $page->component($komponent));

    expect($sv['html'])->toContain('<html lang="sv"')
        ->and($sv['props']['locale'])->toBe('sv')
        ->and(data_get($sv['props']['translations'], $nyckel))->toBe(trans("ui.{$nyckel}", [], 'sv'))
        ->and(trans("ui.{$nyckel}", [], 'sv'))->not->toBe(trans("ui.{$nyckel}", [], 'en'))
        ->and($sv['props']['plans'])->toBe($en['props']['plans'])
        ->and($sv['props']['founder_until'])->toBe($en['props']['founder_until']);
})->with([
    'startsidan' => ['/', '/sv', 'Welcome', 'landing.pricing.heading'],
    'prissidan' => ['/pricing', '/sv/pricing', 'Pricing', 'pricing.heading'],
]);

it('visar raden om assistentens åtkomst ordagrant på båda språken', function (string $url, string $text) {
    expect(data_get(svenskaSidanSvar($url)['props']['translations'], 'landing.ai.body'))->toBe($text);
})->with([
    'engelska' => ['/', 'Assistant access is off by default and enabled per container. An assistant can never see or do more than you can.'],
    'svenska' => ['/sv', 'Assistentens åtkomst är avstängd från början och slås på för en container i taget. En assistent kan aldrig se eller göra mer än du själv.'],
]);

it('behåller svenskan på de andra öppna sidorna tills en engelsk öppnas', function (string $engelsk) {
    get('/sv')->assertOk();

    foreach (['/login', '/register', '/security'] as $url) {
        expect(svenskaSidanSvar($url)['props']['locale'])->toBe('sv');
    }

    get($engelsk)->assertOk();

    expect(svenskaSidanSvar('/login')['props']['locale'])->toBe('en');
})->with(['/', '/pricing']);

it('läser aldrig Accept-Language', function () {
    withHeader('Accept-Language', 'sv');

    foreach (['/', '/pricing', '/security', '/login'] as $url) {
        expect(svenskaSidanSvar($url)['props']['locale'])->toBe('en');
    }
});

it('skickar en inloggad vidare och låter inte sessionen styra språket', function () {
    actingAs(User::factory()->create(['locale' => 'en_GB']));
    withSession(['public_language' => 'sv']);

    get('/sv')->assertRedirect(route('dashboard'));
    get('/sv/pricing')->assertRedirect(route('pricing'));

    $svar = svenskaSidanSvar('/pricing');

    expect($svar['props']['locale'])->toBe('en')
        ->and($svar['props']['publicPaths'])->toBe(['home' => '/', 'pricing' => '/pricing', 'alternate' => null]);
});

it('skriver canonical och de tre alternates på alla fyra sidorna', function (string $url, string $engelsk, string $svensk) {
    $html = svenskaSidanSvar($url)['html'];

    expect($html)->toContain('<link rel="canonical" href="'.url($url).'">')
        ->toContain('<link rel="alternate" hreflang="en" href="'.url($engelsk).'">')
        ->toContain('<link rel="alternate" hreflang="sv" href="'.url($svensk).'">')
        ->toContain('<link rel="alternate" hreflang="x-default" href="'.url($engelsk).'">')
        ->and(substr_count($html, 'rel="alternate"'))->toBe(3);
})->with([
    ['/', '/', '/sv'],
    ['/sv', '/', '/sv'],
    ['/pricing', '/pricing', '/sv/pricing'],
    ['/sv/pricing', '/pricing', '/sv/pricing'],
]);

it('ger prissidan titel och beskrivning på sidans språk', function () {
    foreach (['en' => '/pricing', 'sv' => '/sv/pricing'] as $språk => $url) {
        expect(svenskaSidanSvar($url)['html'])
            ->toContain('<title inertia>'.e(trans('ui.pricing.title', [], $språk)).' · ')
            ->toContain('<meta name="description" content="'.e(trans('ui.pricing.intro', [], $språk)).'">');
    }
});

it('ger länkarna och språkbytet efter sidans språk', function () {
    $svenska = ['home' => '/sv', 'pricing' => '/sv/pricing'];
    $engelska = ['home' => '/', 'pricing' => '/pricing'];
    $tillSvenska = fn (string $url): array => ['url' => $url, 'label' => 'Svenska', 'locale' => 'sv'];
    $tillEngelska = fn (string $url): array => ['url' => $url, 'label' => 'English', 'locale' => 'en'];

    foreach ([
        '/' => [...$engelska, 'alternate' => $tillSvenska('/sv')],
        '/pricing' => [...$engelska, 'alternate' => $tillSvenska('/sv/pricing')],
        '/sv' => [...$svenska, 'alternate' => $tillEngelska('/')],
        '/sv/pricing' => [...$svenska, 'alternate' => $tillEngelska('/pricing')],
        // Sessionen är svensk efter raden ovan.
        '/security' => [...$svenska, 'alternate' => null],
    ] as $url => $väntat) {
        expect(svenskaSidanSvar($url)['props']['publicPaths'])->toBe($väntat);
    }
});

it('ritar språklänken som en vanlig a i menyn och sidfoten', function () {
    $meny = File::get(resource_path('js/components/landing/PublicHeader.vue'));
    $sidfot = File::get(resource_path('js/components/landing/PublicFooter.vue'));
    $skal = File::get(resource_path('js/components/AuthSplitLayout.vue'));

    foreach ([$meny, $sidfot] as $kod) {
        preg_match('/<a\s+v-if="alternate"[^>]*>/', $kod, $länk);

        expect($länk[0] ?? '')->toContain(':href="alternate.url"')
            ->toContain(':lang="alternate.locale"')
            ->toContain(':hreflang="alternate.locale"')
            ->toContain(':class="linkClass"');
    }

    // Direkt före *Log in* och från md: i menyn, sist i sidfoten.
    expect($meny)->toContain('max-md:hidden')
        ->toMatch('/\{\{ alternate\.label \}\}\s*<\/a>\s*<Link href="\/login"/')
        ->and($sidfot)->toMatch('/\{\{ alternate\.label \}\}\s*<\/a>\s*<\/nav>/')
        ->and($meny)->toContain('<Link :href="home"')
        ->and($skal)->toContain('<Link :href="home"')
        ->not->toContain('href="/" ');
});

it('säger på svenska att en informationssida bara finns på engelska', function () {
    expect(svenskaSidanSvar('/privacy')['props']['english_only'])->toBeFalse();

    get('/sv')->assertOk();

    $props = svenskaSidanSvar('/privacy')['props'];

    expect($props['english_only'])->toBeTrue()
        ->and($props['body'])->not->toBeNull();

    $kod = File::get(resource_path('js/pages/Info.vue'));

    expect($kod)->toContain('<p v-if="english_only" class="mb-6 text-ink-muted">{{ t(\'info.english_only\') }}</p>')
        ->and(substr_count($kod, ':lang="english_only ? \'en\' : undefined"'))->toBe(3);
});

it('säger det också till en inloggad med svenska', function () {
    $user = User::factory()->create(['locale' => 'sv_SE']);
    actingAs($user);

    expect(svenskaSidanSvar('/privacy')['props']['english_only'])->toBeTrue();
});

/* M193 · issue #2880: menyn ska rymmas på en rad från md:, också på svenska. */
it('har 16 px mellan menyns delar från md: och 24 px från lg:', function () {
    $meny = File::get(resource_path('js/components/landing/PublicHeader.vue'));

    // Raden, <nav> och gruppen till höger. Klasserna före md: är desamma som förut.
    expect($meny)->toContain('flex-wrap items-center gap-x-3 gap-y-2 px-4 md:gap-x-4 lg:gap-x-6"')
        ->toContain('class="hidden items-center gap-x-6 md:flex md:gap-x-4 lg:gap-x-6"')
        ->toContain('class="ml-auto flex items-center gap-x-3 md:gap-x-4 lg:gap-x-6"')
        ->not->toContain('md:gap-x-6');
});
