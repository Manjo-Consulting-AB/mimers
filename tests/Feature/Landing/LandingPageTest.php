<?php

use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Arr;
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
 * Sidans avsnitt i ordning ([[ADR-0132 Startsidans nya uttryck]] § 7). `data-section` i Welcome.vue är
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
        'ownership',
        'sharing',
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

    $pro = Plan::query()->where('code', 'pro')->firstOrFail();
    $pro->update(['price_amount' => 1234, 'limits' => [...$pro->limits, 'storage_bytes' => 7 * 1024 ** 3]]);

    get('/')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plans.1.code', 'pro')
            ->where('plans.1.price.amount', 1234)
            ->where('plans.1.limits.storage_bytes', 7 * 1024 ** 3)
        );
});

it('hämtar de tre nya gränserna ur tabellen plan', function () {
    withoutVite();

    get('/')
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
            ->where('plans.1.founder_price.amount', 2900)
            ->where('plans.2.founder_price.amount', 4900)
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
 * Klart när: `Sidan har de åtta avsnitten i ordning` (M183 · issue #2659,
 * [[ADR-0132 Startsidans nya uttryck]] § 7).
 */
it('har de åtta avsnitten i ordning', function () {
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
    // M189 · issue #2770: menyn och sidfoten bor i egna komponenter.
    expect(landningsKod('pages/Welcome.vue'))
        ->toContain('<PublicHeader overlay />')
        ->toContain('<PublicFooter />')
        ->not->toContain('<header')
        ->not->toContain('<footer');

    $kod = landningsKod('components/landing/PublicHeader.vue');

    $meny = (string) strstr($kod, '<header');
    $meny = $meny === '' ? '' : (string) strstr($meny, '</header>', true);

    expect($meny)->not->toBe('');

    foreach (['#use-cases', '#product', '/security', '/login', '/register'] as $mål) {
        expect(str_contains($meny, 'href="'.$mål.'"'))->toBeTrue("menyn saknar {$mål}");
    }

    // M193 · issue #2869: start- och prissidans adresser följer språket.
    foreach (['`${home}#use-cases`', '`${home}#product`', 'pricing'] as $mål) {
        expect(str_contains($meny, ':href="'.$mål.'"'))->toBeTrue("menyn saknar {$mål}");
    }

    $sidfot = (string) strstr(landningsKod('components/landing/PublicFooter.vue'), '<footer');

    expect($sidfot)->not->toBe('');

    expect($sidfot)->toContain('justify-center');

    foreach (['/about', '/security', '/privacy', '/terms', '/refund-policy', '/subprocessors', '/contact', '/help', '/changelog'] as $mål) {
        expect(str_contains($sidfot, 'href="'.$mål.'"'))->toBeTrue("sidfoten saknar {$mål}");
    }

    expect($sidfot)->toContain(':href="pricing"');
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

    foreach (['home', 'vehicles', 'boat', 'business', 'projects', 'something_else'] as $område) {
        $etikett = trans("ui.landing.use_cases.items.{$område}.label", [], 'en');
        $rubrik = trans("ui.landing.use_cases.items.{$område}.heading", [], 'en');

        expect($etikett)->not->toBe("ui.landing.use_cases.items.{$område}.label");
        expect($etikett)->not->toBe('');

        expect($rubrik)->not->toBe("ui.landing.use_cases.items.{$område}.heading");
        expect($rubrik)->not->toBe('');
    }
});

/*
 * Klart när: fotobandet har sex höga foton där det valda breder ut sig, sveps
 * under `md:` och städar efter sig (M183 · issue #2655 ·
 * [[ADR-0132 Startsidans nya uttryck]] § 3). Centreringen skrollar bara bandet,
 * aldrig sidan.
 */
it('ritar användningsområdena som ett fotoband där det valda breder ut sig', function () {
    $kod = landningsKod('components/landing/UseCases.vue');

    expect($kod)->toContain('md:h-[560px]')
        ->toContain("'md:grow-[5.2]' : 'md:grow'")
        ->toContain('basis-4/5')
        ->toContain('snap-mandatory')
        ->toContain('snap-center')
        ->toContain('.scrollTo(')
        ->toContain('motion-reduce:transition-none')
        ->toContain('md:invisible md:opacity-0')
        ->toContain('clearTimeout(settle)')
        ->toContain('size?.disconnect()');

    expect($kod)->not->toContain('scrollIntoView')
        ->not->toContain('uppercase');

    expect(trans()->has('ui.landing.use_cases.intro', 'en', false))->toBeFalse();
});

/*
 * Klart när: `Planöversikten … har inga köpknappar; *See plans and pricing*
 * leder till /pricing` (§ 2). Startsidan informerar, `/pricing` säljer.
 */
it('sammanfattar planerna utan köpknappar och länkar till prissidan', function () {
    $welcome = landningsKod('pages/Welcome.vue');
    $summering = landningsKod('components/landing/PricingSummary.vue');

    expect($welcome)->toContain('<PricingSummary :plans="props.plans" :founder-until="props.founder_until" :currency-zones="props.currency_zones" :offer-for="offerFor" :price-hidden="priceHidden" />');

    expect($summering)->toContain(':href="pricing"')
        ->toContain("page.props.publicPaths?.pricing ?? '/pricing'");
    expect($summering)->toContain("t('landing.pricing.see_plans')");
    expect($summering)->not->toContain('/register');
    expect($summering)->not->toContain('pricing.cta');

    expect(trans('ui.landing.pricing.see_plans', [], 'en'))->toBe('See plans and pricing →');
});

/*
 * Klart när: prissammanfattningen har raden Version history mellan Containers
 * och AI assistants, med samma cell som `/pricing` — läst ur plan.limits
 * (M171 · issue #2520, [[ADR-0119 Startsidan och prissidan]] § Tillägg
 * 2026-12-17 (3)).
 */
it('visar Version history mellan Containers och AI assistants', function () {
    $summering = landningsKod('components/landing/PricingSummary.vue');

    $containers = strpos($summering, "t('pricing.rows.containers')");
    $versioning = strpos($summering, "t('pricing.rows.versioning_max_versions')");
    $ai = strpos($summering, "t('pricing.rows.ai_assistants')");

    expect($containers)->not->toBeFalse()
        ->and($versioning)->not->toBeFalse()
        ->and($ai)->not->toBeFalse()
        ->and((int) $versioning)->toBeGreaterThan((int) $containers)
        ->and((int) $ai)->toBeGreaterThan((int) $versioning);

    expect($summering)->toContain("t('pricing.per_item', { count: plan.limits.versioning_max_versions })")
        ->and($summering)->not->toContain('500 MB')
        ->and($summering)->not->toContain('1024 * 1024');

    expect(trans('ui.pricing.rows.versioning_max_versions', [], 'en'))->toBe('Version history')
        ->and(trans('ui.pricing.per_item', [], 'en'))->toBe(':count per item');
});

/*
 * Klart när (M177 · issue 2562, [[ADR-0128 Pro+ Familj]] § Beslut 1):
 * prissammanfattningen har samma rad som `/pricing`, läst ur
 * `limits.family_members` — 0 är Not included, annars talet plus ett — och
 * inget hårdkodat tal.
 */
it('visar Family sharing i prissammanfattningen ur plan.limits.family_members', function () {
    withoutVite();

    get('/')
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

    get('/')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plans.2.limits.family_members', 6)
        );

    $summering = landningsKod('components/landing/PricingSummary.vue');

    expect($summering)->toContain("t('pricing.rows.family_members')")
        ->and($summering)->toContain('plan.limits.family_members')
        ->and($summering)->toContain("t('pricing.family_people', { count: members + 1 })")
        ->and($summering)->not->toContain('Up to 5 people')
        ->and(trans('ui.pricing.rows.family_members', [], 'en'))->toBe('Family sharing')
        ->and(trans('ui.pricing.family_people', [], 'en'))->toBe('Up to :count people, sharing the storage')
        ->and(trans('ui.pricing.family_people', ['count' => 5], 'en'))->toBe('Up to 5 people, sharing the storage');
});

it('ser en ändrad versionstak, agentgräns och support i planraden utan ny kod', function () {
    withoutVite();

    $free = Plan::query()->where('code', 'free')->firstOrFail();
    $free->update([
        'limits' => [
            ...$free->limits,
            'versioning_max_versions' => 4,
            'mcp_rate_factor' => 3,
            'priority_support' => true,
        ],
    ]);

    get('/')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plans.0.code', 'free')
            ->where('plans.0.limits.versioning_max_versions', 4)
            ->where('plans.0.limits.mcp_rate_factor', 3)
            ->where('plans.0.limits.priority_support', true)
        );
});

/**
 * Noderna i hjältens karta, lästa ur `const NODES` i HeroMap.vue.
 *
 * @return array<string, array{image: ?string, grannar: list<string>}>
 */
function landningsNoder(): array
{
    preg_match('#const NODES = \{(.*?)\n\};#s', landningsKod('components/landing/HeroMap.vue'), $lista);
    preg_match_all('#^ {4}(\w+): \{(.*)\},$#m', $lista[1] ?? '', $rader, PREG_SET_ORDER);

    $noder = [];

    foreach ($rader as [, $nyckel, $innehall]) {
        preg_match("#image: '([^']+)'#", $innehall, $bild);
        preg_match('#neighbours: \[([^\]]*)\]#', $innehall, $grannar);
        preg_match_all("#'(\w+)'#", $grannar[1] ?? '', $namn);

        $noder[$nyckel] = ['image' => $bild[1] ?? null, 'grannar' => $namn[1]];
    }

    return $noder;
}

/*
 * Klart när: `Hjälten ritar HeroMap, och hero.svg, landing.images.hero och
 * landing.hero.body är borta` (M183 · issue #2654 ·
 * [[ADR-0132 Startsidans nya uttryck]] § 2).
 */
it('ritar kartan i hjälten i stället för platshållaren och brödtexten', function () {
    expect(file_exists(public_path('images/landing/hero.svg')))->toBeFalse()
        ->and(trans()->has('ui.landing.images.hero', 'en', false))->toBeFalse()
        ->and(trans()->has('ui.landing.hero.body', 'en', false))->toBeFalse();

    preg_match('#<section\b[^>]*data-section="hero".*?</section>#s', landningsKod('pages/Welcome.vue'), $avsnitt);

    expect($avsnitt[0] ?? '')->toContain('<HeroMap')
        ->toContain('landing-dark')
        ->not->toContain('<LandingImage')
        ->not->toContain('landing.hero.body');
});

/*
 * Klart när: `Noder med grannar är knappar och löv är span. Varje etikett
 * kommer ur landing.hero.map.*, och varje granne som nämns finns som nod`.
 */
it('gör saker till knappar och löv till span, med etiketter ur språkfilen', function () {
    $kod = landningsKod('components/landing/HeroMap.vue');
    $noder = landningsNoder();

    expect($noder)->toHaveCount(42)
        ->and($noder['me']['grannar'])->toBe(['home', 'volvo', 'freya', 'bathroom', 'pumps', 'recipes', 'moon'])
        ->and(array_keys(trans('ui.landing.hero.map.nodes', [], 'en')))->toEqualCanonicalizing(array_keys($noder));

    foreach ($noder as $nod) {
        foreach ($nod['grannar'] as $granne) {
            expect($noder)->toHaveKey($granne);
        }
    }

    preg_match('#const TOUR = \[(.*?)\];#', $kod, $tur);
    preg_match_all("#'(\w+)'#", $tur[1] ?? '', $steg);

    expect($steg[1])->not->toBeEmpty();

    foreach ($steg[1] as $nyckel) {
        expect($noder[$nyckel]['grannar'] ?? [])->not->toBeEmpty();
    }

    expect($kod)->toMatch('#<button\s+v-if="node\.neighbours"[^@]*type="button"#s')
        ->toMatch('#<span\s+v-else\s+:ref#s')
        ->toContain('landing.hero.map.nodes.${key}')
        ->toContain("'invisible opacity-0'");
});

/*
 * Klart när: `Kartan har en knapp för paus, läser prefers-reduced-motion,
 * använder IntersectionObserver och städar efter sig i onBeforeUnmount`.
 */
it('går att pausa, står still utom synhåll och städar efter sig', function () {
    $kod = landningsKod('components/landing/HeroMap.vue');

    expect($kod)->toContain("t('landing.hero.map.pause')")
        ->toContain("t('landing.hero.map.play')")
        ->toContain('v-if="!still"')
        ->toContain('prefers-reduced-motion')
        ->toContain('IntersectionObserver')
        ->toContain('visibilitychange')
        ->toContain('document.hidden')
        ->toContain('const TOUR_STEP_MS = 4000;');

    $städning = (string) strstr($kod, 'onBeforeUnmount(() => {');

    foreach (['halt()', 'clearInterval', 'visibility?.disconnect()', 'size?.disconnect()', "removeEventListener('visibilitychange'"] as $anrop) {
        expect($städning)->toContain($anrop);
    }
});

/*
 * Klart när: `Varje bild kartan nämner finns i public/images/landing/`.
 */
it('har varje bild kartan nämner', function () {
    $bilder = array_values(array_filter(array_column(landningsNoder(), 'image')));

    expect($bilder)->toHaveCount(7);

    foreach ($bilder as $bild) {
        expect(file_exists(public_path("images/landing/{$bild}.webp")))->toBeTrue("{$bild}.webp saknas");
    }
});

/*
 * Klart när: `Avsnittet ritar `YearLine` med de nio uppgifterna ur tabellen,
 * var och en med sin sak och sin bild` (M183 · issue #2656 ·
 * [[ADR-0132 Startsidans nya uttryck]] § 4).
 */
it('ritar påminnelserna som ett år med nio uppgifter, var och en med sin sak och bild', function () {
    preg_match('#data-section="reminders".*?</section>#s', landningsKod('pages/Welcome.vue'), $avsnitt);

    expect($avsnitt[0] ?? '')->toContain('<YearLine')
        ->toContain("t('landing.reminders.heading')")
        ->toContain("t('landing.reminders.body')")
        ->toContain('max-w-7xl');

    $kod = landningsKod('components/landing/YearLine.vue');

    preg_match_all("#\{ key: '(\w+)', month: (\d+), level: (\d), image: '([\w-]+)' \}#", $kod, $rader, PREG_SET_ORDER);

    $tabell = array_map(function (array $rad) {
        $text = trans('ui.landing.reminders.year.tasks.'.$rad[1], [], 'en');
        $månad = trans('ui.landing.reminders.year.months', [], 'en');

        return [array_values($månad)[$rad[2] - 1], (int) $rad[3], $text['title'], $text['detail'], $rad[4]];
    }, $rader);

    expect($tabell)->toBe([
        ['Jan', 3, 'Replace smoke alarm batteries', '5 Jan, Home', 'use-home-thumb'],
        ['Feb', 2, 'Renew the car insurance', '1 Feb, Volvo V60', 'use-vehicles-thumb'],
        ['Mar', 1, 'Vaccination', '14 Mar, Moon', 'moon-thumb'],
        ['May', 3, 'Launch', '12 May, Freya', 'use-boat-thumb'],
        ['Jun', 2, 'Count the spare pumps', '14 Jun, Rack B3', 'use-business-thumb'],
        ['Jul', 1, 'Annual inspection', '20 Jul, Volvo V60', 'use-vehicles-thumb'],
        ['Sep', 3, 'Chimney sweep', '8 Sep, Home', 'use-home-thumb'],
        ['Oct', 2, 'Haul out', '3 Oct, Freya', 'use-boat-thumb'],
        ['Nov', 1, 'Service the heat pump', '27 Nov, Home', 'use-home-thumb'],
    ]);

    foreach ($rader as $rad) {
        expect(file_exists(public_path("images/landing/{$rad[4]}.webp")))->toBeTrue("{$rad[4]}.webp saknas");
    }

    expect($kod)->toContain('landing.reminders.year.tasks.${task.key}.title')
        ->toContain('landing.reminders.year.tasks.${task.key}.detail')
        ->toContain('/images/landing/${task.image}.webp');

    expect(trans('ui.landing.reminders.body', [], 'en'))
        ->toBe('Every task belongs to a thing. Mimers reminds you before maintenance, renewals and other important dates are due.');
});

/*
 * Issue #2656 punkt 2 och 3: tolv kolumner över `lg:`, en vanlig lista under.
 * Månadsraden är dold för skärmläsaren, eftersom varje rad bär sitt datum.
 */
it('har månadsraden bara över lg och dold för skärmläsaren', function () {
    $kod = landningsKod('components/landing/YearLine.vue');

    expect($kod)->toContain('<div aria-hidden="true" class="hidden grid-cols-12 lg:grid">')
        ->toContain('<ol class="lg:grid lg:grid-cols-12 lg:items-start">')
        ->toContain('landing.reminders.year.months.${month}');

    expect(array_values(trans('ui.landing.reminders.year.months', [], 'en')))
        ->toBe(['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']);
});

/*
 * Klart när: `Inget årtal står i `landing.reminders``.
 */
it('skriver inget årtal i påminnelserna', function () {
    $texter = Arr::dot(trans('ui.landing.reminders', [], 'en'));

    expect($texter)->toHaveKey('year.tasks.heat_pump.detail');

    foreach ($texter as $nyckel => $text) {
        expect(preg_match('#\b(19|20)\d{2}\b#', $text))->toBe(0, "{$nyckel} bär ett årtal");
    }
});

/*
 * Klart när: ``PanningImage`, `TaskCards`, `reminders.webp` och deras texter är
 * borta`.
 */
it('har tagit bort den panorerande skärmbilden och uppgiftskorten', function () {
    expect(file_exists(resource_path('js/components/landing/PanningImage.vue')))->toBeFalse()
        ->and(file_exists(resource_path('js/components/landing/TaskCards.vue')))->toBeFalse()
        ->and(file_exists(public_path('images/landing/reminders.webp')))->toBeFalse()
        ->and(trans()->has('ui.landing.reminders.tasks', 'en', false))->toBeFalse()
        ->and(trans()->has('ui.landing.images.reminders', 'en', false))->toBeFalse();
});

/*
 * Klart när: `Avsnittet ritar `OwnershipLog` med de fem raderna i ordning, och
 * `OwnershipCard.vue` finns inte` (M183 · issue #2658 ·
 * [[ADR-0132 Startsidans nya uttryck]] § 6).
 */
it('ritar ägarbytet som en linje med fem rader i ordning i stället för ett kort', function () {
    preg_match('#data-section="ownership".*?</section>#s', landningsKod('pages/Welcome.vue'), $avsnitt);

    expect($avsnitt[0] ?? '')->toContain('<OwnershipLog')
        ->toContain("t('landing.ownership.heading')")
        ->not->toContain('landing.ownership.body');

    expect(file_exists(resource_path('js/components/landing/OwnershipCard.vue')))->toBeFalse()
        ->and(file_exists(public_path('images/landing/ownership.webp')))->toBeFalse()
        ->and(trans()->has('ui.landing.images.ownership', 'en', false))->toBeFalse()
        ->and(trans()->has('ui.landing.ownership.card', 'en', false))->toBeFalse()
        ->and(trans()->has('ui.landing.ownership.body', 'en', false))->toBeFalse();

    $kod = landningsKod('components/landing/OwnershipLog.vue');

    preg_match_all("#\{ key: '(\w+)', kind: '(\w+)' \}#", $kod, $rader, PREG_SET_ORDER);

    $tabell = array_map(function (array $rad) {
        $text = trans('ui.landing.ownership.log.'.$rad[1], [], 'en');

        return [$rad[2], $text['when'], $text['title'], $text['detail']];
    }, $rader);

    expect($tabell)->toBe([
        ['past', '2022', 'Engine service', 'Receipt and service record'],
        ['past', '2024', 'New mainsail', '€6,900, with the invoice'],
        ['transfer', 'March', 'Freya gets a new owner', 'You choose what to keep, such as your private logbook.'],
        ['next', '18 April', 'Antifouling', 'Already on the new owner’s schedule'],
        ['next', '12 May', 'Launch', 'Comes back every spring'],
    ]);

    expect($kod)->toContain('<ol>')
        ->toContain('landing.ownership.log.${entry.key}.when')
        ->toContain('landing.ownership.log.${entry.key}.title')
        ->toContain('landing.ownership.log.${entry.key}.detail')
        ->toContain('v-if="index < ENTRIES.length - 1"');

    // Linjen och prickarna är dolda för skärmläsaren.
    expect(substr_count($kod, '<span'))->toBe(2)
        ->and(substr_count($kod, 'aria-hidden="true"'))->toBe(2);
});

/*
 * Issue #2658 punkt 2 och 3: fotot till vänster över `lg:` och överst under,
 * 6:7 respektive 1:1, med läget som visar hela skrovet. Avsnittet är vitt.
 */
it('ställer båtens foto före texten på vit yta med hela skrovet kvar', function () {
    preg_match('#data-section="ownership".*?</section>#s', landningsKod('pages/Welcome.vue'), $avsnitt);

    expect($avsnitt[0] ?? '')->toContain('data-section="ownership" class="bg-surface"')
        ->toContain('src="/images/landing/use-boat.webp"')
        ->toContain('aspect-square')
        ->toContain('lg:aspect-[6/7]')
        ->toContain('object-cover object-[82%_50%]')
        ->toContain('max-w-7xl');

    expect(strpos($avsnitt[0], '<img'))->toBeLessThan(strpos($avsnitt[0], '<h2'));
});

/*
 * Klart när: `Texterna i `landing.ownership` nämner varken *version* eller
 * *agent rules*`.
 */
it('nämner varken version eller agentregler i ägarbytets texter', function () {
    $texter = Arr::dot(trans('ui.landing.ownership', [], 'en'));

    expect($texter)->toHaveKey('log.antifouling.detail');

    foreach ($texter as $nyckel => $text) {
        expect(preg_match('#version|agent rules?#i', $text))->toBe(0, "{$nyckel} nämner det som inte följer med");
    }
});

/**
 * Delningsavsnittet i Welcome.vue, utan kommentarer.
 */
function landningsDelning(): string
{
    preg_match('#data-section="sharing".*?</section>#s', landningsKod('pages/Welcome.vue'), $avsnitt);

    return $avsnitt[0] ?? '';
}

/*
 * Klart när: listan har de fyra raderna, och roller och nivåer kommer ur appens
 * egna nycklar (M183 · issue #2659, [[ADR-0132 Startsidans nya uttryck]] § 7).
 */
it('ritar åtkomsten som en lista med fyra rader och appens roller och nivåer', function () {
    expect(file_exists(resource_path('js/components/landing/SharingCard.vue')))->toBeFalse()
        ->and(landningsDelning())->toContain('<AccessList');

    $kod = landningsKod('components/landing/AccessList.vue');

    expect($kod)
        ->toContain('<ul role="list"')
        ->toContain('<li')
        ->toContain('t(`sharing.role.${row.role}`)')
        ->toContain('t(`sharing.level.${row.level}.label`)')
        ->toContain('t(`agents.level.${row.level}`)')
        ->toContain('bg-landing-sun/20')
        ->not->toContain('aria-hidden');

    // Hela listan jämförs, så att ordning, antal, roll, nivå och extra rad är låsta.
    preg_match('#const ROWS = \[(.*?)\];#s', $kod, $lista);
    preg_match_all("#\{ key: '(\w+)', role: (?:'(\w+)'|null), level: '(\w+)', note: (?:'(\w+)'|null) \}#", $lista[1] ?? '', $rader, PREG_SET_ORDER);

    expect(array_map(fn (array $rad) => [$rad[1], $rad[2] ?: null, $rad[3], ($rad[4] ?? '') ?: null], $rader))->toBe([
        ['partner', 'member', 'write', null],
        ['service_yard', 'managed', 'create', null],
        ['insurer', 'guest', 'read', 'until'],
        ['claude', null, 'read', 'assistant'],
    ]);

    expect(trans('ui.landing.sharing', [], 'en'))->toBe([
        'heading' => 'Share without losing control.',
        'body' => 'You decide what each person can see and do. An AI assistant is just one more name on the list.',
        'people' => [
            'partner' => 'Partner',
            'service_yard' => 'Service yard',
            'insurer' => 'Insurer',
            'claude' => 'Claude',
        ],
        'assistant' => 'Your AI assistant',
        'until' => 'Until 31 Mar 2027',
    ]);
});

/*
 * Klart när: *Included in Pro and Pro+.* står ordagrant, och texten säger att
 * åtkomsten är avstängd från början och gäller per container (M183 ·
 * issue #2659).
 */
it('säger att assistentens åtkomst är avstängd från början och gäller per container', function () {
    expect(trans('ui.landing.ai.body', [], 'en'))
        ->toBe('Assistant access is off by default and enabled per container. An assistant can never see or do more than you can.')
        ->and(trans('ui.landing.ai.body', [], 'sv'))
        ->toBe('Assistentens åtkomst är avstängd från början och slås på för en container i taget. En assistent kan aldrig se eller göra mer än du själv.')
        ->and(trans('ui.landing.ai.included', [], 'en'))->toBe('Included in Pro and Pro+.')
        ->and(trans()->has('ui.landing.ai.supporting', 'en', false))->toBeFalse()
        ->and(landningsDelning())
        ->toContain("t('landing.ai.heading')")
        ->toContain("{{ t('landing.ai.body') }} {{ t('landing.ai.included') }}");
});

/*
 * Klart när: filmen står i delningsavsnittet, i högst 300 px bredd med en mörk
 * ram (M183 · issue #2659), och har kvar pausknapp, dialog och
 * `prefers-reduced-motion`. Den är tystad, startar via en
 * `IntersectionObserver` och ett klick öppnar den större i en `<dialog>` (M169 ·
 * issue 772 · [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-17 (2)).
 */
it('visar filmen i delningsavsnittet med mörk ram och öppnar den större', function () {
    expect(file_exists(public_path('images/landing/ai.svg')))->toBeFalse()
        ->and(trans()->has('ui.landing.images.ai', 'en', false))->toBeFalse()
        ->and(file_exists(resource_path('js/components/landing/AgentCard.vue')))->toBeFalse()
        ->and(trans()->has('ui.landing.ai.card', 'en', false))->toBeFalse();

    expect(landningsDelning())
        ->toContain('<AgentVideo class="justify-self-center" />')
        ->not->toContain('<LandingImage');

    foreach (['agent-demo.webm', 'agent-demo.mp4', 'agent-demo-poster.webp'] as $fil) {
        expect(file_exists(public_path('images/landing/'.$fil)))->toBeTrue();
    }

    $film = landningsKod('components/landing/AgentVideo.vue');

    foreach ([
        'muted', 'loop', 'playsinline', 'preload="none"', 'agent-demo.webm', 'type="video/webm"',
        'agent-demo.mp4', 'type="video/mp4"', 'agent-demo-poster.webp', 'w-[300px]', 'border-ink', 'aspect-[540/1018]',
        'IntersectionObserver', 'disconnect()', 'prefers-reduced-motion', 'aria-haspopup="dialog"',
        '<dialog', 'closedby="any"', 'showModal()', '@close=', 'controls', 'currentTime', '?.focus()',
        '85dvh', 'media-play', 'media-pause',
    ] as $nal) {
        expect($film)->toContain($nal);
    }

    foreach (['autoplay', 'setTimeout', 'setInterval', "addEventListener('scroll'"] as $forbjuden) {
        expect(str_contains((string) $film, $forbjuden))->toBeFalse();
    }

    foreach (['description', 'enlarge', 'play', 'pause', 'close'] as $nyckel) {
        $text = trans('ui.landing.ai.video.'.$nyckel, [], 'en');

        expect($text === 'ui.landing.ai.video.'.$nyckel || $text === '')->toBeFalse();
    }
});

/*
 * Klart när: varje område har sin bild som WebP och en alt-text i
 * `landing.images.*` (M148 · issue #2301 · [[ADR-0119 Startsidan och
 * prissidan]] § Tillägg 2026-12-11). Sedan M183 · issue #2655 ligger bilden
 * dekorativt bakom texten i fotobandet.
 *
 * Filerna finns sedan #2302 och får inte skapas, skalas eller bytas av det här
 * provet; det prövar bara att de ligger där, att varje område har en alt-text
 * och att komponenterna väljer WebP och den dekorativa miniatyren.
 */
it('bär användningsområdenas riktiga bilder som WebP', function () {
    $bilder = ['use-home', 'use-vehicles', 'use-boat', 'use-business', 'use-projects', 'use-something-else'];

    foreach ($bilder as $bild) {
        foreach (['.webp', '-thumb.webp'] as $ändelse) {
            $sokvag = public_path("images/landing/{$bild}{$ändelse}");

            expect(file_exists($sokvag))->toBeTrue("public/images/landing/{$bild}{$ändelse} saknas");
        }
    }

    $alt = trans('ui.landing.images.use-vehicles', [], 'en');

    expect($alt)->not->toBe('ui.landing.images.use-vehicles')
        ->toBe('A yellow classic car on a cobbled street');

    $kort = File::get(resource_path('js/components/landing/UseCases.vue'));

    expect($kort)->toContain('alt=""')
        ->toContain('aria-hidden="true"')
        ->toContain('extension="webp"');

    expect(File::get(resource_path('js/components/landing/LandingImage.vue')))
        ->toContain('props.extension');

    expect($kort)->not->toContain('summer_house');
    expect($kort)->not->toContain('use-summer-house');

    // **Ingen flik lånar en annan fliks bild.** Varje post i USE_CASES bär sin
    // egen `image`; Something else pekar inte längre på Projects ritningar
    // ([[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11 (4) punkt 6).
    $antal = preg_match_all("/image:\\s*'([^']+)'/", landningsKod('components/landing/UseCases.vue'), $träffar);

    expect($antal)->toBe(6)
        ->and($träffar[1])->toBe(array_values(array_unique($träffar[1])));

    $lang = File::get(lang_path('en/ui.php'));

    expect($lang)->not->toContain('summer_house');
    expect($lang)->not->toContain('use-summer-house');
});

/*
 * Klart när: `Varje område ritar sitt bevis med samma texter som förut, och
 * paneler som inte är valda är `invisible`` (M183 · issue #2655).
 */
it('ritar varje områdes bevis i samma cell med de icke valda osynliga', function () {
    $kod = landningsKod('components/landing/UseCases.vue');

    foreach (['home', 'vehicles', 'boat', 'business', 'projects', 'something_else'] as $område) {
        foreach (['eyebrow', 'heading', 'hook'] as $del) {
            $text = trans("ui.landing.use_cases.items.{$område}.{$del}", [], 'en');

            expect($text)->not->toBe("ui.landing.use_cases.items.{$område}.{$del}")
                ->and($text)->not->toBe('');
        }
    }

    foreach (['HomeProof', 'VehiclesProof', 'BoatProof', 'BusinessProof', 'ProjectsProof', 'SomethingElseProof'] as $bevis) {
        expect($kod)->toContain(": {$bevis},");
    }

    expect($kod)->toContain('col-start-1 row-start-1')
        ->toContain("'invisible opacity-0'")
        ->toContain('<component :is="PROOFS[useCase.key]" />');

    foreach (['Home', 'Vehicles', 'Boat', 'Business', 'Projects', 'SomethingElse'] as $namn) {
        $bevis = landningsKod("components/landing/proofs/{$namn}Proof.vue");

        expect($bevis)->toContain('border-t-2')
            ->and($bevis)->not->toContain('bg-surface-sunken')
            ->and($bevis)->toContain('grid-cols-2');
    }
});

/*
 * Klart när: `Vehicles är vald utan parameter och med ett okänt värde, och
 * `?use=boat` väljer Boat` (M183 · issue #2655). Sidan skrollar inte dit och ett
 * klick på det valda fotot stänger inte panelen.
 */
it('väljer Vehicles om adressen inte väljer ett annat område', function () {
    $kod = landningsKod('components/landing/UseCases.vue');

    expect($kod)->toContain("new URLSearchParams(window.location.search).get('use')")
        ->toContain("useCase.key.replace('_', '-') === value")
        ->toContain("return match ? match.key : 'vehicles';")
        ->toContain("key: 'boat'")
        ->toContain('ref(initialUseCase())')
        ->toContain('@click="select(useCase.key)"');

    expect($kod)->not->toContain('const open = ref(null)')
        ->not->toContain('function toggle(');
});

/*
 * Klart när: `Vehicles panel ritar rutnätet 2 × 2 ur VehiclesProof.vue med de
 * fyra punkterna` (M151 · issue #2331). Beviset är vanlig text och läses av
 * skärmläsaren; de fyra punkterna hämtar sina ord ur språkfilen.
 */
it('ritar Vehicles bevis som ett rutnät med fyra punkter', function () {
    $sokvag = resource_path('js/components/landing/proofs/VehiclesProof.vue');

    expect(file_exists($sokvag))->toBeTrue('components/landing/proofs/VehiclesProof.vue saknas');

    $kod = landningsKod('components/landing/proofs/VehiclesProof.vue');

    expect($kod)->toContain('<ul')
        ->toContain('history')
        ->toContain('service')
        ->toContain('papers')
        ->toContain('costs');

    foreach (['history', 'service', 'papers', 'costs'] as $nyckel) {
        $titel = trans("ui.landing.use_cases.items.vehicles.proof.{$nyckel}.title", [], 'en');
        $innehall = trans("ui.landing.use_cases.items.vehicles.proof.{$nyckel}.body", [], 'en');

        expect($titel)->not->toBe("ui.landing.use_cases.items.vehicles.proof.{$nyckel}.title")
            ->and($titel)->not->toBe('')
            ->and($innehall)->not->toBe("ui.landing.use_cases.items.vehicles.proof.{$nyckel}.body")
            ->and($innehall)->not->toBe('');
    }
});

/*
 * Klart när: `Home-panelen visar *Coming up* med tre uppgifter, den sista gjord
 * och genomstruken, och *Dishwasher* med kvitto, garanti och manual`; `Roten
 * läses upp ([[ADR-0132 Startsidans nya uttryck]] § 3), och komponenten har ingen knapp, länk, <input> eller
 * <svg>`; `Ingen text står i komponenten; allt kommer ur lang/en/ui.php`
 * (M151 · issue #2332 · [[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-11 (3)). Beviset är dekorativt och ritas bara med
 * designsystemets klasser och UiIcon; texten hämtas ur språkfilen.
 */
it('ritar Home bevis som två kort med uppgifter och item', function () {
    $sokvag = resource_path('js/components/landing/proofs/HomeProof.vue');

    expect(file_exists($sokvag))->toBeTrue('components/landing/proofs/HomeProof.vue saknas');

    $kod = landningsKod('components/landing/proofs/HomeProof.vue');

    expect($kod)->not->toContain('aria-hidden="true"')
        ->toContain('line-through')
        ->toContain('rounded-full border-2');

    expect($kod)->not->toContain('<button');
    expect($kod)->not->toContain('<a ');
    expect($kod)->not->toContain('<input');
    expect($kod)->not->toContain('<svg');

    expect(landningsKod('components/landing/UseCases.vue'))->toContain('home: HomeProof');

    $nycklar = [
        'tasks.title',
        'tasks.items.filter.title',
        'tasks.items.filter.when',
        'tasks.items.gutters.title',
        'tasks.items.gutters.when',
        'tasks.items.heat_pump.title',
        'tasks.items.heat_pump.when',
        'item.title',
        'item.details.receipt',
        'item.details.warranty',
        'item.details.manual',
    ];

    foreach ($nycklar as $nyckel) {
        $text = trans("ui.landing.use_cases.items.home.proof.{$nyckel}", [], 'en');

        expect($text)->not->toBe("ui.landing.use_cases.items.home.proof.{$nyckel}")
            ->and($text)->not->toBe('');
    }
});

/*
 * Klart när: `Boat-panelen visar fyra säsonger, vårens tre uppgifter bockade,
 * och *You are here* på sommaren med en grön linje ovanför`; `Roten
 * läses upp (ADR-0132 § 3), och komponenten har ingen knapp, länk, <input> eller
 * <svg>`; `Ingen text står i komponenten; allt kommer ur lang/en/ui.php`
 * (M151 · issue #2333 · [[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-11 (3)). Beviset är dekorativt och ritas bara med
 * designsystemets klasser och UiIcon; texten hämtas ur språkfilen.
 */
it('ritar Boat bevis som fyra säsonger med uppgifter och You are here', function () {
    $sokvag = resource_path('js/components/landing/proofs/BoatProof.vue');

    expect(file_exists($sokvag))->toBeTrue('components/landing/proofs/BoatProof.vue saknas');

    $kod = landningsKod('components/landing/proofs/BoatProof.vue');

    expect($kod)->not->toContain('aria-hidden="true"')
        ->toContain('<ol')
        ->toContain('current: true')
        ->toContain('lg:grid-cols-4');

    expect($kod)->not->toContain('<button');
    expect($kod)->not->toContain('<a ');
    expect($kod)->not->toContain('<input');
    expect($kod)->not->toContain('<svg');

    expect(landningsKod('components/landing/UseCases.vue'))->toContain('boat: BoatProof');

    $nycklar = [
        'current',
        'seasons.spring',
        'seasons.summer',
        'seasons.autumn',
        'seasons.winter',
        'tasks.antifouling',
        'tasks.engine',
        'tasks.launch',
        'tasks.safety',
        'tasks.haul_out',
        'tasks.winterise',
        'tasks.storage',
    ];

    foreach ($nycklar as $nyckel) {
        $text = trans("ui.landing.use_cases.items.boat.proof.{$nyckel}", [], 'en');

        expect($text)->not->toBe("ui.landing.use_cases.items.boat.proof.{$nyckel}")
            ->and($text)->not->toBe('');
    }
});

/*
 * Klart när: `Business säger *Shared with three people*` under *Rack B3 · Spare
 * pumps*, och de tre personerna står med roll och åtkomst, med en kalenderikon
 * vid konsultens slutdatum (M183 · issue #2655). Beviset är dekorativt, och
 * texten hämtas ur språkfilen.
 */
it('ritar Business bevis som kolumner för hyllplatsen och tre personer', function () {
    $kod = landningsKod('components/landing/proofs/BusinessProof.vue');

    expect($kod)->not->toContain('aria-hidden="true"')
        ->toContain('expires: true')
        ->toContain("person.expires ? 'calendar' : 'share'")
        ->toContain("t('landing.use_cases.items.business.proof.shared')");

    foreach (['<button', '<a ', '<input', '<svg', 'proof.share\''] as $forbjuden) {
        expect($kod)->not->toContain($forbjuden);
    }

    expect(trans('ui.landing.use_cases.items.business.proof.shared', [], 'en'))->toBe('Shared with three people')
        ->and(trans()->has('ui.landing.use_cases.items.business.proof.share', 'en', false))->toBeFalse();

    $nycklar = ['title'];

    foreach (['colleague', 'supplier', 'consultant'] as $person) {
        $nycklar = [...$nycklar, "people.{$person}.name", "people.{$person}.role", "people.{$person}.access"];
    }

    foreach ($nycklar as $nyckel) {
        $text = trans("ui.landing.use_cases.items.business.proof.{$nyckel}", [], 'en');

        expect($text)->not->toBe("ui.landing.use_cases.items.business.proof.{$nyckel}")
            ->and($text)->not->toBe('');
    }
});

/*
 * Klart när: `Varje område ritar sitt bevis med samma texter som förut` (M183 ·
 * issue #2655). *Bathroom renovation* står med summan och fyra poster i egna
 * kolumner. Mimers räknar ingen planerad kostnad, så ingen sådan nämns.
 */
it('ritar Projects bevis som en kolumn för summan och en per kostnadspost', function () {
    $sokvag = resource_path('js/components/landing/proofs/ProjectsProof.vue');

    expect(file_exists($sokvag))->toBeTrue('components/landing/proofs/ProjectsProof.vue saknas');

    $kod = landningsKod('components/landing/proofs/ProjectsProof.vue');

    expect($kod)->not->toContain('aria-hidden="true"')
        ->toContain("const COSTS = ['plumber', 'tiles', 'electrician', 'drawings'];");

    expect($kod)->not->toContain('w-7/12');

    expect($kod)->not->toContain('<button');
    expect($kod)->not->toContain('<a ');
    expect($kod)->not->toContain('<input');
    expect($kod)->not->toContain('<svg');

    expect(landningsKod('components/landing/UseCases.vue'))->toContain('projects: ProjectsProof');

    $nycklar = [
        'title',
        'total',
        'costs.plumber.label',
        'costs.plumber.amount',
        'costs.tiles.label',
        'costs.tiles.amount',
        'costs.electrician.label',
        'costs.electrician.amount',
        'costs.drawings.label',
        'costs.drawings.amount',
    ];

    foreach ($nycklar as $nyckel) {
        $text = trans("ui.landing.use_cases.items.projects.proof.{$nyckel}", [], 'en');

        expect($text)->not->toBe("ui.landing.use_cases.items.projects.proof.{$nyckel}")
            ->and($text)->not->toBe('');
    }

    expect($kod)->not->toContain('budget');
    expect(File::get(lang_path('en/ui.php')))->not->toContain('budget');
});

/*
 * Klart när: `IdeaVideo.vue`, `ideaVideos` och `something_else.video.*` finns
 * inte kvar någonstans` (M183 · issue #2655 ·
 * [[ADR-0132 Startsidans nya uttryck]] § 3). De sex förslagen är text utan klick.
 */
it('ritar Something else som sex förslag i text, utan filmer', function () {
    withoutVite();

    expect(file_exists(resource_path('js/components/landing/IdeaVideo.vue')))->toBeFalse()
        ->and(trans()->has('ui.landing.use_cases.items.something_else.video', 'en', false))->toBeFalse()
        ->and(File::get(base_path('routes/web.php')))->not->toContain('ideaVideos');

    foreach (['pages/Welcome.vue', 'components/landing/UseCases.vue'] as $fil) {
        expect(landningsKod($fil))->not->toContain('IdeaVideo')
            ->not->toContain('ideaVideos')
            ->not->toContain('idea-videos');
    }

    get('/')->assertInertia(fn (AssertableInertia $page) => $page->missing('ideaVideos'));

    $kod = landningsKod('components/landing/proofs/SomethingElseProof.vue');

    foreach (['<button', '@click', 'href', '<a ', 'aria-hidden', '<svg', '<input'] as $forbjuden) {
        expect($kod)->not->toContain($forbjuden);
    }

    foreach (['recipes', 'pets', 'network', 'finances', 'travel', 'studies'] as $nyckel) {
        foreach (['title', 'line'] as $del) {
            $text = trans("ui.landing.use_cases.items.something_else.ideas.{$nyckel}.{$del}", [], 'en');

            expect($text)->not->toBe("ui.landing.use_cases.items.something_else.ideas.{$nyckel}.{$del}")
                ->and($text)->not->toBe('');
        }
    }
});

/*
 * Klart när: `Kroken för *Something else* nämner *a cat*` (M183 · issue #2655).
 */
it('nämner en katt i kroken för Something else', function () {
    expect(trans('ui.landing.use_cases.items.something_else.hook', [], 'en'))
        ->toBe('A recipe collection, a cat, a home network. Same tools, your structure.');
});

/*
 * Klart när: `Avsnittet ritar `ItemMap` på `bg-landing-sun`, och `ItemParts.vue`
 * finns inte` (M183 · issue #2657 · [[ADR-0132 Startsidans nya uttryck]] § 5).
 */
it('ritar Everything connected gul med bilen i mitten', function () {
    expect(file_exists(resource_path('js/components/landing/ItemParts.vue')))->toBeFalse()
        ->and(file_exists(resource_path('js/components/landing/ProductTour.vue')))->toBeFalse();

    preg_match('#<section\b[^>]*data-section="product".*?</section>#s', landningsKod('pages/Welcome.vue'), $avsnitt);

    expect($avsnitt[0] ?? '')->toContain('bg-landing-sun')
        ->toContain('max-w-7xl')
        ->toContain('id="product"')
        ->toContain('<ItemMap');

    expect(landningsKod('pages/Welcome.vue'))->not->toContain('shell-tone')
        ->not->toContain('bg-shell');

    expect(landningsKod('components/landing/ItemMap.vue'))->toContain('/images/landing/use-vehicles.webp')
        ->toContain("t('landing.product.car')");

    foreach (['details', 'documents', 'costs', 'tasks', 'history', 'relations-focus'] as $bild) {
        expect(file_exists(public_path("images/landing/product-{$bild}.webp")))->toBeTrue("product-{$bild}.webp saknas");
    }

    expect(trans('ui.landing.product.car', [], 'en'))->toBe('Volvo V60')
        ->and(trans('ui.landing.product.body', [], 'en'))
        ->toBe('Documents, costs, tasks and details gather around the thing they belong to. Open any of them to see it in Mimers.')
        ->and(trans('ui.landing.product.things', [], 'en'))->toBe([
            'roof_box' => 'Roof box',
            'winter_tyres' => 'Winter tyres',
            'garage' => 'Garage',
            'ev_charger' => 'EV charger',
            'boat_trailer' => 'Boat trailer',
        ]);
});

/*
 * Klart när: `De sex delarna är knappar som öppnar en dialog med samma källbild
 * och utsnitt som förut`. Sakerna runt dem går inte att klicka på.
 */
it('gör de sex delarna till knappar med samma källbild och utsnitt som förut', function () {
    $kod = landningsKod('components/landing/ItemMap.vue');

    preg_match_all("#\{ key: '(\w+)', name: '([\w-]+)', x: (\d+), y: (\d+), w: (\d+), h: (\d+), at: #", $kod, $traffar, PREG_SET_ORDER);

    expect(array_map(fn (array $traff) => implode(' ', array_slice($traff, 1)), $traffar))->toBe([
        'details product-details 100 300 940 360',
        'documents product-documents 100 5 940 810',
        'costs product-costs 100 620 940 330',
        'tasks product-tasks 100 5 940 965',
        'history product-history 100 510 940 490',
        'relations product-relations-focus 180 150 1240 700',
    ]);

    expect($kod)->toMatch('#<button\s+v-for="part in PARTS"\s+:key="part.key"\s+type="button"\s+aria-haspopup="dialog"#')
        ->toContain('@click="enlarge(part, $event)"')
        ->toMatch('#<span\s+v-for="thing in THINGS"#')
        ->toContain('<ScreenCrop')
        ->toContain('landing.product.parts.${part.key}.line')
        ->toContain('landing.product.parts.${shown.key}.alt');

    $texter = [
        'details' => ['Details', 'Registration, warranty, odometer'],
        'documents' => ['Documents', '7 files, from manual to receipts'],
        'costs' => ['Costs', '9 entries, with date and supplier'],
        'tasks' => ['Tasks', 'Front brake pads, in 2 days'],
        'history' => ['History', 'Who changed what, and when'],
        'relations' => ['Relations', '3 child items, 5 related'],
    ];

    foreach ($texter as $del => [$namn, $rad]) {
        expect(trans("ui.landing.product.parts.{$del}.label", [], 'en'))->toBe($namn)
            ->and(trans("ui.landing.product.parts.{$del}.line", [], 'en'))->toBe($rad)
            ->and(trans()->has("ui.landing.product.parts.{$del}.alt", 'en', false))->toBeTrue();
    }
});

/*
 * Klart när: `Dialogen kan byta del utan att stängas, och den valda delen är
 * märkt med `aria-pressed``.
 */
it('byter del i dialogen utan att stänga den och märker den valda', function () {
    preg_match('#<dialog\b.*?</dialog>#s', landningsKod('components/landing/ItemMap.vue'), $dialog);

    expect($dialog[0] ?? '')->toContain('v-for="part in PARTS"')
        ->toContain(':aria-pressed="part.key === shown.key ? \'true\' : \'false\'"')
        ->toContain('@click="show(part)"')
        ->toContain("t('landing.product.parts.switch')");

    preg_match('#async function show\(part\) \{.*?\n\}#s', landningsKod('components/landing/ItemMap.vue'), $byte);

    expect($byte[0] ?? '')->toContain('shown.value = part')
        ->not->toContain('close()');
});

/*
 * Klart när: `Raden om Volvon står ordagrant på sidan`.
 */
it('säger ordagrant att bilen på bilden inte är en Volvo', function () {
    expect(trans('ui.landing.product.wink', [], 'en'))
        ->toBe('Yes, we know that isn’t a Volvo. Your things, your pictures.')
        ->and(landningsKod('components/landing/ItemMap.vue'))->toContain("t('landing.product.wink')");
});

/*
 * Issue #2657 punkt 5 och 7: linjerna ligger bakom allt och städas, och under
 * `lg:` är det samma karta med tabellens lägen, aldrig en lista.
 */
it('håller kartan som karta under lg med linjer bakom som städas', function () {
    $kod = landningsKod('components/landing/ItemMap.vue');

    preg_match_all("#key: '(\w+)',[^\n]*small: \[(\d+), (\d+)\]#", $kod, $traffar, PREG_SET_ORDER);

    expect(array_map(fn (array $traff) => implode(' ', array_slice($traff, 1)), $traffar))->toBe([
        'details 17 23',
        'documents 82 23',
        'costs 11 50',
        'tasks 89 50',
        'history 17 77',
        'relations 82 77',
        'roof_box 29 5',
        'winter_tyres 71 5',
        'garage 20 96',
        'ev_charger 50 87',
        'boat_trailer 79 96',
    ]);

    expect($kod)->toContain('h-[540px] max-w-[520px]')
        ->toContain('<svg aria-hidden="true"')
        ->toContain('new ResizeObserver(draw)')
        ->and((string) strstr($kod, 'onBeforeUnmount(() => {'))->toContain('size?.disconnect()')
        ->and(strpos($kod, '<svg'))->toBeLessThan(strpos($kod, ':data-node'));
});

/*
 * Klart när: varje utsnitt öppnas större i en dialog, i högst 150 % av appens
 * storlek och aldrig högre än 85 % av fönstret (M166 · issue #2474, [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-17 punkt 3).
 */
it('öppnar varje del större i en dialog med ett tak', function () {
    $delar = landningsKod('components/landing/ItemMap.vue');

    expect($delar)->toContain('<dialog')
        ->toContain('closedby="any"')
        ->toContain('showModal()')
        ->toContain('@close=')
        ->toContain('?.focus()')
        ->toContain('autofocus')
        ->toContain('landing.product.parts.close')
        ->toContain('enlarged');

    $utsnitt = landningsKod('components/landing/ScreenCrop.vue');

    expect($utsnitt)->toContain('${w * 0.75}px')
        ->toContain('85dvh');

    foreach (['switch', 'close'] as $nyckel) {
        $text = __("ui.landing.product.parts.{$nyckel}", [], 'en');

        expect($text)->not->toBe("ui.landing.product.parts.{$nyckel}");
        expect($text)->not->toBeEmpty();
    }
});

/*
 * Klart när: varje utsnitt visar sin del av källbilden och ritas aldrig större
 * än halva källans bredd (M166 · issue #2445).
 */
it('klipper ut delen ur källbilden i högst halva källans storlek', function () {
    expect(landningsKod('components/landing/ScreenCrop.vue'))->toContain('aspect-ratio')
        ->toContain('max-width: ${w / 2}px')
        ->toContain('max-w-none')
        ->toContain('1600')
        ->toContain('overflow-hidden')
        ->toContain('loading="lazy"');
});

/*
 * Klart när: den versala raden ovanför H1 är borta, rubrikerna har den större
 * skalan och avsnitten `md:py-24` (M166 · issue #2442, [[ADR-0119 Startsidan
 * och prissidan]] § Tillägg 2026-12-16 (2) punkt 3).
 */
it('ritar startsidan med större rubriker, mer luft och utan raden ovanför H1', function () {
    $sida = landningsKod('pages/Welcome.vue');
    $filer = [
        $sida,
        landningsKod('components/landing/UseCases.vue'),
        landningsKod('components/landing/PricingSummary.vue'),
    ];

    expect($sida)->not->toContain('md:py-20');
    expect($sida)->not->toContain('landing.hero.eyebrow');

    // Hjältens H1 har skissens flytande skala ([[ADR-0132 Startsidans nya uttryck]] § 2).
    expect($sida)->toContain('<h1 class="font-serif text-[clamp(42px,5.3vw,76px)] font-medium leading-[1.05] tracking-tight text-balance text-ink">');

    $rubriker = [];

    foreach ($filer as $kod) {
        expect($kod)->not->toContain('text-3xl text-ink md:text-4xl');

        preg_match_all('#<h2 class="font-serif[^"]*"[^>]*>\s*(?:\{\{\s*t\(\'([^\']+)\')?#', $kod, $traffar, PREG_SET_ORDER);

        foreach ($traffar as $traff) {
            // Hjältens H2 behåller sin egen skala.
            if (($traff[1] ?? '') !== 'landing.hero.subheading') {
                $rubriker[] = $traff[0];
            }
        }
    }

    expect($rubriker)->toHaveCount(7);

    foreach ($rubriker as $rubrik) {
        // Avslutets rubrik är större (§ Tillägg 2026-12-16 (2) punkt 12).
        $skala = str_contains($rubrik, 'landing.final.heading') ? 'md:text-8xl' : 'md:text-5xl';

        expect($rubrik)->toContain("text-4xl leading-tight tracking-tight text-ink {$skala}");
    }

    expect(trans('ui.landing.hero.eyebrow', [], 'en'))->toBe('ui.landing.hero.eyebrow');
});

/*
 * Klart när: de fyra förtroendepunkterna och de tre länkarna finns, och inget i
 * avsnittet nämner kryptering (M183 · issue #2659,
 * [[ADR-0104 Säkerhetslöften]] § 7).
 */
it('ritar fyra förtroendepunkter och tre länkar utan ett ord om kryptering', function () {
    $avsnitt = landningsDelning();

    expect($avsnitt)->toContain("t('landing.trust.heading')")
        ->toContain('sm:columns-2')
        ->toContain('href="/security"')
        ->toContain('href="/privacy"')
        ->toContain('href="/subprocessors"');

    expect(landningsKod('pages/Welcome.vue'))
        ->toContain("const TRUST_POINTS = ['storage', 'export', 'training', 'advertising'];");

    expect(array_keys(trans('ui.landing.trust.points', [], 'en')))
        ->toBe(['storage', 'export', 'training', 'advertising'])
        ->and(trans()->has('ui.landing.trust.body', 'en', false))->toBeFalse();

    $texter = implode(' ', Arr::flatten([
        trans('ui.landing.sharing', [], 'en'),
        trans('ui.landing.ai', [], 'en'),
        trans('ui.landing.trust', [], 'en'),
    ]));

    expect(preg_match('#encrypt#i', $texter.$avsnitt))->toBe(0);
});

/*
 * De tre planerna står i en gemensam vit yta där Pro är mörk och bär
 * *Recommended*, grundarpriset står som en pill utan överstruket pris och
 * avslutet är mörkt med större rubrik (M183 · issue #2660,
 * [[ADR-0132 Startsidans nya uttryck]] § 8 · [[ADR-0119 Startsidan och
 * prissidan]] § Tillägg 2026-12-16 (2) punkt 12).
 */
it('gör Pro mörk, ritar grundarpriset som pill och ger avslutet en mörk yta', function () {
    $summering = landningsKod('components/landing/PricingSummary.vue');

    expect($summering)->toContain("t('landing.pricing.recommended')")
        ->toContain('rounded-[22px] bg-surface')
        ->toContain("plan.code === 'pro' ? 'landing-dark bg-landing-pine'");
    expect($summering)->not->toContain('line-through');

    // M187: grundarpriset är det stora priset, inte en pill; det ordinarie står under.
    expect($summering)->toContain('v-if="plan.founder_price"')
        ->toContain("t('pricing.founder_keep')")
        ->toContain("t('pricing.regular_price'");

    expect(trans('ui.landing.pricing.recommended', [], 'en'))->toBe('Recommended');

    preg_match('#data-section="final-cta".*?</section>#s', landningsKod('pages/Welcome.vue'), $avsnitt);

    expect($avsnitt[0] ?? '')->toContain('landing-dark bg-landing-pine')
        ->toContain('md:text-8xl')
        ->toContain('md:py-32');

    expect(trans('ui.landing.final.body', [], 'en'))->toBe('Start with one thing. The rest will follow.');
});

/*
 * Klart när: inget belopp står i PricingSummary.vue eller i landing.pricing;
 * allt kommer ur tabellen plan.
 */
// vakt: regeln höll redan före issue #2660 och får inte brytas av det nya uttrycket.
it('skriver inget belopp i prissammanfattningen eller i dess texter', function () {
    $belopp = Plan::query()->where('price_amount', '>', 0)->pluck('price_amount')
        ->flatMap(fn (int $amount) => [$amount, intdiv($amount, 100)])
        ->implode('|');

    $texter = implode(' ', Arr::flatten(trans('ui.landing.pricing', [], 'en')));
    $kod = landningsKod('components/landing/PricingSummary.vue');

    foreach ([$texter, $kod] as $innehall) {
        expect(preg_match('#€|\bEUR\b|(?<![\w\[.-])('.$belopp.')(?![\w\].%-])#u', $innehall))->toBe(0);
    }
});

/*
 * Klart när: gratisplanen visar noll som belopp, i planens valuta och utan
 * decimaler, och ordet *Free* står bara som planens namn.
 */
it('visar gratisplanens nolla som belopp och inte som ordet Free', function () {
    $summering = landningsKod('components/landing/PricingSummary.vue');

    expect($summering)->not->toContain('pricing.free_price')
        ->toContain('formatAmount(price.amount, price.currency, { wholeWithoutDecimals: true })');

    $skript = implode("\n", [
        "const { pathToFileURL } = await import('node:url');",
        'const m = await import(pathToFileURL('
            .json_encode(resource_path('js/composables/useFormat.js'), JSON_UNESCAPED_SLASHES).').href);',
        'const o = { wholeWithoutDecimals: true };',
        "console.log([m.formatAmount(0, 'EUR', 'en-US', o), m.formatAmount(0, 'SEK', 'en-US', o),"
            ." m.formatAmount(3900, 'EUR', 'en-US', o), m.formatAmount(3950, 'EUR', 'en-US', o),"
            ." m.formatAmount(0, 'EUR', 'en-US')].join(';'));",
    ]);

    exec('node --input-type=module -e '.escapeshellarg($skript).' 2>&1', $rader, $status);

    expect($status)->toBe(0, implode("\n", $rader));
    expect(str_replace("\u{00A0}", ' ', implode('', $rader)))->toBe('€0;SEK 0;€39;€39.50;€0.00');
});

/**
 * Deklarationerna i ett CSS-block i app.css, utan kommentarer, som
 * `egenskap => värde`.
 *
 * @return array<string, string>
 */
function landningsCssBlock(string $väljare): array
{
    $css = (string) preg_replace('#/\*.*?\*/#s', '', File::get(resource_path('css/app.css')));

    preg_match('/^'.preg_quote($väljare, '/').'\s*\{([^}]*)\}/m', $css, $block);
    preg_match_all('/(--[\w-]+):\s*([^;]+);/', $block[1] ?? '', $rader);

    return array_combine($rader[1], array_map('trim', $rader[2]));
}

/*
 * Klart när: de sex färgerna finns som tokens, och `.landing-page` och
 * `.landing-dark` binder rollerna (M183 · issue #2653,
 * [[ADR-0132 Startsidans nya uttryck]] § 1).
 */
it('har startsidans sex färger som tokens och binder om rollerna under .landing-page och .landing-dark', function () {
    expect(landningsCssBlock('@theme'))->toMatchArray([
        '--color-landing-pine' => '#12382f',
        '--color-landing-deep' => '#0c2922',
        '--color-landing-moss' => '#2a5a4c',
        '--color-landing-mist' => '#bcd3c9',
        '--color-landing-sun' => '#f7cb2d',
        '--color-landing-paper' => '#f6f5f0',
    ]);

    expect(landningsCssBlock('.landing-page'))->toBe([
        '--color-surface-muted' => 'var(--color-landing-paper)',
        '--color-ink' => '#14231e',
        '--color-ink-on-sunken' => '#14231e',
        '--color-ink-muted' => '#51625b',
        '--color-border' => '#d9dcd3',
        '--color-success' => 'var(--color-landing-pine)',
        '--color-success-soft' => '#e3ebe5',
    ]);

    expect(landningsCssBlock('.landing-dark'))->toBe([
        '--color-ink' => '#ffffff',
        '--color-ink-muted' => 'var(--color-landing-mist)',
        '--color-focus' => 'var(--color-landing-sun)',
    ]);

    expect(landningsKod('pages/Welcome.vue'))->toMatch('/class="landing-page\b/');
});

/*
 * Klart när: H1 och H2 på startsidan är medelfeta, tätt spärrade och
 * balanserade (M183 · issue #2653).
 */
it('sätter font-medium, tracking-tight och text-balance på startsidans H1 och H2', function () {
    $rubriker = [];

    foreach (['pages/Welcome.vue', 'components/landing/UseCases.vue', 'components/landing/PricingSummary.vue'] as $fil) {
        preg_match_all('#<h[12]\b[^>]*\sclass="([^"]*)"#', landningsKod($fil), $traffar);
        $rubriker = [...$rubriker, ...$traffar[1]];
    }

    // H1, hjältens H2 och de sju avsnittsrubrikerna.
    expect($rubriker)->toHaveCount(9);

    foreach ($rubriker as $klasser) {
        expect(explode(' ', $klasser))->toContain('font-serif', 'font-medium', 'tracking-tight', 'text-balance');
    }
});

test('startsidan skriver beskrivning, kanonisk adress och delningstaggar', function () {
    $html = get('/')->assertOk()->getContent();
    $url = route('welcome');
    $image = asset('images/landing/share.png');

    foreach ([
        '<meta name="description" content="'.e(__('ui.landing.meta.description')).'">',
        '<link rel="canonical" href="'.$url.'">',
        '<meta property="og:type" content="website">',
        '<meta property="og:site_name" content="'.e(config('app.name')).'">',
        '<meta property="og:title" content="',
        '<meta property="og:description" content="'.e(__('ui.landing.meta.description')).'">',
        '<meta property="og:url" content="'.$url.'">',
        '<meta property="og:image" content="'.$image.'">',
        '<meta property="og:image:width" content="1200">',
        '<meta property="og:image:height" content="630">',
        '<meta property="og:image:alt" content="'.e(__('ui.landing.meta.image_alt')).'">',
        '<meta name="twitter:card" content="summary_large_image">',
    ] as $tag) {
        expect($html)->toContain($tag);
    }
});

test('/?use=boat har startsidan som kanonisk adress', function () {
    get('/?use=boat')->assertOk()
        ->assertSee('<link rel="canonical" href="'.route('welcome').'">', false);
});

// vakt: sidor utan meta.image ska aldrig få delningstaggar.
test('en sida utan meta.image har inga og:-taggar', function () {
    expect(get('/changelog')->assertOk()->getContent())->not->toContain('property="og:');
});

test('share.png är 1200 × 630', function () {
    $size = getimagesize(public_path('images/landing/share.png'));

    expect([$size[0], $size[1]])->toBe([1200, 630]);
});

test('bevisens text i flexraderna står i en span som får krympa och avstavas', function (string $namn, string $nyckel) {
    $kod = landningsKod("components/landing/proofs/{$namn}Proof.vue");

    expect($kod)->toContain('<span class="min-w-0 hyphens-auto">{{ t(`landing.use_cases.items.'.$nyckel.'`) }}</span>');
})->with([
    'Boat' => ['Boat', 'boat.proof.tasks.${task.key}'],
    'Home' => ['Home', 'home.proof.item.details.${detail.key}'],
    'Business' => ['Business', 'business.proof.people.${person.key}.access'],
]);
