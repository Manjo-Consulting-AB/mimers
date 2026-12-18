<?php

use App\Models\Plan;
use App\Models\User;
use App\Support\Agent\AgentLevels;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;

/*
 * M131 · issue #2134: prissidan, `/pricing` — [[ADR-0119 Startsidan och
 * prissidan]] § 2–8.
 *
 * Sidan ritas av resources/js/pages/Pricing.vue. Här prövas serverns halva av
 * kontraktet: adressen, komponenten, propparna och att siffrorna verkligen
 * kommer ur tabellen `plan`. Att vyn ritar propparna och bär sina strängar i
 * `lang/en/ui.php` prövas i källkoden, som de andra sidproven gör
 * (GenomgangTest och SprakTest läser varje fil under resources/js).
 *
 * **Publika rutter.** Både en gäst och en inloggad ska nå sidan, så rutten
 * ligger utanför `auth` och `guest` som informationssidorna.
 *
 * Sedan M132 · issue #2179 ligger sidan bakom `pricing.landing_enabled`
 * ([[ADR-0119 Startsidan och prissidan]] § 11). Proven som ritar sidan slår på
 * flaggan; det första prövar läget utan den.
 */

beforeEach(function () {
    config(['pricing.landing_enabled' => true]);
});

it('svarar 404 för en gäst och en inloggad när flaggan är av', function () {
    config(['pricing.landing_enabled' => false]);

    get('/pricing')->assertNotFound();

    actingAs(User::factory()->create())
        ->get('/pricing')
        ->assertNotFound();
});

it('svarar 200 för en gäst och en inloggad och ritar Pricing', function () {
    withoutVite();

    get('/pricing')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Pricing')
            ->has('plans', 3)
        );

    actingAs(User::factory()->create())
        ->get('/pricing')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Pricing')
        );

    expect(route('pricing', absolute: false))->toBe('/pricing');
});

it('hämtar priset ur plan och ser en ändrad rad', function () {
    withoutVite();

    $free = Plan::query()->where('code', 'free')->firstOrFail();
    $free->update(['price_amount' => 1234]);

    get('/pricing')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plans.0.code', 'free')
            ->where('plans.0.price.amount', 1234)
            ->where('plans.0.price.currency', 'EUR')
        );
});

it('hämtar gränserna ur plan och ser en ändrad rad', function () {
    withoutVite();

    $pro = Plan::query()->where('code', 'pro')->firstOrFail();
    $pro->update([
        'limits' => [...$pro->limits, 'storage_bytes' => 7 * 1024 ** 3],
    ]);

    get('/pricing')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plans.1.code', 'pro')
            ->where('plans.1.limits.storage_bytes', 7 * 1024 ** 3)
        );
});

it('skickar de tre nya gränserna för free, pro och pro_plus', function () {
    withoutVite();

    get('/pricing')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plans.0.code', 'free')
            ->where('plans.0.limits.storage_bytes', 500 * 1024 ** 2)
            ->where('plans.0.limits.versioning_max_versions', 3)
            ->where('plans.0.limits.mcp_rate_factor', 0)
            ->where('plans.0.limits.priority_support', false)
            ->where('plans.1.code', 'pro')
            ->where('plans.1.limits.versioning_max_versions', 10)
            ->where('plans.1.limits.mcp_rate_factor', 1)
            ->where('plans.1.limits.priority_support', false)
            ->where('plans.2.code', 'pro_plus')
            ->where('plans.2.limits.versioning_max_versions', 20)
            ->where('plans.2.limits.mcp_rate_factor', 2)
            ->where('plans.2.limits.priority_support', true)
        );
});

it('gör AI-assistenter sant bara för planerna i AgentLevels::PLAN_CODES', function () {
    withoutVite();

    get('/pricing')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plans.0.code', 'free')
            ->where('plans.0.limits.ai_assistants', false)
            ->where('plans.1.code', 'pro')
            ->where('plans.1.limits.ai_assistants', true)
            ->where('plans.2.code', 'pro_plus')
            ->where('plans.2.limits.ai_assistants', true)
        );

    expect(AgentLevels::PLAN_CODES)->toContain('pro');
    expect(AgentLevels::PLAN_CODES)->toContain('pro_plus');
    expect(AgentLevels::PLAN_CODES)->not->toContain('free');
});

it('visar grundarpriset bredvid listpriset som förval', function () {
    withoutVite();

    get('/pricing')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plans.0.code', 'free')
            ->where('plans.0.founder_price', null)
            ->where('plans.1.code', 'pro')
            ->where('plans.1.price.amount', 3900)
            ->where('plans.1.founder_price.amount', 1900)
            ->where('plans.2.code', 'pro_plus')
            ->where('plans.2.price.amount', 6900)
            ->where('plans.2.founder_price.amount', 3900)
        );
});

it('visar inget grundarpris med PRICING_SHOW_FOUNDER=false', function () {
    withoutVite();

    config(['pricing.show_founder_price' => false]);

    get('/pricing')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plans.0.founder_price', null)
            ->where('plans.1.founder_price', null)
            ->where('plans.2.founder_price', null)
        );
});

it('skickar varje knapp till registreringen med planen som parameter', function () {
    withoutVite();

    get('/pricing')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plans.0.register_url', '/register')
            ->where('plans.1.register_url', '/register?plan=pro')
            ->where('plans.2.register_url', '/register?plan=pro_plus')
        );
});

it('länkar till villkoren, återbetalningspolicyn och integritetspolicyn', function () {
    withoutVite();

    get('/pricing')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('links.terms', '/terms')
            ->where('links.refund', '/refund-policy')
            ->where('links.privacy', '/privacy')
        );
});

it('har sidans ord i ui.php och inget belopp eller någon gräns', function () {
    expect(trans('ui.pricing.vat', [], 'en'))->toBe('Prices include VAT.');
    expect(trans('ui.pricing.cta.free', [], 'en'))->toBe('Get started for free');
    expect(trans('ui.pricing.cta.pro', [], 'en'))->toBe('Choose Pro');
    expect(trans('ui.pricing.cta.pro_plus', [], 'en'))->toBe('Choose Pro+');
    expect(trans('ui.pricing.rows.founder_price', [], 'en'))->toBe('Founder price');
    expect(trans('ui.pricing.most_popular', [], 'en'))->toBe('Most popular');
    expect(trans('ui.pricing.founder_explanation', [], 'en'))
        ->toBe('For subscriptions started in the first 12 months after launch. Keeps its price while the subscription runs.');

    $katalog = File::get(lang_path('en/ui.php'));
    $start = strpos($katalog, "'pricing' => [");
    $slut = strpos($katalog, "'mcp' => [", $start);

    expect($start)->not->toBeFalse();
    expect($slut)->not->toBeFalse();

    $block = substr($katalog, (int) $start, (int) $slut - (int) $start);

    // Inga belopp och inga byte-tal i språkfilen (§ 7): siffrorna kommer ur
    // tabellen `plan`, inte ur en sträng.
    expect($block)->not->toMatch('/\d+\s*(?:€|EUR|GB|MB)/');
    expect($block)->not->toContain('39 €');
    expect($block)->not->toContain('69 €');
});

it('ritar knapparna och de juridiska länkarna i Pricing.vue', function () {
    $kod = File::get(resource_path('js/pages/Pricing.vue'));

    expect($kod)->toContain(':href="plan.register_url"');
    expect($kod)->toContain("t('pricing.vat')");
    expect($kod)->toContain('v-if="plan.founder_price"');
    expect($kod)->toContain('v-if="hasFounderPrice"');

    // De juridiska länkarna står under knapparna (§ 7).
    $knapp = strpos($kod, ':href="plan.register_url"');
    $lankar = strpos($kod, ':href="props.links.terms"');

    expect($knapp)->not->toBeFalse();
    expect($lankar)->not->toBeFalse();
    expect((int) $lankar)->toBeGreaterThan((int) $knapp);
});
