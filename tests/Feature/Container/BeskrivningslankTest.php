<?php

use App\Actions\Container\ListShellContainers;
use App\Models\Account;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\withoutVite;

/*
 * M139 · Länkar i containerns beskrivning, se
 * [[ADR-0120 Länkar mellan items i fler fält]] § Tillägg 2026-12-09,
 * app/Http/Resources/ContainerResource.php,
 * resources/js/pages/Containers/Create.vue,
 * resources/js/pages/Containers/Edit.vue,
 * resources/js/pages/Containers/Overview.vue,
 * resources/js/components/ContainerHero.vue och
 * resources/views/export/binder/cover.blade.php.
 *
 * **Det som går att pröva på serversidan är kartan och propsen.** Sviten har
 * ingen webbläsare: att `[[` öppnar listan prövas som källkod (`UiTextarea`
 * bär listan sedan issue 2188), att hjälten och översikten ritar länken prövas
 * som källkod, och delningen körs i node. Klart när-punkterna är filens
 * indelning.
 *
 * Hjälparna har prefixet `containerlank` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs, och Item/BeskrivningslankTest.php äger redan
 * `beskrivningslank*`.
 */

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Ett konto med en ägare, en container ägd av kontot och API-huvudena.
 *
 * @return array{0: Account, 1: User, 2: Container, 3: array<string, string>}
 */
function containerlankKontext(): array
{
    [$konto, $anvandare, $headers] = kontoMedMedlem();
    $container = Container::factory()->for($konto, 'account')->create();

    return [$konto, $anvandare, $container, $headers];
}

/**
 * Ett item i containern med ett bestämt namn.
 *
 * @param  array<string, mixed>  $attribut
 */
function containerlankItem(Container $container, string $namn, array $attribut = []): Item
{
    return Item::factory()->for($container, 'container')->create([
        'name' => $namn,
        'created_by_user_id' => User::factory()->create()->id,
        'created_by_account_id' => $container->account_id,
        ...$attribut,
    ]);
}

/** Källkoden med kommentarer borta. */
function containerlankKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/** Kör ett uttryck mot itemLinks.js i node. */
function containerlankNode(string $skript): string
{
    $kod = implode("\n", [
        "const { pathToFileURL } = await import('node:url');",
        'const m = await import(pathToFileURL('
            .json_encode(resource_path('js/components/itemLinks.js'), JSON_UNESCAPED_SLASHES).').href);',
        $skript,
    ]);

    $rader = [];
    $status = 0;

    exec('node --input-type=module -e '.escapeshellarg($kod).' 2>&1', $rader, $status);

    expect($status)->toBe(0, implode("\n", $rader));

    return implode("\n", $rader);
}

/*
 * Klart när: `[[` i containerns beskrivning öppnar listan, både när
 * containern skapas och när den redigeras.
 *
 * Fältet säger bara till UiTextarea; listan, sökordet, tangentbordet och
 * infogningen ägs av `useItemLinkInput` sedan issue 2188. Fältets id, namn och
 * felruta står kvar, så formuläret beter sig som förut.
 */
it('ger [[-listan till beskrivningen när containern skapas och redigeras', function () {
    foreach (['Create', 'Edit'] as $sida) {
        $vy = containerlankKod("pages/Containers/{$sida}.vue");

        expect($vy)->toContain("import UiTextarea from '../../components/UiTextarea.vue'")
            ->toContain('id="description"')
            ->toContain('name="description"')
            ->toContain('v-model="form.description"')
            ->toContain(':described-by="describedBy"')
            ->toContain('item-links');

        // Ett enda fält sätter prop: beskrivningen är formulärets enda
        // textruta, och ingen hjälprad om `[[` står under den (ADR-0120 § 3).
        expect(substr_count($vy, 'item-links'))->toBe(1)
            ->and($vy)->not->toContain('<textarea');
    }
});

/*
 * Klart när: hjälten och översikten ritar länken med `LinkedText.vue`, utan
 * `v-html`, och `whitespace-pre-line` står kvar (ADR-0120 § 4).
 */
it('ritar beskrivningen med LinkedText i hjälten och översikten', function () {
    foreach (['components/ContainerHero.vue', 'pages/Containers/Overview.vue'] as $fil) {
        $vy = containerlankKod($fil);

        expect($vy)->toContain('import LinkedText from')
            ->toContain('<LinkedText')
            ->toContain(':text="container.description"')
            ->toContain(':links="container.item_links ?? {}"')
            // Styckets radbrytningar står kvar, som förut.
            ->toContain('whitespace-pre-line')
            ->and($vy)->not->toContain('v-html');
    }

    // Formulären infogar länken som text; ingen av de fyra filerna ritar HTML.
    foreach ([
        'pages/Containers/Create.vue',
        'pages/Containers/Edit.vue',
    ] as $fil) {
        expect(containerlankKod($fil))->not->toContain('v-html');
    }
});

/*
 * Klart när: en länk till ett item läsaren får öppna ritas som en länk i
 * samma flik, och en länk till ett item hon inte får öppna — eller till ett
 * raderat item — ritas struken, utan `href` och utan något om målet utöver
 * länktexten (ADR-0120 § 4, ADR-0117 § 3).
 *
 * Servern utelämnar båda från kartan; delningen och `<del>`-ritningen ägs av
 * `LinkedText.vue` och prövas här på containerns text. En ULID som saknas i
 * kartan blir segmentet `missing`, som ritas utan adress.
 */
it('ritar en länk till ett otillgängligt eller raderat item som struken text', function () {
    $hemlig = '01JABCDEFGHJKLMNPQRSTUVWXY';
    $slangd = '01JABCDEFGHJKLMNPQRSTUVWXZ';
    $text = json_encode("Se [Hemlig](item:{$hemlig}) och [Slängd](item:{$slangd}).");

    $ut = containerlankNode('console.log(JSON.stringify(m.splitLinkedText('
        ."{$text}, {}, 'https://mimers.test')));");

    expect(json_decode($ut, true))->toBe([
        ['kind' => 'text', 'text' => 'Se '],
        ['kind' => 'missing', 'text' => 'Hemlig'],
        ['kind' => 'text', 'text' => ' och '],
        ['kind' => 'missing', 'text' => 'Slängd'],
        ['kind' => 'text', 'text' => '.'],
    ]);

    $lankad = containerlankKod('components/LinkedText.vue');

    expect($lankad)->toContain("segment.kind === 'missing'")
        ->toContain('<del')
        ->and($lankad)->not->toContain('v-html');
});

/*
 * Klart när: `item_links` följer med containern där beskrivningen ritas, och
 * kartan bär bara de items läsaren får öppna (ADR-0120 § 4).
 *
 * Ägaren når motorn och det hemliga itemet men inte det raderade. Gästen har
 * en grant på motorn och ingenting annat: hennes karta bär motorn, och varken
 * det hemliga eller det raderade itemets ULID finns med. Beskrivningen själv
 * är orörd text — API:et returnerar den ordagrant (ADR-0120 § 6).
 */
it('bär item_links för beskrivningen och lämnar texten orörd', function () {
    [, $agare, $container, $headers] = containerlankKontext();

    $motorn = containerlankItem($container, 'Motorn');
    $hemlig = containerlankItem($container, 'Hemlig');
    $raderad = containerlankItem($container, 'Slängd');
    $raderad->delete();

    $text = "Se [Motorn](item:{$motorn->ulid}), [Hemlig](item:{$hemlig->ulid}) och [Slängd](item:{$raderad->ulid}).";
    $container->update(['description' => $text]);

    $motornsAdress = "/containers/{$container->ulid}/items/{$motorn->ulid}";
    $hemligsAdress = "/containers/{$container->ulid}/items/{$hemlig->ulid}";

    // API:et returnerar rå text — ingen Markdown och ingen HTML.
    getJson("/api/containers/{$container->ulid}", $headers)
        ->assertOk()
        ->assertJsonPath('data.description', $text)
        ->assertJsonPath('data.item_links', [
            $motorn->ulid => $motornsAdress,
            $hemlig->ulid => $hemligsAdress,
        ]);

    // Översiktens prop bär samma karta och samma orörda text.
    withoutVite();

    actingAs($agare)
        ->get("/containers/{$container->ulid}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Containers/Overview')
            ->where('container.description', $text)
            ->where('container.item_links', [
                $motorn->ulid => $motornsAdress,
                $hemlig->ulid => $hemligsAdress,
            ])
        );

    // En gäst med grant bara på motorn får bara motorn i kartan.
    $gast = User::factory()->create();

    ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'item_id' => $motorn->id,
        'grantee_type' => 'user',
        'grantee_id' => $gast->id,
        'level' => 'read',
        'kind' => 'guest',
        'granted_by_user_id' => User::factory()->create()->id,
    ]);

    actingAs($gast)
        ->get("/containers/{$container->ulid}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('container.item_links', [$motorn->ulid => $motornsAdress])
        );
});

/*
 * Klart när: skalets containerlista räknar ingen karta — antalet frågor växer
 * inte med antalet containrar (ADR-0120 § 4).
 *
 * `/containers` bygger varje rad ur `ContainerResource`, men rutten har ingen
 * `{container}`-parameter, så listan får aldrig kartan. Provet mäter sidan med
 * fem containrar som har en länk i beskrivningen och med samma fem utan en
 * länk: ett uppslag per rad hade synts som en skillnad. Listan får heller
 * ingen `item_links`-nyckel — en rad utan beskrivning ska inte bära en karta.
 */
it('räknar ingen karta i containerlistan', function () {
    [$konto, $agare, $malContainer] = containerlankKontext();

    $mal = containerlankItem($malContainer, 'Mål');

    foreach (range(1, 5) as $i) {
        Container::factory()->for($konto, 'account')->create([
            'name' => "Container {$i}",
            'description' => "Se [Mål](item:{$mal->ulid}).",
        ]);
    }

    withoutVite();

    actingAs($agare);

    Carbon::setTestNow(now());

    // Ett omätt anrop värmer guarder och kontocachen, och glömmer den
    // `scoped`-bundna memon mellan mätningarna.
    get('/containers')->assertOk();
    app()->forgetScopedInstances();

    $fragor = 0;

    DB::listen(function () use (&$fragor): void {
        $fragor++;
    });

    $medLankar = get('/containers')->assertOk();
    $lankAntal = $fragor;

    $rader = $medLankar->inertiaProps('containers');

    // Mål-containern och de fem med en länk.
    expect($rader)->toHaveCount(6);

    // Ingen rad bär en karta, och beskrivningen ritas inte i listan.
    foreach ($rader as $rad) {
        expect($rad)->not->toHaveKey('item_links');
    }

    // Samma sex containrar, nu utan en länk i beskrivningen: ett uppslag per
    // rad hade gjort den andra mätningen billigare.
    Container::query()
        ->whereIn('ulid', array_column($rader, 'ulid'))
        ->update(['description' => 'Utan länk.']);

    app()->forgetScopedInstances();

    $fragor = 0;
    $utanLankar = get('/containers')->assertOk();

    expect($fragor)->toBe($lankAntal, 'containerlistan ställer fler frågor när beskrivningen länkar');

    foreach ($utanLankar->inertiaProps('containers') as $rad) {
        expect($rad)->not->toHaveKey('item_links');
    }

    // Skalets egen lista räknar inte heller någon karta: den bygger sina rader
    // själv och rör aldrig resursen.
    Carbon::setTestNow(now());
    app(ListShellContainers::class)->handle($agare);

    $fragor = 0;
    app(ListShellContainers::class)->handle($agare);
    $skalAntal = $fragor;

    foreach (range(7, 26) as $i) {
        Container::factory()->for($konto, 'account')->create(['name' => "Skal {$i}"]);
    }

    $fragor = 0;
    app(ListShellContainers::class)->handle($agare);

    expect($fragor)->toBe($skalAntal, 'skalets lista ställer fler frågor när den växer');
});

/*
 * Klart när: hjälpartikeln nämner containerns beskrivning bland fälten där
 * `[[` fungerar (ADR-0120 § 3).
 */
it('nämner containerns beskrivning i hjälpartikeln om länkar', function () {
    $artikel = File::get(lang_path('en/help/articles/how-do-i-link-to-another-item-in-a-note.md'));

    expect($artikel)->toContain("a container's description")
        ->toContain('`[[`');
});
