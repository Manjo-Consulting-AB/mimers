<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

/*
 * Issue 170 · Containerns hjälte. Se [[ADR-0050 Desktopdesignen]] § 2–4,
 * [[ADR-0047 Containerns bild]] § Beslut,
 * resources/js/components/ContainerHero.vue,
 * resources/js/layouts/ContainerLayout.vue och
 * resources/js/layouts/containerSections.js.
 *
 * **Filen prövar både ytan och propparna.** Hjälten är en form som ritas ur
 * containern — bilden, arten, namnet och hela beskrivningen — och den formen
 * går att läsa ur källkoden; vilken sida som ber om vilken hjälte, och vad
 * `can.update` svarar, är däremot svar som kommer från servern och prövas
 * genom rutterna. Sedan issue 646 ritar hjälten ingen väg till
 * inställningssidan — den ligger i flikraden — och `can`-flaggan bor kvar i
 * skalet för pennan.
 *
 * **Det som INTE prövas här** är det som kräver en webbläsare: att hjälten ser
 * ut som `container.jpeg` och `kostnader.png`, att bilden beskärs rätt i sin
 * ruta, och att kontrasten mellan texten och skuggan håller i en hand. Det
 * står i PR-kroppens handprov. Träffytan på 44 px och frånvaron av sidledsskroll
 * prövas för varje fil i tests/Feature/Frontend/GenomgangTest.php, och att
 * flikraden är *Översikt · Items · Historik* i FlikradTest.php.
 *
 * Kommentarer rensas bort före varje källkodsprov, som i grannfilerna: docblocken
 * är svenska med flit (AGENTS.md § Språk i koden), och en regel som letar efter
 * en markup ska inte kunna nöjas av en mening i en kommentar.
 *
 * Hjälparna har prefixet `hjalte` — Pest lägger alla testfiler i samma namnrymd
 * när hela sviten körs.
 */

/**
 * Ett ägarkonto med en medlem, och en container ägd av kontot.
 *
 * Medlemmen och inte en delegat: hjälten ritas för var och en som når
 * containern, men flaggan `can.update` kräver en containerbred skrivrätt.
 *
 * @return array{0: Account, 1: User, 2: Container}
 */
function hjalteKontext(): array
{
    $konto = Account::factory()->create();
    $anvandare = User::factory()->create();
    $konto->users()->attach($anvandare, ['role' => 'owner']);
    $container = Container::factory()->for($konto, 'account')->create();

    return [$konto, $anvandare, $container];
}

/**
 * En delegerad läsare: en containerbred `container_access` på `read`, utan
 * konto i ägarkontot. Hon når varje flik men får aldrig `can.update`.
 */
function hjalteLasare(Container $container): User
{
    $lasare = User::factory()->create();

    ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'item_id' => null,
        'grantee_type' => 'user',
        'grantee_id' => $lasare->id,
        'level' => 'read',
        'kind' => 'member',
        'granted_by_user_id' => User::factory()->create()->id,
    ]);

    return $lasare;
}

/**
 * Källkoden med kommentarer borta. Samma tre slag som GenomgangTest rensar:
 * blockkommentarer, HTML-kommentarer och radkommentarer.
 */
function hjalteKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/**
 * Öppningstaggen för en komponent i en fil, som rå markup — samma form som
 * genomgangTaggar i GenomgangTest. Attributvärdena matchas med citattecken runt
 * om, så ett `>` inuti ett värde inte avslutar taggen i förtid.
 */
function hjalteTagg(string $kod, string $komponent): string
{
    preg_match(
        '/<'.$komponent.'\b((?:"[^"]*"|\'[^\']*\'|[^>"\'])*?)>/s',
        $kod,
        $träffar,
    );

    return $träffar[0] ?? '';
}

/**
 * Hjälten med kommentarer borta.
 */
function hjalteHjalten(): string
{
    return hjalteKod('components/ContainerHero.vue');
}

/*
 * Klart när: hjälten ritar brickorna ur den delade proppen.
 *
 * Talen kommer ur `containerCounts` — `{ items, todos }`, byggd i
 * App\Http\Middleware\HandleInertiaRequests::containerCounts() (issue 679) — och
 * hjälten läser den själv ur `page.props` (issue 680). Sloten `stats` och vägen
 * genom skalet är borta: sidan skickar inga tal, och hjälten frågar inte sidan
 * om dem.
 *
 * Sedan 2026-10-17 bär båda formerna talen — de försvann annars så fort
 * användaren lämnade översikten.
 */
it('ritar brickorna i hjälten ur den delade proppen', function () {
    withoutVite();

    [, $ägare, $container] = hjalteKontext();

    // Översikten svarar med den delade proppen satt.
    actingAs($ägare)->get("/containers/{$container->ulid}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Containers/Overview')
            ->where('containerCounts.items', 0)
            ->where('containerCounts.todos', 0)
        );

    $hjalte = hjalteHjalten();

    // Hjälten läser proppen själv och fyller brickorna ur den.
    expect($hjalte)->toContain('page.props.containerCounts')
        ->and($hjalte)->toMatch('#<UiStat\b[^>]*:value="counts\.items"#s')
        ->and($hjalte)->toMatch('#<UiStat\b[^>]*:value="counts\.todos"#s');

    // Brickorna ritas i båda formerna: villkoret är bara talens närvaro.
    // Sedan issue 2243 ritas raden också när menyen finns, så villkoret är
    // `counts || tabs` — men brickorna frågar fortfarande bara om `counts`.
    preg_match('#<div\b[^>]*v-if="counts[^"]*"[^>]*>#s', $hjalte, $träffar);

    $brickrad = $träffar[0] ?? '';

    expect($brickrad)->not->toBe('', 'brickorna ritas inte ur `counts`');

    expect($hjalte)->toMatch(
        '#<div\b[^>]*v-if="counts[^"]*"[^>]*>\s*<Link\b.*?<UiStat#s',
        'brickorna står inte inuti brickraden',
    );

    // Sloten `stats` finns inte längre, i någon av de tre filerna: hjälten får
    // talen ur proppen och skalet förmedlar ingenting.
    foreach ([$hjalte, hjalteKod('layouts/ContainerLayout.vue'), hjalteKod('pages/Containers/Overview.vue')] as $kod) {
        expect($kod)->not->toContain('hero-stats')
            ->and($kod)->not->toContain('name="stats"');
    }

    // Och sidan ber fortfarande om den höga formen — sedan issue 275 i sin
    // layoutkedja i stället för i mallen.
    expect(hjalteKod('pages/Containers/Overview.vue'))
        ->toContain("[ContainerLayout, { hero: 'large', container: props.container, can: props.can }]");
});

/*
 * Den låga hjälten har toningen OCH talen.
 *
 * `compact` på varje flik utom översikten (ADR-0050 § 2). Issue 284 tog bort
 * talen ur den låga formen, men då försvann de så fort användaren lämnade
 * översikten; sedan 2026-10-17 ritas de i båda. Provet fäster båda leden:
 * flikarna svarar med proppen satt, deras skal ber om den låga formen, och
 * talen står inte bakom något formvillkor.
 */
it('har toningen och talen i den låga hjälten', function () {
    withoutVite();

    [, $ägare, $container] = hjalteKontext();

    foreach ([
        'pages/Containers/Items/Index.vue' => "/containers/{$container->ulid}/items",
        'pages/Containers/History.vue' => "/containers/{$container->ulid}/history",
    ] as $sokvag => $adress) {
        actingAs($ägare)->get($adress)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('containerCounts.items', 0)
                ->where('containerCounts.todos', 0)
            );

        $vy = hjalteKod($sokvag);

        expect($vy)->toContain("[ContainerLayout, { hero: 'compact'");
    }

    // Toningen sitter i ramen sedan issue 435, och talen i hjälten: villkoret
    // nämner inte formen, och det finns ingen taltuta utanför brickraden.
    $hjalte = hjalteHjalten();
    $ramen = hjalteKod('components/HeroFrame.vue');

    expect($ramen)->toContain('bg-linear-to-r')
        ->and($hjalte)->toMatch('/v-if="counts[^"]*"/')
        ->and($hjalte)->not->toContain("hero === 'large'\"")
        ->and(substr_count($hjalte, '<UiStat'))
        ->toBe(2, 'hjälten ritar fler taltutor än brickraden');
});

/*
 * Klart när (issue 477): hjälten ritar lagringskortet efter brickorna och
 * `HeroCosts` i båda formerna, men bara i containerkontexten.
 *
 * `storageQuota.container` är `null` för en gäst med bara en grant — hon får
 * kontokontexten i `storageContext()` — och då ritas inget kort. Kortet läser
 * proppen själv ur `page.props`, som talen, så hjälten frågar ingenting själv.
 * Formen `large`/`compact` styr bara höjden, och kortet står utanför villkoret.
 */
it('ritar lagringskortet efter brickorna och HeroCosts i containerkontexten', function () {
    $hjalten = hjalteHjalten();

    expect($hjalten)->toContain("import HeroStorage from './HeroStorage.vue'")
        ->toContain('page.props.storageQuota')
        ->toMatch('#<HeroStorage\b[^>]*v-if="storageQuota\?\.container"#s')
        ->toMatch('#<HeroStorage\b[^>]*tone="on-image"#s');

    // Efter brickorna och kostnadssummeringen i sifferraden.
    expect(strpos($hjalten, '<UiStat'))->toBeLessThan(strpos($hjalten, '<HeroStorage'))
        ->and(strpos($hjalten, '<HeroCosts'))->toBeLessThan(strpos($hjalten, '<HeroStorage'));

    // Formen styr bara minimal höjd; kortet står utanför `hero`-villkoret.
    expect(substr_count($hjalten, 'hero ==='))->toBe(1);
});

/*
 * Klart när: brickorna är länkar.
 *
 * *Items* leder till containerns itemlista och *Open tasks* till fliken
 * *Tasks* — samma grepp som dashboardens brickor fick i issue 654: länken bor i
 * hjälten och inte i `UiStat`, som förblir en form. Provet fäster adresserna mot
 * ruttabellen, läser länkarna ur källkoden och kräver att varje bricka omsluts
 * av sin egen `<Link>` med fokusringen.
 */
it('länkar itembrickan till itemlistan och uppgiftsbrickan till uppgiftsfliken', function () {
    withoutVite();

    [, , $container] = hjalteKontext();

    // Adresserna är ruttnamnens egna, så en flyttad rutt fälls här och inte
    // först i webbläsaren.
    expect(route('containers.items.index', $container, false))
        ->toBe("/containers/{$container->ulid}/items")
        ->and(route('containers.tasks', $container, false))
        ->toBe("/containers/{$container->ulid}/tasks");

    $hjalte = hjalteHjalten();

    expect($hjalte)->toContain('`/containers/${container.ulid}/items`')
        // Sedan M146 (issue 2286) är uppgiftsbrickans adress räknad i skriptet:
        // `/tasks` när talet är större än 0, annars `?list=next`.
        ->and($hjalte)->toContain('`/containers/${props.container.ulid}/tasks`');

    // Varje bricka omsluts av sin egen `<Link>`, och länken bär fokusringen —
    // samma klassrad som DashboardStats.vue. Uppgiftsbrickan är inte längre
    // självstängd sedan M146 (issue 2286): den bär en underrad i sloten, så
    // taggen matchas med eller utan `/` före `>`.
    preg_match_all(
        '#<Link\b([^>]*)>\s*<UiStat\b([^>]*?)/?>#s',
        $hjalte,
        $träffar,
        PREG_SET_ORDER,
    );

    expect($träffar)->toHaveCount(2, 'brickorna omsluts inte var för sig av en <Link>');

    expect($träffar[0][1])->toContain('focus-visible:ring-2')
        ->and($träffar[0][2])->toContain(':value="counts.items"')
        ->and($träffar[0][2])->toContain('icon="item"')
        ->and($träffar[0][2])->toContain('tone="on-image"')
        ->and($träffar[1][1])->toContain('focus-visible:ring-2')
        ->and($träffar[1][2])->toContain(':value="counts.todos"')
        ->and($träffar[1][2])->toContain('icon="task"')
        ->and($träffar[1][2])->toContain('tone="on-image"');
});

/*
 * Klart när: den låga hjälten ritas på alla inställningssidor.
 *
 * Inställningarna är EN flik (ADR-0050 § 2): kolumnen till vänster byter
 * mellan de åtta sidorna utan att lämna fliken, och en hjälte som fanns på
 * `Edit.vue` men försvann på `Categories.vue` hade hoppat mitt i fliken.
 * Attributet sätts därför en gång, i skalet — `ContainerSettingsLayout`
 * skickar `hero="compact"` till `ContainerLayout` — och ingen av de åtta
 * sidorna ändras: de skickar fortfarande ingenting själva, och deras egna
 * `<h1>` står kvar under flikraden som på de andra låga flikarna.
 */
it('ritar den låga hjälten på alla inställningssidor', function () {
    withoutVite();

    [, $ägare, $container] = hjalteKontext();

    // Sedan issue 275 är attributet sidans: det står i `ContainerLayout`-ledet
    // i var och en av de åttas kedja, och `ContainerSettingsLayout`-ledet bär
    // det inte. Fram till issue 275 satte inställningslayouten `hero` när den
    // ritade `ContainerLayout`; nu ligger den innanför och rör ingen hjälte.
    expect(hjalteKod('layouts/ContainerSettingsLayout.vue'))->not->toContain('hero');

    foreach ([
        'Edit', 'Categories', 'Tags', 'Sharing',
        'CalendarFeed', 'Export', 'Trash', 'Transfers',
    ] as $sida) {
        $vy = hjalteKod("pages/Containers/{$sida}.vue");

        expect($vy)->toContain("[ContainerLayout, { hero: 'compact'");
        expect($vy)->toContain('[ContainerSettingsLayout, { container: props.container }]');
    }

    // Och ägaren når två av dem hela vägen genom servern.
    actingAs($ägare)->get("/containers/{$container->ulid}/edit")->assertOk();
    actingAs($ägare)->get("/containers/{$container->ulid}/categories")->assertOk();
});

/*
 * Klart när (issue 1023): itemvyn ritar containerns låga hjälte.
 *
 * Fram till issue 1023 skickade itemvyn ingen hjälteform, och containerns huvud
 * försvann när man öppnade ett item medan sidopanelen stod kvar — förvirrande,
 * och i strid med ADR-0050 § 2, som ritar hjälten på alla containersidor.
 * Formulären och schemasidorna skickar fortfarande ingenting; proppen har
 * `null` som förval, och för dem står namnraden över flikraden kvar.
 */
it('ritar den låga hjälten i itemvyn', function () {
    $vy = hjalteKod('pages/Containers/Items/Show.vue');

    expect($vy)->toContain("[ContainerLayout, { hero: 'compact', container: props.container }]");

    // Uppgiftens sida och redigeringen ritar den låga hjälten (issue 1158), och
    // sidorna för nytt och redigerat item gör det sedan issue 1214.
    foreach ([
        'Items/Create.vue', 'Items/Edit.vue',
        'Items/Schedules/Show.vue', 'Items/Schedules/Edit.vue',
    ] as $sida) {
        expect(hjalteKod("pages/Containers/{$sida}"))
            ->toContain("[ContainerLayout, { hero: 'compact', container: props.container }]");
    }

    $skal = hjalteKod('layouts/ContainerLayout.vue');

    expect($skal)->toContain('hero: { type: String, default: null }');

    // Namnraden står kvar som `v-else`: en sida utan hjälte ser ut som förut.
    expect($skal)->toMatch(
        '#<p v-else class="hidden[^"]*md:block">\{\{ heading \}\}</p>#s',
        'namnraden ritas inte när hjälten saknas',
    );
});

/*
 * Klart när (issue 1214): sidorna för nytt och redigerat item får hjälten och
 * talen genom servern — `containerCounts` sätts för varje rutt med en
 * `{container}`-parameter.
 */
// vakt: servern rörs inte i issue 1214; provet låser att talen redan når sidorna.
it('ger containerCounts till sidorna för nytt och redigerat item', function () {
    withoutVite();

    [, $ägare, $container] = hjalteKontext();

    $item = Item::factory()->for($container, 'container')->create();

    foreach ([
        "/containers/{$container->ulid}/items/create?parent={$item->ulid}",
        "/containers/{$container->ulid}/items/{$item->ulid}/edit",
    ] as $adress) {
        actingAs($ägare)->get($adress)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('containerCounts.items', 1)
                ->where('containerCounts.todos', 0)
            );
    }
});

/*
 * Klart när: översiktens eget huvud ritas bara under `md:`.
 *
 * Regeln är skalets egen, att namnraden ersätts av hjälten där hjälten ritas
 * (ADR-0050 § 2), och den gäller sidans huvud också: hjälten bär namnet, arten
 * och beskrivningen över brytpunkten, och en andra rad med samma text är både
 * en synlig dubblett och en skärmläsare som läser fel. Rubriken ska finnas på
 * varje bredd, och därför är hjältens namn sidans `<h1>` — under `md:` ritas
 * hjälten inte, och då står sidans eget huvud kvar oförändrat.
 */
it('ritar översiktens eget huvud bara under md', function () {
    $vy = hjalteKod('pages/Containers/Overview.vue');

    expect(hjalteTagg($vy, 'h1'))->toContain('md:hidden');

    // Listan bär art och beskrivning — de två fält hjälten upprepar — och hela
    // listan hör därför till huvudet över brytpunkten.
    expect(hjalteTagg($vy, 'dl'))->toContain('md:hidden');

    // Och rubriken bor i hjälten över `md:`: dess namn är en `<h1>`.
    expect(hjalteHjalten())->toMatch(
        '#<h1\b[^>]*>\s*\{\{ container\.name \}\}\s*</h1>#s',
        'hjältens namn är ingen <h1>',
    );
});

/*
 * Klart när: undertiteln är hela beskrivningen.
 *
 * ADR-0050 § 2: beskrivningen delas inte upp (issue 88) och kortas inte.
 * Provet går hela vägen — en beskrivning med två stycken kommer ORÖRD genom
 * servern till alla tre flikarna — och läser sedan formen: raden ritar
 * `container.description` med `whitespace-pre-line`, och ingen klass kortar
 * den (`truncate`, `line-clamp`).
 */
it('visar hela beskrivningen som undertitel', function () {
    withoutVite();

    [, $ägare, $container] = hjalteKontext();

    $beskrivning = "Mål 116 • 1984\nRenoverad 2019, ny rigg och nya segel.";

    $container->update(['description' => $beskrivning]);

    foreach ([
        "/containers/{$container->ulid}",
        "/containers/{$container->ulid}/items",
        "/containers/{$container->ulid}/history",
    ] as $adress) {
        actingAs($ägare)->get($adress)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('container.description', $beskrivning)
            );
    }

    $hjalte = hjalteHjalten();

    // Sedan M139 ritas beskrivningen av `LinkedText.vue` — texten själv är
    // orörd, och `whitespace-pre-line` står kvar på stycket.
    expect($hjalte)->toContain('<LinkedText')
        ->and($hjalte)->toContain(':text="container.description"')
        ->and($hjalte)->toContain(':links="container.item_links ?? {}"')
        ->and($hjalte)->toContain('whitespace-pre-line');

    expect($hjalte)->not->toMatch('/\btruncate\b/');
    expect($hjalte)->not->toMatch('/\bline-clamp-/');
});

/*
 * Klart när: en container utan beskrivning har ingen undertitel.
 *
 * Fältet är frivilligt (issue 88), och en tom rad vore ett påstående om att
 * något saknas — samma regel som översiktens huvud. Undertiteln ritas därför
 * ur ett närvarovillkor och inte ur ett sanningsvärde på en färdig mening.
 */
it('utelämnar undertiteln när beskrivningen saknas', function () {
    withoutVite();

    [, $ägare, $container] = hjalteKontext();

    actingAs($ägare)->get("/containers/{$container->ulid}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('container.description', null)
        );

    expect(hjalteHjalten())->toMatch(
        '#<p\b[^>]*v-if="container\.description"[^>]*>\s*<LinkedText\b[^>]*:text="container\.description"#s',
        'undertiteln ritas utan att fråga om beskrivningen finns',
    );
});

/*
 * Klart när: `bg-shell/70` är ersatt av en toning, och bilden syns till höger.
 *
 * ADR-0057 § 6 vill ha en toning från `--color-shell` till genomskinligt,
 * vänster till höger, med texten på den täta delen — i stället för den jämna
 * mörkläggningen. Utan bild ritar `ContainerCover` den neutrala ytan ur
 * [[ADR-0047 Containerns bild]] § Beslut som förut; toningen läggs över samma
 * lager, så hjälten har en form och inte två.
 */
it('ersätter mörkläggningen med en toning och behåller den neutrala ytan', function () {
    $hjalte = hjalteHjalten();
    $ramen = hjalteKod('components/HeroFrame.vue');

    expect($hjalte)->not->toContain('bg-shell/70');

    // Toningen bor i ramen sedan issue 435 · [[ADR-0090 Dashboardens hjälte]]
    // § 1: containerns hjälte och dashboardens delar samma lager.
    expect($ramen)->toContain('bg-linear-to-r')
        ->and($ramen)->toContain('from-shell')
        ->and($ramen)->toContain('via-shell/90')
        ->and($ramen)->toContain('to-transparent');

    // Texten står i den täta delen: toningen håller full täthet en bit in, och
    // spalten är kapad så att den aldrig växer in i den glesa delen.
    expect($ramen)->toContain('from-20%')
        ->and($ramen)->toContain('via-30%')
        ->and($hjalte)->toContain('max-w-lg');

    // Bilden — eller den neutrala ytan — ritas utan villkor under toningen.
    // Hjälten skickar containerns bild, ikon och färg till ramen, som skickar
    // dem vidare till `ContainerCover`.
    expect(hjalteTagg($hjalte, 'HeroFrame'))->toContain(':cover="container.cover"')
        ->and(hjalteTagg($hjalte, 'HeroFrame'))->toContain(':icon="container.icon"')
        ->and(hjalteTagg($hjalte, 'HeroFrame'))->toContain(':color="container.icon_color"')
        ->and(hjalteTagg($hjalte, 'HeroFrame'))->toContain('variant="medium"');

    expect(hjalteTagg($ramen, 'ContainerCover'))->toContain(':cover="cover"')
        ->and(hjalteTagg($ramen, 'ContainerCover'))->toContain(':icon="icon"')
        ->and(hjalteTagg($ramen, 'ContainerCover'))->toContain(':color="color"')
        ->and(hjalteTagg($ramen, 'ContainerCover'))->toContain(':variant="variant"');

    expect($ramen)->not->toMatch('#<ContainerCover\b[^>]*v-if#s');
});

/*
 * Klart när: under `md:` är markupen oförändrad.
 *
 * Hjälten ritas bara över brytpunkten. Under den bär skalets mörka topprad
 * containerns bild och namn, och den teleporteras in i skalet precis som förut.
 * Provet fäster båda leden i layouten.
 */
it('lämnar markupen under md orörd', function () {
    $skal = hjalteKod('layouts/ContainerLayout.vue');

    expect($skal)->toMatch('#<ContainerHero\b[^>]*class="(?=[^"]*\bhidden\b)(?=[^"]*\bmd:block\b)(?=[^"]*\bmd:mb-4\b)[^"]*"#s')
        ->and($skal)->toContain('<Teleport defer to="#shell-topbar">')
        ->and($skal)->toContain('md:hidden');
});

/*
 * Klart när: hjälten bär inga handlingar ([[ADR-0050 Desktopdesignen]],
 * uppföljning 2026-10-17 § 3).
 *
 * *Edit container* och menyknappen med *Byt bild* är borttagna: båda ledde
 * till val som flikradens *Settings* redan bär, och där står också bildbytet.
 * Hjälten läser därför ingen `can`-flagga, och skalet skickar ingen. Vägen
 * till inställningssidan står kvar för den som får ändra.
 */
it('ritar ingen redigeringsknapp eller meny i hjälten', function () {
    withoutVite();

    [, $ägare, $container] = hjalteKontext();

    $hjalte = hjalteHjalten();

    expect($hjalte)->not->toContain('/edit`');
    expect($hjalte)->not->toContain("t('container.hero.edit')");
    expect($hjalte)->not->toContain('<details');
    expect($hjalte)->not->toContain('ContainerCoverSheet');
    expect($hjalte)->not->toContain('props.can');

    expect(hjalteTagg(hjalteKod('layouts/ContainerLayout.vue'), 'ContainerHero'))
        ->not->toContain(':can=');

    expect(trans('ui.container.hero.edit', [], 'en'))->toBe('ui.container.hero.edit');

    actingAs($ägare)->get("/containers/{$container->ulid}/edit")->assertOk();
});

/*
 * Klart när: itemlistan och historiken bär `can.update`.
 *
 * De två flikarna skickade inte flaggan förut (den kom med pennan i skalets
 * topprad, och bara översikten och inställningssidan bar den). Hjälten ritar
 * *Redigera container* på varje sida som visar den, så kontrollerna lägger
 * flaggan bredvid resursen — samma policyfråga som
 * `ContainerController::show()` ställer.
 */
it('bär can.update i itemlistan och historiken', function () {
    withoutVite();

    [, $ägare, $container] = hjalteKontext();
    $läsare = hjalteLasare($container);

    foreach ([
        "/containers/{$container->ulid}/items",
        "/containers/{$container->ulid}/history",
    ] as $adress) {
        actingAs($ägare)->get($adress)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('can.update', true));

        actingAs($läsare)->get($adress)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('can.update', false));
    }
});

/*
 * Klart när (issue 317): hjälten och toppraden ritar containerns ikon när
 * bilden saknas.
 *
 * Båda läser sidproppen `container` (App\Http\Resources\ContainerResource,
 * issue 314) och skickar `icon` och `icon_color` vidare till `ContainerCover`,
 * som väljer bild, ikon eller låda ([[ADR-0064 Containerns ikon]] § 5).
 */
it('skickar containerns ikon till hjälten och toppraden', function () {
    withoutVite();

    [, $ägare, $container] = hjalteKontext();

    $container->update(['icon' => 'anchor', 'icon_color' => 'teal']);

    actingAs($ägare)->get("/containers/{$container->ulid}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('container.icon', 'anchor')
            ->where('container.icon_color', 'teal')
        );

    // Hjälten ritar bilden genom `HeroFrame` sedan issue 435, och ramen
    // skickar ikonen och färgen vidare till `ContainerCover`.
    expect(hjalteTagg(hjalteKod('components/ContainerHero.vue'), 'HeroFrame'))
        ->toContain(':icon="container.icon"')
        ->and(hjalteTagg(hjalteKod('components/ContainerHero.vue'), 'HeroFrame'))
        ->toContain(':color="container.icon_color"');

    expect(hjalteTagg(hjalteKod('components/HeroFrame.vue'), 'ContainerCover'))
        ->toContain(':icon="icon"')
        ->and(hjalteTagg(hjalteKod('components/HeroFrame.vue'), 'ContainerCover'))
        ->toContain(':color="color"');

    expect(hjalteTagg(hjalteKod('layouts/ContainerLayout.vue'), 'ContainerCover'))
        ->toContain(':icon="container.icon"')
        ->and(hjalteTagg(hjalteKod('layouts/ContainerLayout.vue'), 'ContainerCover'))
        ->toContain(':color="container.icon_color"');
});

/*
 * Klart när: under `md:` når var och en inställningssidan.
 *
 * Hjälten ritas inte under brytpunkten (ADR-0050 § 2), och toppraden från issue
 * 151 bär bara namn, bild och tillbakaknapp — flikraden var alltså den enda
 * vägen till inställningarna, och den slutade bära dem i issue 170. Skalet
 * ritar därför raden *Inställningar* direkt efter flikraden, för var och en:
 * också den som får ändra, för på en telefon är raden den enda vägen dit.
 * Adressen är inställningssidans egen rutt, och den är `view`-grindad — provet
 * går hela vägen dit som läsare.
 */
it('låter var och en nå inställningssidan under md', function () {
    withoutVite();

    [, , $container] = hjalteKontext();
    $läsare = hjalteLasare($container);

    actingAs($läsare)->get("/containers/{$container->ulid}/edit")->assertOk();

    $skal = hjalteKod('layouts/ContainerLayout.vue');

    preg_match('#<UiTabs\b[^>]*/>\s*(<Link\b.*?</Link>)#s', $skal, $träffar);

    $länk = $träffar[1] ?? '';

    expect($länk)->toContain('`/containers/${container.ulid}/edit`')
        ->and($länk)->toContain('md:hidden')
        ->and($länk)->toContain('min-h-11')
        ->and($länk)->toContain("t('container.nav.settings')");

    // Raden ligger efter flikraden och utanför den — flikraden är fortfarande
    // *Översikt · Items · Historik* (FlikradTest) — och den bär ingen flagga:
    // den ritas för var och en.
    expect($länk)->not->toContain('v-if');
});

/*
 * Klart när (issue 2198 · [[ADR-0121 Sökningens omfång och filter]] § 8):
 * hjälten har *Search in this container*, och länken öppnar `/search` med
 * containern vald.
 *
 * Att sidans fält får fokus prövas i SokfilterkolumnTest — det är sidans
 * fält och inte hjältens. Här prövas länken: adressen, ordet ur lang/ och
 * träffytan på 44 px, samma regel som GenomgangTest vaktar för varje
 * klickbar yta.
 */
it('länkar till sökningen med containern vald', function () {
    $hjalte = hjalteHjalten();
    $meny = hjalteKod('components/ContainerHeroNav.vue');

    // Sedan issue 2243 står förstoringsglaset i hjältens meny och inte i
    // textspalten: hjälten förmedlar adressen som `search-href`, och menyen
    // ritar länken.
    expect($hjalte)->toContain(':search-href="`/search?container[]=${container.ulid}`"')
        ->and($hjalte)->not->toContain("t('container.search_in_container')");

    preg_match_all('#<Link\b(?:"[^"]*"|\'[^\']*\'|[^>"\'])*?>#s', $meny, $träffar);

    $sok = array_values(array_filter(
        $träffar[0],
        static fn (string $tagg): bool => str_contains($tagg, 'searchHref'),
    ));

    expect($sok)->toHaveCount(1, 'hjältens meny saknar sök-länken');
    expect($sok[0])->toContain('min-h-11')
        ->and($sok[0])->toContain(":aria-label=\"t('container.search_in_container')\"");

    $en = require lang_path('en/ui.php');

    expect($en['container']['search_in_container'] ?? null)->toBe('Search in this container');
});
