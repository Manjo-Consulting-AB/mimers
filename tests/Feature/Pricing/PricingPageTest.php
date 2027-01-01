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

    $pro = Plan::query()->where('code', 'pro')->firstOrFail();
    $pro->update(['price_amount' => 1234]);

    get('/pricing')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plans.1.code', 'pro')
            ->where('plans.1.price.amount', 1234)
            ->where('plans.1.price.currency', 'EUR')
            ->where('plans.1.prices.EUR', 1234)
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
            ->where('plans.1.founder_price.amount', 2900)
            ->where('plans.2.code', 'pro_plus')
            ->where('plans.2.price.amount', 6900)
            ->where('plans.2.founder_price.amount', 4900)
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

it('skickar varje knapp till registreringen utan planen som parameter', function () {
    withoutVite();

    get('/pricing')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plans.0.register_url', '/register')
            ->where('plans.1.register_url', '/register')
            ->where('plans.2.register_url', '/register')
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
    expect(trans('ui.pricing.vat', [], 'en'))->toBe('Prices include VAT or sales tax.');
    expect(trans('ui.pricing.cta.free', [], 'en'))->toBe('Get started for free');
    expect(trans('ui.pricing.cta.pro', [], 'en'))->toBe('Choose Pro');
    expect(trans('ui.pricing.cta.pro_plus', [], 'en'))->toBe('Choose Pro+');
    expect(trans('ui.pricing.rows.founder_price', [], 'en'))->toBe('Founder price');
    expect(trans('ui.pricing.most_popular', [], 'en'))->toBe('Most popular');
    expect(trans('ui.pricing.founder_explanation', [], 'en'))
        ->toBe("Founder price during open beta. We're still building Mimers, so you pay less. Subscribe during the beta and keep the price for as long as your subscription runs.");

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

it('har grundarpriset på korten, utan decimaler och utan överstrykning', function () {
    $kod = File::get(resource_path('js/pages/Pricing.vue'));

    expect(trans('ui.pricing.founder_keep', [], 'en'))->toBe('Yours for as long as you stay subscribed.');
    expect(trans('ui.pricing.regular_price', [], 'en'))->toBe('Regular price: :price');

    preg_match('/function priceLabel\(.*?\n\}/s', $kod, $etikett);
    expect($etikett[0] ?? '')->toContain('wholeWithoutDecimals: true');

    $start = strpos($kod, '<template v-if="plan.founder_price">');
    $slut = strpos($kod, '</template>', (int) $start);
    $founder = substr($kod, (int) $start, (int) $slut - (int) $start);
    expect($start)->not->toBeFalse();
    expect($founder)->toContain('pricing.founder_keep')->toContain('pricing.regular_price');

    $annars = substr($kod, (int) $slut, (int) strpos($kod, '</article>', (int) $slut) - (int) $slut);
    expect($annars)->not->toContain('founder_keep')->not->toContain('regular_price');
    expect($kod)->not->toContain('line-through');
});

it('har de tre nya raderna i jämförelsens ordning', function () {
    $kod = File::get(resource_path('js/pages/Pricing.vue'));

    preg_match('/const COMPARISON_ROWS = \[(.*?)\];/s', $kod, $traff);

    $rader = array_values(array_filter(array_map(
        static fn (string $rad): string => trim($rad, " \t\n\r\0\x0B',"),
        explode("\n", $traff[1] ?? ''),
    )));

    expect($rader)->toContain('versioning_max_versions', 'mcp_rate_factor', 'priority_support', 'family_members')
        ->and(array_search('versioning_max_versions', $rader, true))
        ->toBe(array_search('max_file_bytes', $rader, true) + 1)
        ->and(array_search('mcp_rate_factor', $rader, true))
        ->toBe(array_search('ai_assistants', $rader, true) + 1)
        ->and(array_search('family_members', $rader, true))
        ->toBe(array_search('priority_support', $rader, true) + 1)
        ->and(end($rader))->toBe('family_members');
});

it('formaterar de tre nya cellerna ur plan.limits', function () {
    $kod = File::get(resource_path('js/pages/Pricing.vue'));

    expect($kod)->toContain("t('pricing.per_item', { count: value })")
        ->and($kod)->toContain("t('pricing.standard')")
        ->and($kod)->toContain("t('pricing.times_standard', { factor: value })");

    expect(trans('ui.pricing.rows.versioning_max_versions', [], 'en'))->toBe('Version history')
        ->and(trans('ui.pricing.rows.mcp_rate_factor', [], 'en'))->toBe('Agent request limits')
        ->and(trans('ui.pricing.rows.priority_support', [], 'en'))->toBe('Priority support')
        ->and(trans('ui.pricing.per_item', [], 'en'))->toBe(':count per item')
        ->and(trans('ui.pricing.standard', [], 'en'))->toBe('Standard')
        ->and(trans('ui.pricing.times_standard', [], 'en'))->toBe(':factor× standard');
});

it('svarar på skillnaden mellan Pro och Pro+ och vad prioriterad support innebär', function () {
    expect(trans('ui.pricing.faq.switch.answer', [], 'en'))
        ->toBe('Yes. Pro+ adds more storage, a longer version history, higher limits for AI assistants, priority support and family sharing. Everything else is the same.')
        ->and(trans('ui.pricing.faq.priority.question', [], 'en'))
        ->toBe('What does priority support mean?')
        ->and(trans('ui.pricing.faq.priority.answer', [], 'en'))
        ->toBe('Support requests from Pro+ accounts are answered first. We don\'t promise a specific response time.');

    $kod = File::get(resource_path('js/pages/Pricing.vue'));

    expect($kod)->toContain("['switch', 'cancel', 'downgrade', 'refund', 'priority']");
});

it('hämtar de nya gränserna ur plan och ser en ändrad rad', function () {
    withoutVite();

    $pro = Plan::query()->where('code', 'pro')->firstOrFail();
    $pro->update([
        'limits' => [
            ...$pro->limits,
            'versioning_max_versions' => 5,
            'mcp_rate_factor' => 3,
            'priority_support' => true,
        ],
    ]);

    get('/pricing')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plans.1.code', 'pro')
            ->where('plans.1.limits.versioning_max_versions', 5)
            ->where('plans.1.limits.mcp_rate_factor', 3)
            ->where('plans.1.limits.priority_support', true)
        );
});

/*
 * Klart när (M177 · issue 2562, [[ADR-0128 Pro+ Familj]] § Beslut 1):
 * jämförelsen har raden Family sharing direkt efter Priority support, och
 * cellen läses ur `limits.family_members`: 0 är Not included, annars talet
 * plus ett — inget hårdkodat tal i vyn.
 */
it('visar Family sharing ur limits.family_members och säger Not included eller talet plus ett', function () {
    withoutVite();

    get('/pricing')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plans.0.code', 'free')
            ->where('plans.0.limits.family_members', 0)
            ->where('plans.1.code', 'pro')
            ->where('plans.1.limits.family_members', 0)
            ->where('plans.2.code', 'pro_plus')
            ->where('plans.2.limits.family_members', 4)
        );

    $plus = Plan::query()->where('code', 'pro_plus')->firstOrFail();
    $plus->update([
        'limits' => [...$plus->limits, 'family_members' => 6],
    ]);

    get('/pricing')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plans.2.code', 'pro_plus')
            ->where('plans.2.limits.family_members', 6)
        );

    $kod = File::get(resource_path('js/pages/Pricing.vue'));

    expect($kod)->toContain("row === 'family_members'")
        ->and($kod)->toContain("t('pricing.family_people', { count: value + 1 })")
        ->and($kod)->not->toContain('Up to 5 people')
        ->and(trans('ui.pricing.rows.family_members', [], 'en'))->toBe('Family sharing')
        ->and(trans('ui.pricing.family_people', [], 'en'))->toBe('Up to :count people, sharing the storage')
        ->and(trans('ui.pricing.family_people', ['count' => 5], 'en'))->toBe('Up to 5 people, sharing the storage');
});

it('skriver inga gränser i Pricing.vue', function () {
    $kod = File::get(resource_path('js/pages/Pricing.vue'));

    expect($kod)->not->toContain('500 MB')
        ->and($kod)->not->toContain('1024 * 1024');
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

it('ritar prissidan och kontaktsidan med startsidans uttryck', function () {
    $pris = File::get(resource_path('js/pages/Pricing.vue'));
    $kontakt = File::get(resource_path('js/pages/Contact.vue'));

    expect($pris)->toContain('<PublicPage')
        ->and($pris)->toContain('landing-dark bg-landing-pine')
        ->and($pris)->toContain('bg-cta text-ink-on-cta')
        ->and($pris)->toContain('bg-accent-soft')
        ->and($pris)->toContain('max-w-[68ch]')
        ->and($pris)->not->toContain('text-slate-600');

    expect($kontakt)->toContain('<PublicPage')
        ->and($kontakt)->toContain('max-w-2xl')
        ->and($kontakt)->toContain('rounded-card border border-border bg-surface')
        ->and($kontakt)->toContain('bg-cta')
        ->and($kontakt)->not->toContain('text-slate-600');
});

it('låter bara Pro-planen få bg-cta på prissidan', function () {
    $pris = File::get(resource_path('js/pages/Pricing.vue'));

    expect(substr_count($pris, 'bg-cta'))->toBe(1);
    expect($pris)->toContain("plan.code === 'pro' ? 'bg-cta text-ink-on-cta' : 'border border-border text-ink'");
});

it('ritar uppgraderingsraden ovanför knappen, bara för en gäst och bara på Pro och Pro+', function () {
    $kod = File::get(resource_path('js/pages/Pricing.vue'));

    expect($kod)->toContain("return isGuest.value && plan.code !== 'free';")
        ->and($kod)->toContain('v-if="showUpgradeNote(plan)"')
        ->and($kod)->toContain("t('pricing.upgrade_note', { plan: plan.name })")
        ->and($kod)->toContain('class="mb-3 text-meta text-ink-muted"');

    $rad = strpos($kod, "t('pricing.upgrade_note'");
    $knapp = strpos($kod, ':href="plan.register_url"');

    expect($rad)->not->toBeFalse()
        ->and((int) $knapp)->toBeGreaterThan((int) $rad);
});

it('pekar knappen på raden med aria-describedby och utelämnar attributet annars', function () {
    $kod = File::get(resource_path('js/pages/Pricing.vue'));

    expect($kod)->toContain(':id="`upgrade-note-${plan.code}`"')
        ->and($kod)->toContain(':aria-describedby="showUpgradeNote(plan) ? `upgrade-note-${plan.code}` : undefined"');
});

it('ställer uppgraderingsfrågan först i FAQ:n med texterna ur ärendet', function () {
    $kod = File::get(resource_path('js/pages/Pricing.vue'));

    expect($kod)->toContain("const faqKeys = ['upgrade', ...FAQ_KEYS];")
        ->and($kod)->toContain('v-for="key in faqKeys"')
        ->and(trans('ui.pricing.upgrade_note', [], 'en'))
        ->toBe('Start with a free account, then upgrade to :plan inside Mimers.')
        ->and(trans('ui.pricing.faq.upgrade.question', [], 'en'))
        ->toBe('How do I get Pro or Pro+?')
        ->and(trans('ui.pricing.faq.upgrade.answer', [], 'en'))
        ->toBe('Create a free account first. You can upgrade from inside Mimers whenever you are ready.');
});
