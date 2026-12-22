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

    expect($sidfot)->toContain('justify-center');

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
 * Klart när: `Varje område i USE_CASES har sin roll ur tabellen, och knappen
 * ritar den med UiIcon ovanför etiketten` (M133 · issue 645 ·
 * [[ADR-0057 Ikoner och typsnitt]] § 1). Rollerna ligger i `icon` bredvid
 * `key` och `image`; att rollerna själva finns i den slutna listan prövas av
 * tests/Feature/Frontend/IkonerTest.php.
 */
it('ger varje användningsområde sin ikonroll och ritar den med UiIcon', function () {
    $kod = landningsKod('components/landing/UseCases.vue');

    expect($kod)->toContain("import UiIcon from '../UiIcon.vue'")
        ->toContain('<UiIcon :name="useCase.icon"');

    $roller = [
        'home' => 'landing-home',
        'vehicles' => 'landing-vehicles',
        'boat' => 'landing-boat',
        'business' => 'landing-business',
        'projects' => 'landing-projects',
        'something_else' => 'landing-something-else',
    ];

    foreach ($roller as $område => $roll) {
        expect($kod)->toMatch(
            "/key:\s*'{$område}'[^}]*icon:\s*'{$roll}'/",
            "{$område} bär inte rollen {$roll} bredvid key",
        );
    }
});

/*
 * Klart när: `Det valda kortet har border-success och bg-success-soft,
 * texten är text-ink i båda lägena, och pilen ritas bara för det valda
 * kortet, med aria-hidden="true" och utan <svg>` (M133 · issue 645). Bandets
 * skroll- och radbrytningsklasser prövas av GenomgangTest, som inte ändras.
 */
it('ritar korten med ikonen ovanför etiketten och en pil under det valda', function () {
    $kod = landningsKod('components/landing/UseCases.vue');

    // Knappen fångas först och läses sedan, som i GenomgangTest: ett mönster
    // som letar inuti ett attributvärde ser inte förbi citattecknen, och
    // `:class` bär båda lägenas klasser.
    preg_match('/<button\b(?:"[^"]*"|\'[^\']*\'|[^>"\'])*?>/s', $kod, $träff);

    $kortet = $träff[0] ?? '';

    expect($kortet)->toMatch('/\brounded-card\b/')
        ->toMatch('/\bborder-border\b/')
        ->toMatch('/\bbg-surface\b/')
        ->toMatch('/\bhover:bg-surface-sunken\b/')
        ->toMatch('/\btext-ink\b/')
        ->toMatch('/\bmin-h-11\b/')
        ->toMatch('/\bmd:grow\b/')
        ->toMatch('/\bmd:basis-0\b/');

    // Etiketten står halvfet under ikonen, och bandet har luft under sig så
    // att pilen inte klipps av `overflow-x-auto`.
    expect($kod)->toContain('font-semibold');

    expect($kod)->toContain('pb-4');

    // Det valda kortet har samma toner som pillret hade, men ingen
    // text-success: etiketten står kvar i text-ink. Provet mäter kortet och
    // inte hela filen, sedan panelens lilla rubrik bär text-success.
    expect($kortet)->toContain('border-success bg-success-soft');

    expect($kortet)->not->toContain('text-success');

    // Pilen ritas bara för det valda kortet, som dekoration, med CSS — en
    // roterad kvadrat, aldrig en handskriven <svg>.
    expect($kod)->toMatch(
        '/<span\s+v-if="open === useCase\.key"\s+aria-hidden="true"[^>]*rotate-45[^>]*>/s',
        'pilen saknar v-if mot det valda kortet, aria-hidden eller rotate-45',
    );

    expect($kod)->not->toContain('<svg');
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
 * Klart när: `Avsnittet *Reminders and time* ritar `reminders.webp` i en ram
 * med formatet 16:10` och ``reminders.svg` är borttagen, och alt-texten är
 * oförändrad` (M154 · issue #2360 · [[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-13).
 */
it('ritar Reminders and time med den panorerande skärmbilden', function () {
    expect(file_exists(public_path('images/landing/reminders.webp')))->toBeTrue()
        ->and(file_exists(public_path('images/landing/reminders.svg')))->toBeFalse()
        ->and(trans('ui.landing.images.reminders', [], 'en'))->toBe('Upcoming tasks and reminders');

    preg_match('#data-section="reminders".*?</section>#s', landningsKod('pages/Welcome.vue'), $avsnitt);

    expect($avsnitt[0] ?? '')->toContain('<PanningImage')
        ->toContain('name="reminders"')
        ->toContain('extension="webp"')
        ->toContain(':width="1320"')
        ->toContain(':height="2324"');
});

/*
 * Klart när: `Avsnittet *Reminders and time* visar tre uppgiftskort med titel,
 * item och tid, i ordningen heat pump, smoke alarms, car insurance`, `Från
 * `md:` överlappar korten telefonbildens högra kant och sticker ut åt höger
 * från `xl:`, och under `md:` står de under bilden` och `Korten är `aria-hidden` och ritar ingen egen
 * `<svg>`` (M166 · issue #2444 · [[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-16 (2) punkt 7).
 */
it('lägger tre uppgiftskort med sina item över telefonbilden', function () {
    preg_match('#data-section="reminders".*?</section>#s', landningsKod('pages/Welcome.vue'), $avsnitt);

    expect($avsnitt[0] ?? '')->toContain('<PanningImage')
        ->toContain('<TaskCards />')
        ->toMatch('#<div class="relative">\s*<PanningImage\b[^>]*/>\s*<div class="mt-4 md:absolute md:bottom-8 md:right-0 md:mt-0 md:w-80 xl:-right-12">\s*<TaskCards />#s');

    expect($avsnitt[0] ?? '')->not->toContain('-left-');

    $kod = landningsKod('components/landing/TaskCards.vue');

    expect($kod)->toContain('aria-hidden="true"')
        ->toContain("const TASKS = ['heat_pump', 'smoke_alarms', 'car_insurance'];")
        ->toContain('rounded-full border-2 border-border')
        ->toContain('landing.reminders.tasks.${task}.title')
        ->toContain('landing.reminders.tasks.${task}.item')
        ->toContain('landing.reminders.tasks.${task}.when');

    expect($kod)->not->toContain('<svg');

    expect(trans('ui.landing.reminders.tasks', [], 'en'))->toBe([
        'heat_pump' => ['title' => 'Service the heat pump', 'item' => 'Heat pump', 'when' => 'In 5 days'],
        'smoke_alarms' => ['title' => 'Replace smoke alarm batteries', 'item' => 'The house', 'when' => 'In 2 weeks'],
        'car_insurance' => ['title' => 'Renew the car insurance', 'item' => 'Car insurance', 'when' => 'Next month'],
    ]);
});

/*
 * Klart när: `Avsnittet *When it changes hands* visar ägarbyteskortet till
 * vänster`, `Varken kortet eller dess texter nämner historik` och
 * `ownership.webp` och `landing.images.ownership` är borttagna (M166 ·
 * issue #2447 · [[ADR-0119 Startsidan och prissidan]] § Tillägg
 * 2026-12-16 (2) punkt 9).
 */
it('ritar ägarbytet som ett kort utan historik', function () {
    expect(file_exists(public_path('images/landing/ownership.webp')))->toBeFalse()
        ->and(trans()->has('ui.landing.images.ownership', 'en', false))->toBeFalse();

    preg_match('#data-section="ownership".*?</section>#s', landningsKod('pages/Welcome.vue'), $avsnitt);

    expect($avsnitt[0] ?? '')->toContain('<OwnershipCard />')
        ->toContain('<h2');

    expect($avsnitt[0])->not->toContain('<LandingImage');

    expect(strpos($avsnitt[0], '<OwnershipCard />'))->toBeLessThan(strpos($avsnitt[0], '<h2'));

    $kod = File::get(resource_path('js/components/landing/OwnershipCard.vue'));

    expect(landningsKod('components/landing/OwnershipCard.vue'))
        ->toContain('aria-hidden="true"')
        ->toContain("const RECORDS = ['documents', 'schedules', 'fields', 'costs'];")
        ->toContain("const KEPT = [{ key: 'receipt', icon: 'document' }, { key: 'logbook', icon: 'landing-logbook' }];");

    $kort = trans('ui.landing.ownership.card', [], 'en');

    expect(stripos($kod, 'history'))->toBeFalse()
        ->and(stripos((string) json_encode($kort), 'history'))->toBeFalse();

    expect($kort)->toBe([
        'container' => 'Freya',
        'from' => 'You',
        'to' => 'New owner',
        'goes' => 'Goes with it',
        'records' => [
            'documents' => 'Documents',
            'schedules' => 'Schedules',
            'fields' => 'Fields',
            'costs' => 'Costs',
        ],
        'keep' => 'You keep',
        'kept' => [
            'receipt' => 'Purchase receipt',
            'logbook' => 'Private logbook',
        ],
    ]);
});

/*
 * Klart när: `Avsnittet *Share without losing control* visar delningskortet`,
 * `Varje persons roll och nivå kommer ur appens nycklar` och `sharing.webp`
 * och `landing.images.sharing` är borttagna (M166 · issue #2446 ·
 * [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (2) punkt 8).
 */
it('ritar delningen som ett kort med appens roller och nivåer', function () {
    expect(file_exists(public_path('images/landing/sharing.webp')))->toBeFalse()
        ->and(trans()->has('ui.landing.images.sharing', 'en', false))->toBeFalse();

    preg_match('#data-section="sharing".*?</section>#s', landningsKod('pages/Welcome.vue'), $avsnitt);

    expect($avsnitt[0] ?? '')->toContain('<SharingCard');

    $kod = File::get(resource_path('js/components/landing/SharingCard.vue'));

    expect(landningsKod('components/landing/SharingCard.vue'))
        ->toContain('aria-hidden="true"')
        ->toContain('sharing.role.')
        ->toContain('sharing.level.')
        ->toContain('agents.level.read');

    // Hela listan jämförs, så att ordning, antal, roll, nivå och extra rad är låsta.
    preg_match('#const PEOPLE = \[(.*?)\];#s', $kod, $lista);
    preg_match_all("#\{ key: '(\w+)', role: '(\w+)', level: '(\w+)', extra: (?:'(\w+)'|null) \}#", $lista[1] ?? '', $rader, PREG_SET_ORDER);

    expect(array_map(fn (array $rad) => [$rad[1], $rad[2], $rad[3], $rad[4] ?? null], $rader))->toBe([
        ['partner', 'member', 'write', 'assistant'],
        ['service_yard', 'managed', 'create', null],
        ['insurer', 'guest', 'read', 'until'],
    ]);

    foreach (['Add only', 'Read only', 'Read & write'] as $påhittad) {
        expect($kod)->not->toContain($påhittad);
    }

    expect(trans('ui.landing.sharing.card', [], 'en'))->toBe([
        'container' => 'Freya',
        'heading' => 'People with access',
        'people' => [
            'partner' => ['name' => 'Partner'],
            'service_yard' => ['name' => 'Service yard'],
            'insurer' => ['name' => 'Insurer'],
        ],
        'assistant' => 'Their assistant: :level',
        'until' => 'Until 31 Mar 2027',
    ]);
});

/*
 * Klart när: avsnitt 07 visar `AgentVideo` i stället för agentkortet, filmen är
 * tystad och startar via en `IntersectionObserver`, och ett klick öppnar den
 * större i en `<dialog>` (M169 · issue 772 · [[ADR-0119 Startsidan och
 * prissidan]] § Tillägg 2026-12-17 (2)).
 */
it('visar AI-avsnittet som en film som öppnas större', function () {
    expect(file_exists(public_path('images/landing/ai.svg')))->toBeFalse()
        ->and(trans()->has('ui.landing.images.ai', 'en', false))->toBeFalse()
        ->and(file_exists(resource_path('js/components/landing/AgentCard.vue')))->toBeFalse()
        ->and(trans()->has('ui.landing.ai.card', 'en', false))->toBeFalse();

    preg_match('#data-section="ai".*?</section>#s', landningsKod('pages/Welcome.vue'), $avsnitt);

    $avsnittskod = (string) ($avsnitt[0] ?? '');

    expect($avsnittskod)->toContain('<div class="justify-self-center md:justify-self-end">')
        ->toContain('<AgentVideo />')
        ->and(str_contains($avsnittskod, 'AgentCard'))->toBeFalse()
        ->and(str_contains($avsnittskod, '<LandingImage'))->toBeFalse();

    foreach (['agent-demo.webm', 'agent-demo.mp4', 'agent-demo-poster.webp'] as $fil) {
        expect(file_exists(public_path('images/landing/'.$fil)))->toBeTrue();
    }

    $film = landningsKod('components/landing/AgentVideo.vue');

    foreach ([
        'muted', 'loop', 'playsinline', 'preload="none"', 'agent-demo.webm', 'type="video/webm"',
        'agent-demo.mp4', 'type="video/mp4"', 'agent-demo-poster.webp', 'w-[270px]', 'aspect-[540/1018]',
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
 * Klart när: `Med `prefers-reduced-motion: reduce` eller under 768 px står
 * bilden still` och `Scroll-lyssnaren är passiv, gäller bara medan ramen syns
 * och kopplas av när komponenten tas bort` (M154 · issue #2360).
 */
it('panorerar bara när rörelse är önskad och ramen syns', function () {
    expect(landningsKod('components/landing/PanningImage.vue'))
        ->toContain('prefers-reduced-motion')
        ->toContain('min-width: 768px')
        ->toContain('IntersectionObserver')
        ->toContain('requestAnimationFrame')
        ->toContain('passive: true')
        ->toContain('onBeforeUnmount')
        ->toContain("removeEventListener('scroll'")
        ->toContain('aspect-[16/10]');
});

/*
 * Klart när: `Varje kort under *What matters to you?* ritar sin miniatyr
 * `-thumb.webp` överst, dekorativ, med ikon och etikett på en rad under` och
 * `Panelen ritar `use-{område}.webp` till vänster om texten över `md:`, med
 * alt-text ur `landing.images.*` (M148 · issue #2301 ·
 * [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11).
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

        $alt = trans("ui.landing.images.{$bild}", [], 'en');

        expect($alt)->not->toBe("ui.landing.images.{$bild}");
        expect($alt)->not->toBe('');
    }

    expect(trans('ui.landing.images.use-something-else', [], 'en'))
        ->toBe('A bowl of spaghetti with meatballs');

    $kort = File::get(resource_path('js/components/landing/UseCases.vue'));

    expect($kort)->toContain('-thumb.webp')
        ->toContain('alt=""')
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
 * Klart när: `Panelerna för Home, Vehicles, Boat, Business och Projects visar
 * liten rubrik, rubrik och krok ur tabellen; ingen av dem säger *In one
 * place*`, `*Something else* bär liten rubrik, rubrik och krok enligt
 * tabellen`, `panel_body finns inte kvar` och `Panelerna står i samma
 * rutnätscell, de icke valda är invisible` (M151 · issue #2331 och M152 ·
 * issue #2340 · [[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-11 (3) och (4)).
 */
it('ger varje panel en egen text och en plats för sitt bevis', function () {
    $kod = landningsKod('components/landing/UseCases.vue');
    $lang = File::get(lang_path('en/ui.php'));

    foreach (['home', 'vehicles', 'boat', 'business', 'projects'] as $område) {
        $liten = trans("ui.landing.use_cases.items.{$område}.eyebrow", [], 'en');
        $rubrik = trans("ui.landing.use_cases.items.{$område}.heading", [], 'en');
        $krok = trans("ui.landing.use_cases.items.{$område}.hook", [], 'en');

        expect($liten)->not->toBe("ui.landing.use_cases.items.{$område}.eyebrow")
            ->and($liten)->not->toBe('')
            ->and($rubrik)->not->toBe("ui.landing.use_cases.items.{$område}.heading")
            ->and($rubrik)->not->toBe('')
            ->and($rubrik)->not->toContain('In one place')
            ->and($krok)->not->toBe("ui.landing.use_cases.items.{$område}.hook")
            ->and($krok)->not->toBe('');
    }

    $liten = trans('ui.landing.use_cases.items.something_else.eyebrow', [], 'en');
    $rubrik = trans('ui.landing.use_cases.items.something_else.heading', [], 'en');
    $krok = trans('ui.landing.use_cases.items.something_else.hook', [], 'en');

    expect($liten)->toBe('Your thing, your way')
        ->and($rubrik)->toBe('If you can name it, Mimers can keep it.')
        ->and($rubrik)->not->toContain('In one place')
        ->and($krok)->toBe('A recipe collection, a dog, a home network. Same tools, your structure.');

    // Liten rubrik ritas bara när posten bär `eyebrow: true`.
    expect($kod)->toMatch("/key:\\s*'something_else'[^}]*eyebrow:\\s*true/");

    expect($lang)->not->toContain('panel_body');
    expect($kod)->not->toContain('panel_body');

    expect($kod)->toContain('col-start-1 row-start-1')
        ->toContain("'invisible'")
        ->toContain('<component :is="PROOFS[useCase.key]"')
        ->toContain('vehicles: VehiclesProof');

    expect($kod)->not->toContain('open !== null');
});

/*
 * Klart när: Home är vald från början, `?use=` väljer ett annat område, ett
 * okänt eller tomt värde ger Home, sidan skrollar inte dit och ett klick på det
 * valda kortet stänger inte panelen (issue 756 · [[ADR-0119 Startsidan och
 * prissidan]] § Tillägg 2026-12-17 punkt 1–2).
 */
it('väljer Home om adressen inte väljer ett annat område', function () {
    $kod = landningsKod('components/landing/UseCases.vue');

    expect($kod)->toContain("new URLSearchParams(window.location.search).get('use')")
        ->toContain("useCase.key.replace('_', '-')")
        ->toContain(": 'home'")
        ->toContain('ref(initialUseCase())')
        ->toContain('@click="select(useCase.key)"');

    // Området är aldrig tomt; `idea` (filmen, M172) får vara `null`, så bara `open` prövas.
    expect($kod)->not->toContain('const open = ref(null)');
    expect($kod)->not->toContain('function toggle(');
    expect($kod)->not->toContain('? null :');
    expect($kod)->not->toContain('scrollIntoView');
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
 * bär aria-hidden="true", och komponenten har ingen knapp, länk, <input> eller
 * <svg>`; `Ingen text står i komponenten; allt kommer ur lang/en/ui.php`
 * (M151 · issue #2332 · [[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-11 (3)). Beviset är dekorativt och ritas bara med
 * designsystemets klasser och UiIcon; texten hämtas ur språkfilen.
 */
it('ritar Home bevis som två kort med uppgifter och item', function () {
    $sokvag = resource_path('js/components/landing/proofs/HomeProof.vue');

    expect(file_exists($sokvag))->toBeTrue('components/landing/proofs/HomeProof.vue saknas');

    $kod = landningsKod('components/landing/proofs/HomeProof.vue');

    expect($kod)->toContain('aria-hidden="true"')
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
 * och *You are here* på sommaren med en grön linje ovanför`; `Roten bär
 * aria-hidden="true", och komponenten har ingen knapp, länk, <input> eller
 * <svg>`; `Ingen text står i komponenten; allt kommer ur lang/en/ui.php`
 * (M151 · issue #2333 · [[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-11 (3)). Beviset är dekorativt och ritas bara med
 * designsystemets klasser och UiIcon; texten hämtas ur språkfilen.
 */
it('ritar Boat bevis som fyra säsonger med uppgifter och You are here', function () {
    $sokvag = resource_path('js/components/landing/proofs/BoatProof.vue');

    expect(file_exists($sokvag))->toBeTrue('components/landing/proofs/BoatProof.vue saknas');

    $kod = landningsKod('components/landing/proofs/BoatProof.vue');

    expect($kod)->toContain('aria-hidden="true"')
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
 * Klart när: `Business-panelen visar åtkomstlistan för *Rack B3 · Spare
 * pumps* med tre personer, deras roller och åtkomst, och en kalenderikon vid
 * konsultens slutdatum`; `Roten bär aria-hidden="true", och komponenten har
 * ingen knapp, länk, <input> eller <svg>`; `Ingen text står i komponenten utom
 * avatarens initialer; allt annat kommer ur lang/en/ui.php`
 * (M151 · issue #2334 · [[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-11 (3)). Beviset är dekorativt och ritas bara med
 * designsystemets klasser och UiIcon; texten hämtas ur språkfilen.
 */
it('ritar Business bevis som en åtkomstlista med tre personer', function () {
    $sokvag = resource_path('js/components/landing/proofs/BusinessProof.vue');

    expect(file_exists($sokvag))->toBeTrue('components/landing/proofs/BusinessProof.vue saknas');

    $kod = landningsKod('components/landing/proofs/BusinessProof.vue');

    expect($kod)->toContain('aria-hidden="true"')
        ->toContain('rounded-full bg-accent-soft')
        ->toContain('expires: true');

    expect($kod)->not->toContain('<button');
    expect($kod)->not->toContain('<a ');
    expect($kod)->not->toContain('<input');
    expect($kod)->not->toContain('<svg');

    expect(landningsKod('components/landing/UseCases.vue'))->toContain('business: BusinessProof');

    $nycklar = [
        'title',
        'people.colleague.name',
        'people.colleague.role',
        'people.colleague.access',
        'people.supplier.name',
        'people.supplier.role',
        'people.supplier.access',
        'people.consultant.name',
        'people.consultant.role',
        'people.consultant.access',
        'share',
    ];

    foreach ($nycklar as $nyckel) {
        $text = trans("ui.landing.use_cases.items.business.proof.{$nyckel}", [], 'en');

        expect($text)->not->toBe("ui.landing.use_cases.items.business.proof.{$nyckel}")
            ->and($text)->not->toBe('');
    }
});

/*
 * Klart när: `Projects-panelen visar *Bathroom renovation* med summan €5,820
 * och fyra poster som staplar, den längsta för rörmokaren`; `Roten bär
 * aria-hidden="true", och komponenten har ingen knapp, länk, <input> eller
 * <svg>`; `Ingen text står i komponenten; allt kommer ur lang/en/ui.php`
 * (M151 · issue #2335 · [[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-11 (3)). Beviset är dekorativt och ritas bara med
 * designsystemets klasser och UiIcon; texten hämtas ur språkfilen, och
 * eftersom Mimers inte räknar någon planerad kostnad nämns ingen sådan.
 */
it('ritar Projects bevis som fyra kostnadsposter med summa', function () {
    $sokvag = resource_path('js/components/landing/proofs/ProjectsProof.vue');

    expect(file_exists($sokvag))->toBeTrue('components/landing/proofs/ProjectsProof.vue saknas');

    $kod = landningsKod('components/landing/proofs/ProjectsProof.vue');

    expect($kod)->toContain('aria-hidden="true"')
        ->toContain('w-full')
        ->toContain('w-7/12')
        ->toContain('w-5/12')
        ->toContain('w-1/12');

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
 * Klart när: `Ett kort med film är en <button> med aria-pressed`; `Inget kort
 * länkar till /use-cases`; filmen i panelen och texterna under `video` (M172 ·
 * issue 782 · [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-18).
 * Korten ritas utan fält och handskriven SVG; texten hämtas ur
 * `lang/en/ui.php`.
 */
it('ritar Something else som sex förslag som visar en film i panelen', function () {
    $sokvag = resource_path('js/components/landing/proofs/SomethingElseProof.vue');

    expect(file_exists($sokvag))->toBeTrue('components/landing/proofs/SomethingElseProof.vue saknas');

    $kod = landningsKod('components/landing/proofs/SomethingElseProof.vue');

    expect($kod)->toContain('<button')
        ->toContain('type="button"')
        ->toContain('aria-pressed')
        ->toContain('videos.includes(')
        ->toContain("emit('select'")
        ->toContain('focus-visible:ring-2')
        ->toContain('min-h-11');

    foreach (['/use-cases', 'href', '<a ', 'aria-hidden', '<svg', '<input'] as $forbjuden) {
        expect($kod)->not->toContain($forbjuden);
    }

    $panel = landningsKod('components/landing/UseCases.vue');

    expect($panel)->toContain('<IdeaVideo')
        ->toContain('<SomethingElseProof')
        ->toContain(':videos="ideaVideos"')
        ->toContain('idea.value = null');
    expect($panel)->not->toContain('something_else: SomethingElseProof');

    $film = landningsKod('components/landing/IdeaVideo.vue');

    foreach ([
        '/images/landing/idea-', '.webm', 'type="video/webm"', '.mp4', 'type="video/mp4"', '-poster.webp',
        'muted', 'loop', 'playsinline', 'object-cover', 'prefers-reduced-motion', 'scrollIntoView',
        "block: 'nearest'", 'aria-haspopup="dialog"', '<dialog', 'closedby="any"', 'showModal()', '@close=',
        'controls', 'currentTime', '?.focus()', '85dvh', 'media-play', 'media-pause',
    ] as $krav) {
        expect($film)->toContain($krav);
    }

    foreach (['autoplay', 'IntersectionObserver', 'setTimeout', 'setInterval'] as $forbjuden) {
        expect($film)->not->toContain($forbjuden);
    }

    foreach (['description', 'enlarge', 'play', 'pause', 'close'] as $nyckel) {
        $text = trans("ui.landing.use_cases.items.something_else.video.{$nyckel}", [], 'en');

        expect($text)->not->toBe("ui.landing.use_cases.items.something_else.video.{$nyckel}")
            ->and($text)->not->toBe('');

        if (in_array($nyckel, ['description', 'enlarge'], true)) {
            expect($text)->toContain(':title');
        }
    }

    $nycklar = ['recipes', 'pets', 'network', 'finances', 'travel', 'studies'];

    foreach ($nycklar as $nyckel) {
        $titel = trans("ui.landing.use_cases.items.something_else.ideas.{$nyckel}.title", [], 'en');
        $rad = trans("ui.landing.use_cases.items.something_else.ideas.{$nyckel}.line", [], 'en');

        expect($titel)->not->toBe("ui.landing.use_cases.items.something_else.ideas.{$nyckel}.title")
            ->and($titel)->not->toBe('')
            ->and($rad)->not->toBe("ui.landing.use_cases.items.something_else.ideas.{$nyckel}.line")
            ->and($rad)->not->toBe('');
    }

    $ikoner = landningsKod('icons/index.js');

    foreach (['landing-recipes', 'landing-pets', 'landing-network', 'landing-finances', 'landing-travel', 'landing-studies'] as $roll) {
        expect($ikoner)->toContain("'{$roll}':");
    }
});

it('skickar bara förslag med alla tre filmfilerna till startsidan', function () {
    config(['pricing.landing_enabled' => true]);
    withoutVite();

    $mapp = public_path('images/landing/');
    $filer = ['idea-pets.webm', 'idea-pets.mp4', 'idea-pets-poster.webp', 'idea-travel.webm'];

    try {
        get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('ideaVideos', []));

        foreach ($filer as $fil) {
            File::put($mapp.$fil, '');
        }

        get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('ideaVideos', ['pets']));
    } finally {
        foreach ($filer as $fil) {
            File::delete($mapp.$fil);
        }
    }
});

/*
 * Klart när: avsnittet har den mörka ytan, och `ProductTour.vue`, kartbilderna
 * och `landing.product.tour` är borta (M166 · issue #2445 · [[ADR-0119
 * Startsidan och prissidan]] § Tillägg 2026-12-16 (2) punkt 4 och 6).
 */
it('ritar Everything connected mörk med delarna i stället för rundturen', function () {
    expect(file_exists(resource_path('js/components/landing/ProductTour.vue')))->toBeFalse();

    foreach (['neighbourhood', 'whole'] as $bild) {
        expect(file_exists(public_path("images/landing/product-relations-{$bild}.webp")))->toBeFalse();
    }

    foreach (['details', 'documents', 'costs', 'tasks', 'history', 'relations-focus'] as $bild) {
        expect(file_exists(public_path("images/landing/product-{$bild}.webp")))->toBeTrue("product-{$bild}.webp saknas");
    }

    preg_match('#<section\b[^>]*data-section="product".*?</section>#s', landningsKod('pages/Welcome.vue'), $avsnitt);

    expect($avsnitt[0] ?? '')->toContain('bg-shell')
        ->toContain('shell-tone')
        ->toContain('id="product"')
        ->toContain('<ItemParts');

    expect(trans('ui.landing.product.tour', [], 'en'))->toBe('ui.landing.product.tour');

    $nycklar = ['region', 'item.alt'];

    foreach (['details', 'documents', 'costs', 'tasks', 'history', 'relations'] as $del) {
        $nycklar = [...$nycklar, "{$del}.label", "{$del}.alt"];
    }

    foreach ($nycklar as $nyckel) {
        $text = trans("ui.landing.product.parts.{$nyckel}", [], 'en');

        expect($text)->not->toBe("ui.landing.product.parts.{$nyckel}")
            ->and($text)->not->toBe('');
    }
});

/*
 * Klart när: delarna står i två kolumner från `md:` och i en karusell som sveps
 * för hand under `md:`, i tabellens ordning och med tabellens utsnitt, och
 * raden är en namngiven region som nås med tangentbordet (M166 · issue #2468,
 * [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-16 (3)).
 */
it('ritar huvudet och delarna i två kolumner på dator och i en karusell på mobil', function () {
    $kod = landningsKod('components/landing/ItemParts.vue');

    preg_match_all("#\{ key: '(\w+)', name: '([\w-]+)', x: (\d+), y: (\d+), w: (\d+), h: (\d+)(?:, column: '(\w+)', order: '(order-\d)')? \}#", $kod, $traffar, PREG_SET_ORDER);

    expect(array_map(fn (array $traff) => implode(' ', array_slice($traff, 1)), $traffar))->toBe([
        'item product-details 100 80 940 200',
        'details product-details 100 300 940 360 left order-1',
        'documents product-documents 100 5 940 810 right order-2',
        'costs product-costs 100 620 940 330 left order-3',
        'tasks product-tasks 100 5 940 965 right order-4',
        'history product-history 100 510 940 490 left order-5',
        'relations product-relations-focus 180 150 1240 700 left order-6',
    ]);

    expect($kod)->toContain('md:grid-cols-2')
        ->toContain('snap-x')
        ->toContain('snap-mandatory')
        ->toContain('overflow-x-auto')
        ->toContain('md:overflow-x-visible')
        ->toContain('w-[85%]')
        ->toContain('snap-start')
        ->toContain('md:flex-col')
        ->toContain('role="region"')
        ->toContain('tabindex="0"')
        ->toContain('landing.product.parts.region')
        ->toContain('<figcaption')
        ->toContain('<ScreenCrop')
        ->toContain('landing.product.parts.${part.key}.alt');

    expect($kod)->not->toContain('setTimeout');
    expect($kod)->not->toContain('setInterval');
    expect($kod)->toContain('<button')
        ->toContain('type="button"')
        ->toContain('aria-haspopup="dialog"')
        ->toContain('cursor-zoom-in')
        ->toContain('landing.product.parts.enlarge');
    expect($kod)->not->toContain('md:col-span-2');
});

/*
 * Klart när: varje utsnitt, huvudet inräknat, öppnas större i en dialog, i högst
 * 150 % av appens storlek och aldrig högre än 85 % av fönstret (M166 · issue
 * #2474, [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-17 punkt 3).
 */
it('öppnar varje del större i en dialog med ett tak', function () {
    $delar = landningsKod('components/landing/ItemParts.vue');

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

    foreach (['enlarge', 'close'] as $nyckel) {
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

    expect($rubriker)->toHaveCount(9);

    foreach ($rubriker as $rubrik) {
        // Avslutets rubrik är större (§ Tillägg 2026-12-16 (2) punkt 12).
        $skala = str_contains($rubrik, 'landing.final.heading') ? 'md:text-6xl' : 'md:text-5xl';

        expect($rubrik)->toContain("text-4xl leading-tight tracking-tight text-ink {$skala}");
    }

    expect(trans('ui.landing.hero.eyebrow', [], 'en'))->toBe('ui.landing.hero.eyebrow');
});

/*
 * Klart när: `Panelens foto tar 7/12 av bredden från `md:` och går ut till
 * panelens kant`, `Under `md:` står fotot överst i 3:2` och `LandingImage utan
 * fill ritar exakt som förut` (M166 · issue #2443 · [[ADR-0119 Startsidan och
 * prissidan]] § Tillägg 2026-12-16 (2) punkt 5).
 */
it('låter fotot i användningsområdenas panel gå ut till kanten på 7/12', function () {
    $bild = landningsKod('components/landing/LandingImage.vue');

    expect($bild)->toContain('fill: { type: Boolean, default: false }')
        ->toContain("props.fill ? 'h-full w-full object-cover' : 'h-auto w-full rounded-card border border-border bg-surface-muted'");

    preg_match('#:id="`use-case-panel-.*</template>#s', landningsKod('components/landing/UseCases.vue'), $panel);

    expect($panel[0] ?? '')->toContain('grid overflow-hidden rounded-card border border-border bg-surface content-start md:grid-cols-12 md:content-stretch')
        ->toContain('aspect-[3/2] md:col-span-7 md:aspect-auto md:min-h-96')
        ->toContain('p-6 md:col-span-5 md:self-center md:p-8')
        ->toMatch('#<LandingImage\b[^>]*\sfill\s*/>#s');

    expect($panel[0] ?? '')->not->toContain('md:grid-cols-2');
});

/*
 * Klart när: `De fem förtroendepunkterna står i två kolumner från md:, i serif
 * text-2xl med en tunn linje ovanför varje, utan bockikoner` och `Texterna och
 * de tre länkarna är oförändrade` (M166 · issue #2449 · [[ADR-0119 Startsidan
 * och prissidan]] § Tillägg 2026-12-16 (2) punkt 11).
 */
it('ritar förtroendepunkterna som stor typografi i två kolumner utan bockar', function () {
    preg_match('#data-section="trust".*?</section>#s', landningsKod('pages/Welcome.vue'), $avsnitt);

    expect($avsnitt[0] ?? '')->toContain('md:grid-cols-2')
        ->toContain('font-serif text-2xl')
        ->toContain('border-t')
        ->toContain('href="/security"')
        ->toContain('href="/privacy"')
        ->toContain('href="/subprocessors"');

    expect($avsnitt[0])->not->toContain('name="check"');
});

/*
 * Klart när: Pro-kortet har grön kant och *Recommended* överst, grundarpriset
 * står som en grön pill utan överstruket pris och avslutet har större rubrik
 * och mer luft (M166 · issue #2450 · [[ADR-0119 Startsidan och prissidan]]
 * § Tillägg 2026-12-16 (2) punkt 12).
 */
it('framhäver Pro, ritar grundarpriset som pill och ger avslutet mer luft', function () {
    $summering = landningsKod('components/landing/PricingSummary.vue');

    expect($summering)->toContain("t('landing.pricing.recommended')")
        ->toContain('ring-success')
        ->toContain("'pro'");
    expect($summering)->not->toContain('line-through');

    preg_match('#<p\s+v-if="plan\.founder_price"[^>]*>#', $summering, $rad);

    expect($rad[0] ?? '')->toContain('rounded-pill');

    expect(trans('ui.landing.pricing.recommended', [], 'en'))->toBe('Recommended');

    preg_match('#data-section="final-cta".*?</section>#s', landningsKod('pages/Welcome.vue'), $avsnitt);

    expect($avsnitt[0] ?? '')->toContain('md:text-6xl')
        ->toContain('md:py-32');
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

    // H1, hjältens H2 och de nio avsnittsrubrikerna.
    expect($rubriker)->toHaveCount(11);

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
