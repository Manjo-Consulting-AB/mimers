<?php

use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;

/*
 * M131 · issue #2135: startsidan, `/` — [[ADR-0119 Startsidan och prissidan]]
 * § 2–9 och docs/Design/Landningssida.md.
 *
 * **Sidan ritas i klienten, så det mesta prövas i källkoden.** Det som går att
 * avgöra på serversidan är rutten, komponenten, planpropparna och texterna i
 * `lang/en/ui.php`; ordningen mellan sektionerna, meny- och sidfotslänkarna
 * och knapparnas semantik läses ur källkoden, som GenomgangTest och
 * DesignsystemTest läser sina regler. Markören `data-section` i Welcome.vue
 * finns just för ordningsprovet här.
 *
 * Kommentarer rensas bort före varje källkodsprov: filerna är fulla av svensk
 * prosa, och en regel som letar efter `href="/security"` ska inte kunna nöjas
 * av en mening i ett docblock.
 *
 * Hjälparna har prefixet `landnings` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 *
 * Sedan M132 · issue #2179 ligger sidan bakom `pricing.landing_enabled`
 * ([[ADR-0119 Startsidan och prissidan]] § 11). Proven som ritar sidan slår på
 * flaggan; det sista prövar läget utan den.
 */

beforeEach(function () {
    config(['pricing.landing_enabled' => true]);
});

/**
 * Källkoden med kommentarer borta: block-, HTML- och radkommentarer.
 */
function landningsKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));

    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/**
 * Sektionerna i briefens ordning (§ 2). `data-section` i Welcome.vue är
 * kontraktet provet läser.
 *
 * @return list<string>
 */
function landningsSektioner(): array
{
    return [
        'hero',
        'use-cases',
        'reminders',
        'product',
        'sharing',
        'ownership',
        'ai',
        'trust',
        'pricing',
        'final-cta',
    ];
}

/*
 * Klart när: `En gäst på / får startsidan med 200, och en inloggad skickas
 * till dashboarden` (§ 9). Startsidan ritas av Welcome.vue och får planerna
 * ur PlanSummary; en inloggad går aldrig via /login.
 */
it('renderar startsidan för en gäst och skickar en inloggad till dashboarden', function () {
    withoutVite();

    get('/')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Welcome')
            ->has('plans', 3)
            ->where('plans.0.code', 'free')
            ->where('plans.1.code', 'pro')
            ->where('plans.2.code', 'pro_plus')
        );

    actingAs(User::factory()->create());

    get('/')
        ->assertStatus(302)
        ->assertRedirect(route('dashboard'));

    expect(route('welcome', absolute: false))->toBe('/');
});

/*
 * Klart när: `Utan nyckeln: en gäst på / skickas med 302 till /login`.
 * Ruttnamnet `welcome` står kvar, men sidan ritas inte.
 */
it('skickar en gäst till login när flaggan är av', function () {
    config(['pricing.landing_enabled' => false]);

    get('/')
        ->assertStatus(302)
        ->assertRedirect(route('login'));
});

/*
 * Klart när: `Planöversikten läser ur PlanSummary` (§ 7). Provet ändrar en rad
 * i tabellen `plan` och ser den i proppen — hade vyn burit en egen lista hade
 * den inte rört sig.
 */
it('hämtar pris och utrymme ur tabellen plan', function () {
    withoutVite();

    $free = Plan::query()->where('code', 'free')->firstOrFail();
    $free->update(['price_amount' => 1234]);

    $pro = Plan::query()->where('code', 'pro')->firstOrFail();
    $pro->update(['limits' => [...$pro->limits, 'storage_bytes' => 7 * 1024 ** 3]]);

    get('/')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plans.0.code', 'free')
            ->where('plans.0.price.amount', 1234)
            ->where('plans.1.code', 'pro')
            ->where('plans.1.limits.storage_bytes', 7 * 1024 ** 3)
        );
});

/*
 * Klart när: `Grundarpriset följer config('pricing.show_founder_price')`
 * (§ 8). Förvalet visar det bredvid listpriset; `false` tar bort det helt.
 */
it('visar grundarpriset bredvid listpriset och stänger av det med config', function () {
    withoutVite();

    get('/')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plans.1.price.amount', 3900)
            ->where('plans.1.founder_price.amount', 1900)
            ->where('plans.2.founder_price.amount', 3900)
        );

    config(['pricing.show_founder_price' => false]);

    get('/')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plans.1.founder_price', null)
            ->where('plans.2.founder_price', null)
        );
});

/*
 * Klart när: `Sidan har briefens tio sektioner i ordning` (§ 2).
 */
it('har briefens tio sektioner i ordning', function () {
    $kod = landningsKod('pages/Welcome.vue');
    $sektioner = landningsSektioner();

    expect(preg_match_all('/data-section="/', $kod))->toBe(count($sektioner));

    $tidigare = 0;

    foreach ($sektioner as $sektion) {
        $position = strpos($kod, 'data-section="'.$sektion.'"');

        expect($position)->not->toBeFalse("data-section=\"{$sektion}\" saknas i Welcome.vue");

        if ($position === false) {
            continue;
        }

        expect($position)->toBeGreaterThan($tidigare, "{$sektion} står före föregående sektion");

        $tidigare = $position;
    }
});

/*
 * Klart när: `med kroken och fotnoten om ägarbytet och *Included in Pro and
 * Pro+.* i AI-sektionen`. Copyn prövas ordagrant; den får inte kortas bort.
 */
it('bär ägarbytets krok och fotnot och AI-sektionens mikrotext ordagrant', function () {
    expect(trans('ui.landing.ownership.hook', [], 'en'))
        ->toBe('Selling? The buyer gets a year of Pro, on us.')
        ->and(trans('ui.landing.ownership.footnote', [], 'en'))
        ->toBe('For buyers new to Mimers, from a paid Pro account. Up to two per year. Ownership transfer is included in Pro.')
        ->and(trans('ui.landing.ai.included', [], 'en'))
        ->toBe('Included in Pro and Pro+.');

    $kod = landningsKod('pages/Welcome.vue');

    expect($kod)->toContain("t('landing.ownership.hook')")
        ->toContain("t('landing.ownership.footnote')")
        ->toContain("t('landing.ai.included')");
});

/*
 * Klart när: `Menyn och sidfoten har länkarna ovan` (§ 3 och § 4).
 */
it('har menyns och sidfotens länkar', function () {
    $kod = landningsKod('pages/Welcome.vue');

    $meny = (string) strstr($kod, '<header');
    $meny = $meny === '' ? '' : (string) strstr($meny, '</header>', true);

    expect($meny)->not->toBe('');

    foreach (['#use-cases', '#product', '/security', '/pricing', '/login', '/register'] as $mål) {
        expect(str_contains($meny, 'href="'.$mål.'"'))->toBeTrue("menyn saknar {$mål}");
    }

    $sidfot = (string) strstr($kod, '<footer');

    expect($sidfot)->not->toBe('');

    foreach (['/about', '/security', '/privacy', '/terms', '/refund-policy', '/subprocessors', '/contact', '/pricing'] as $mål) {
        expect(str_contains($sidfot, 'href="'.$mål.'"'))->toBeTrue("sidfoten saknar {$mål}");
    }
});

/*
 * Klart när: `Användningsområdena fungerar med tangentbord och har
 * aria-expanded` (§ 8). Knapparna är riktiga `<button type="button">` med
 * `aria-controls` mot panelen, och alla sex områdena har sin text.
 */
it('gör användningsområdena till knappar med aria-expanded', function () {
    $kod = landningsKod('components/landing/UseCases.vue');

    expect($kod)->toContain('<button')
        ->toContain('type="button"')
        ->toContain(':aria-expanded=')
        ->toContain(':aria-controls=')
        ->toContain('@click=');

    foreach (['home', 'vehicles', 'boat', 'summer_house', 'projects', 'something_else'] as $område) {
        $etikett = trans("ui.landing.use_cases.items.{$område}.label", [], 'en');
        $rubrik = trans("ui.landing.use_cases.items.{$område}.heading", [], 'en');

        expect($etikett)->not->toBe("ui.landing.use_cases.items.{$område}.label");
        expect($etikett)->not->toBe('');

        expect($rubrik)->not->toBe("ui.landing.use_cases.items.{$område}.heading");
        expect($rubrik)->not->toBe('');
    }
});

/*
 * Klart när: `Planöversikten … har inga köpknappar; *See plans and pricing*
 * leder till /pricing` (§ 2). Startsidan informerar, `/pricing` säljer.
 */
it('sammanfattar planerna utan köpknappar och länkar till prissidan', function () {
    $welcome = landningsKod('pages/Welcome.vue');
    $summering = landningsKod('components/landing/PricingSummary.vue');

    expect($welcome)->toContain('<PricingSummary :plans="props.plans" />');

    expect($summering)->toContain('href="/pricing"');
    expect($summering)->toContain("t('landing.pricing.see_plans')");
    expect($summering)->not->toContain('/register');
    expect($summering)->not->toContain('pricing.cta');

    expect(trans('ui.landing.pricing.see_plans', [], 'en'))->toBe('See plans and pricing →');
});

/*
 * Klart när: `Bilderna läggs i public/images/landing/ med namnen i listan`
 * (§ 7). Filerna är neutrala platshållare i samma bildförhållande tills Tony
 * levererat de riktiga; varje `<img>` bär en alt-text ur `landing.images.*`.
 */
it('har en platshållare för varje bild i listan', function () {
    $bilder = [
        'hero',
        'use-home',
        'use-vehicles',
        'use-boat',
        'use-summer-house',
        'use-projects',
        'reminders',
        'product',
        'sharing',
        'ownership',
        'ai',
    ];

    foreach ($bilder as $bild) {
        $sokvag = public_path("images/landing/{$bild}.svg");

        expect(file_exists($sokvag))->toBeTrue("public/images/landing/{$bild}.svg saknas");

        expect(File::get($sokvag))->toContain('viewBox=');

        $alt = trans("ui.landing.images.{$bild}", [], 'en');

        expect($alt)->not->toBe("ui.landing.images.{$bild}");
        expect($alt)->not->toBe('');
    }

    $bildkomponent = landningsKod('components/landing/LandingImage.vue');

    expect($bildkomponent)->toContain(':alt=')
        ->toContain('/images/landing/');
});
