<?php

use App\Support\Help\HelpCatalog;
use App\Support\Help\HelpLibrary;
use App\Support\Plan\PlanSummary;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;

/*
 * M192 · issue 890 — de öppna sidorna och hjälpen säger samma sak som köpet
 * ([[ADR-0139 Betalningen genom Paddle]] § Konsekvenser). Inget prov når
 * Paddle: Http::fake() står i beforeEach och provet fäller om något anropar det.
 */

beforeEach(function () {
    withoutVite();
    Http::fake();
    Carbon::setTestNow('2026-12-24 12:00:00');
    config([
        'pricing.landing_enabled' => true,
        'pricing.show_founder_price' => true,
        'paddle.founder_until' => null,
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
    Http::assertNothingSent();
});

it('skickar slutdatumet till prissidan och startsidan när det är satt', function () {
    config(['paddle.founder_until' => '2027-12-31']);

    get('/pricing')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('founder_until', '2027-12-31')
        ->where('plans.1.founder_price.amount', 2900));

    get('/')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('founder_until', '2027-12-31')
        ->where('plans.1.founder_price.amount', 2900));
});

it('skickar inget datum utan slutdatum, och texten gäller open beta', function () {
    get('/pricing')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('founder_until', null)
        ->where('plans.1.founder_price.amount', 2900));

    expect(trans('ui.pricing.founder_explanation', [], 'en'))
        ->toBe("Founder price during open beta. We're still building Mimers, so you pay less. Subscribe during the beta and keep the price for as long as your subscription runs.")
        ->and(trans('ui.pricing.founder_explanation', [], 'sv'))
        ->toBe('Grundarpris under open beta. Vi bygger fortfarande på Mimers, så du betalar mindre. Teckna dig under betan och behåll priset så länge abonnemanget löper.');
});

it('har texten med datum och resten oförändrad', function () {
    $med = trans('ui.pricing.founder_explanation_until', ['date' => 'December 31, 2027'], 'en');

    expect($med)->toBe('A thank-you to our first customers. Subscribe by December 31, 2027 and keep your founder price for as long as your subscription runs. We won\'t raise it.');

    foreach (['resources/js/pages/Pricing.vue', 'resources/js/components/landing/PricingSummary.vue'] as $fil) {
        $kod = File::get(base_path($fil));

        expect($kod)->toContain("t('pricing.founder_explanation_until'")
            ->toContain("t('pricing.founder_explanation')");
    }
});

it('visar grundarpriset hela slutdagen men inte dagen efter, på båda sidorna', function () {
    config(['paddle.founder_until' => '2026-12-24']);

    get('/pricing')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('plans.1.founder_price.amount', 2900));

    Carbon::setTestNow('2026-12-25 00:00:01');

    get('/pricing')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('founder_until', null)
        ->where('plans.1.founder_price', null)
        ->where('plans.2.founder_price', null));

    get('/')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('founder_until', null)
        ->where('plans.1.founder_price', null)
        ->where('plans.2.founder_price', null));
});

it('länkar ingen knapp till registreringen med ?plan=', function () {
    get('/pricing')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('plans.0.register_url', '/register')
        ->where('plans.1.register_url', '/register')
        ->where('plans.2.register_url', '/register'));

    foreach (['resources/js/pages/Welcome.vue', 'resources/js/pages/Pricing.vue', 'resources/js/components/landing/PricingSummary.vue'] as $fil) {
        expect(File::get(base_path($fil)))->not->toContain('?plan=')->not->toContain('register?plan');
    }

    expect(File::get(base_path('app/Http/Controllers/PricingController.php')))->not->toContain("'plan' =>");
});

it('visar uppgraderingsartikeln på båda språken bara när betalningen är på', function () {
    $id = 'how-do-i-upgrade-or-cancel';

    config(['paddle.enabled' => false]);

    foreach (['en', 'sv'] as $sprak) {
        expect(artikelnFinns($id, $sprak))->toBeFalse();
    }

    config([
        'paddle.enabled' => true,
        'paddle.environment' => 'sandbox',
        'paddle.api_key' => 'k',
        'paddle.client_token' => 'c',
        'paddle.webhook_secret' => 'w',
        'paddle.prices' => ['pro' => 'a', 'pro_founder' => 'b', 'pro_plus' => 'c', 'pro_plus_founder' => 'd'],
    ]);

    expect(artikelnFinns($id, 'en'))->toBeTrue()
        ->and(artikelnFinns($id, 'sv'))->toBeTrue();

    expect(HelpCatalog::PAYMENT_ARTICLES)->toContain($id);
});

function artikelnFinns(string $id, string $sprak): bool
{
    $artikel = (new HelpLibrary)->catalog($sprak)->article($id);

    if ($artikel === null) {
        return false;
    }

    expect($artikel->category)->toBe('plans')
        ->and($artikel->title)->toBe($sprak === 'en' ? 'How do I upgrade or cancel?' : 'Hur uppgraderar jag eller säger upp?');

    return true;
}

it('låter en uttrycklig begäran om grundarpriset vinna över slutdatumet', function () {
    config(['paddle.founder_until' => '2026-12-23']);

    $summary = app(PlanSummary::class);

    expect($summary->plans(true)[1]['founder_price']['amount'])->toBe(2900)
        ->and($summary->plans()[1]['founder_price'])->toBeNull();
});

it('sätter en asterisk på etiketten och förklaringen, men bara när etiketten syns', function () {
    foreach ([
        'resources/js/pages/Pricing.vue' => 'offerFor',
        'resources/js/components/landing/PricingSummary.vue' => 'props.offerFor',
    ] as $fil => $erbjudande) {
        $kod = File::get(base_path($fil));

        expect($kod)->toContain("* {{ t('pricing.rows.founder_price') }}</p>")
            ->toContain("{{ hasFounderLabel ? '* ' : '' }}{{ founderExplanation }}")
            ->toContain("props.plans.some((plan) => plan.founder_price !== null && !{$erbjudande}(plan.code))");
    }
});
