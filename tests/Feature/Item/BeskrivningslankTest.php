<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\withoutVite;

/*
 * M134 · issue 649 — länkar till items i itemets beskrivning, se
 * [[ADR-0120 Länkar mellan items i fler fält]] § 1–6,
 * resources/js/components/ItemForm.vue,
 * resources/js/pages/Containers/Items/Show.vue,
 * resources/js/components/ItemRow.vue, resources/js/pages/Search.vue,
 * app/Http/Resources/ItemResource.php och
 * resources/views/export/binder/item.blade.php.
 *
 * **Det som går att pröva på serversidan är kartan och propsen.** Sviten har
 * ingen webbläsare: att `[[` öppnar listan prövas som källkod (UiTextarea bär
 * listan sedan issue 2188), att sidan ritar länken prövas som källkod, och
 * delningen körs i node. Klart när-punkterna är filens indelning.
 *
 * Hjälparna har prefixet `beskrivningslank` — Pest lägger alla testfiler i
 * samma namnrymd när hela sviten körs.
 */

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Ett konto med en ägare, en container ägd av kontot och API-huvudena.
 *
 * @return array{0: Account, 1: User, 2: Container, 3: array<string, string>}
 */
function beskrivningslankKontext(): array
{
    [$konto, $anvandare, $headers] = kontoMedMedlem();
    $container = Container::factory()->for($konto, 'account')->create();

    return [$konto, $anvandare, $container, $headers];
}

/**
 * @param  array<string, mixed>  $attribut
 */
function beskrivningslankItem(Container $container, string $namn, ?User $skapare = null, array $attribut = []): Item
{
    return Item::factory()->for($container, 'container')->create([
        'name' => $namn,
        'created_by_user_id' => $skapare !== null ? $skapare->id : User::factory()->create()->id,
        'created_by_account_id' => $container->account_id,
        ...$attribut,
    ]);
}

/** Källkoden med kommentarer borta. */
function beskrivningslankKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/** Kör ett uttryck mot itemLinks.js i node. */
function beskrivningslankNode(string $skript): string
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
 * Klart när: `[[` i beskrivningen öppnar listan, både när ett item skapas
 * och när det redigeras.
 *
 * Fältet säger bara till UiTextarea; listan, sökordet, tangentbordet och
 * infogningen ägs av `useItemLinkInput` sedan issue 2188. Create.vue och
 * Edit.vue ritar samma ItemForm, så det ena fältet gäller båda vägarna.
 */
it('ger [[-listan till beskrivningen när ett item skapas och redigeras', function () {
    $formular = beskrivningslankKod('components/ItemForm.vue');

    expect($formular)->toContain('id="description"')
        ->toContain('v-model="form.description"')
        // Beskrivningen sätter prop. Sedan M147 · issue 686 bär
        // skapandeformulärets anteckningsfält den också
        // ([[ADR-0068 Itemets sida och skapandet]] § Tillägg 2026-12-10) —
        // samma fält, samma lista, och raden under som säger skillnaden.
        ->toContain('item-links')
        ->and(substr_count($formular, 'item-links'))->toBe(2)
        ->and($formular)->toContain('item.notes.markdown_supported');

    // Omslaget som bär listan finns sedan issue 2188 (utanför den här
    // rutan); fältet behöver inte bygga den igen.
    $inmatning = beskrivningslankKod('components/UiTextarea.vue');

    expect($inmatning)->toContain('itemLinks: { type: Boolean, default: false }')
        ->toContain('enabled: () => props.itemLinks')
        ->toContain('<ItemLinkSuggestions');

    expect(beskrivningslankKod('pages/Containers/Items/Create.vue'))->toContain('<ItemForm');
    expect(beskrivningslankKod('pages/Containers/Items/Edit.vue'))->toContain('<ItemForm');
});

/*
 * Klart när: itemets sida ritar beskrivningen med LinkedText, i sin helhet,
 * utan `v-html`, och `item_links` följer med ur ItemResource (ADR-0120 § 4).
 */
it('ritar beskrivningen med LinkedText på itemets sida', function () {
    $vy = beskrivningslankKod('pages/Containers/Items/Show.vue');

    expect($vy)->toContain("import LinkedText from '../../../components/LinkedText.vue'")
        ->toContain('<LinkedText')
        ->toContain(':text="item.description"')
        ->toContain(':links="item.item_links')
        // Styckets radbrytningar står kvar, som förut.
        ->toContain('whitespace-pre-line')
        ->and($vy)->not->toContain('v-html');
});

/*
 * Klart när: itemlistan visar bara länktexten, aldrig `[Motorn](item:…)`.
 * Raden kortar texten och ritar den inte i sin helhet, så kartan behövs
 * inte (ADR-0120 § 5).
 */
it('visar bara länktexten i itemlistan', function () {
    $raden = beskrivningslankKod('components/ItemRow.vue');

    expect($raden)->toContain("import { plainItemLinkText } from './itemLinks.js'")
        ->toContain('plainItemLinkText(props.item.description)')
        // Raden visar det kortade värdet och aldrig den rå texten.
        ->and($raden)->not->toContain('{{ props.item.description }}');

    $ut = beskrivningslankNode('console.log(JSON.stringify(m.plainItemLinkText('
        .json_encode('Se [Motorn](item:01JABCDEFGHJKLMNPQRSTUVWXY) nu.').')));');

    expect(json_decode($ut, true))->toBe('Se Motorn nu.');
});

/*
 * Klart när: sökträffarna visar bara länktexten, aldrig `(item:`.
 *
 * Sökträffen ritar i dag namn, container och art — ingen beskrivning alls.
 * Då finns ingen rå länk att korta, och vyn ska inte börja rita en.
 */
// vakt: Search.vue ritar ingen beskrivning i dag; provet låser att den inte börjar rita en rå länk.
it('visar ingen rå beskrivning i sökträffen', function () {
    $sok = beskrivningslankKod('pages/Search.vue');

    expect($sok)->not->toContain('result.description');
});

/*
 * Klart när: `item_links` följer med beskrivningen ur ItemResource. Kartan
 * bär bara de items läsaren får öppna — ett item utan åtkomst och ett
 * raderat item saknas — och beskrivningen är fortfarande orörd text
 * (ADR-0120 § 4 och 6).
 */
it('bär item_links för beskrivningen ur ItemResource och lämnar texten orörd', function () {
    [, $anvandare, $container, $headers] = beskrivningslankKontext();

    $motorn = beskrivningslankItem($container, 'Motorn', $anvandare);

    $raderad = beskrivningslankItem($container, 'Slängd', $anvandare);
    $raderad->delete();

    // Ett item i en container användaren inte når.
    [$annatKonto] = kontoMedMedlem();
    $annanContainer = Container::factory()->for($annatKonto, 'account')->create();
    $hemlig = beskrivningslankItem($annanContainer, 'Hemlig');

    $text = "Se [Motorn](item:{$motorn->ulid}), [Slängd](item:{$raderad->ulid}) och [Hemlig](item:{$hemlig->ulid}).";
    $item = beskrivningslankItem($container, 'Båten', $anvandare, ['description' => $text]);
    $adress = "/containers/{$container->ulid}/items/{$motorn->ulid}";

    // API:et returnerar rå text — ingen Markdown och ingen HTML.
    getJson(
        "/api/containers/{$container->ulid}/items/{$item->ulid}",
        $headers,
    )
        ->assertOk()
        ->assertJsonPath('data.description', $text)
        ->assertJsonPath('data.item_links', [$motorn->ulid => $adress]);

    // Itemets vy får samma karta i sin prop.
    withoutVite();

    actingAs($anvandare)
        ->get("/containers/{$container->ulid}/items/{$item->ulid}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Containers/Items/Show')
            ->where('item.description', $text)
            ->where('item.item_links', [$motorn->ulid => $adress])
        );
});

/*
 * Klart när: en länk till ett item läsaren inte får öppna ritas struken,
 * utan `href` och utan något om målet utöver länktexten — både för ett item
 * utan åtkomst och för ett raderat item.
 *
 * Kartan ovan visar att servern utelämnar båda. Här prövas ritningen:
 * segmentet blir `missing` utan `href`, och LinkedText.vue ritar det som
 * `<del>`.
 */
// vakt: delningen och <del>-ritningen kom med #2188; provet låser dem för beskrivningen.
it('ritar en länk till ett otillgängligt eller raderat item som struken text', function () {
    $hemlig = '01JABCDEFGHJKLMNPQRSTUVWXY';
    $slangd = '01JABCDEFGHJKLMNPQRSTUVWXZ';
    $text = json_encode("Se [Hemlig](item:{$hemlig}) och [Slängd](item:{$slangd}).");

    $ut = beskrivningslankNode('console.log(JSON.stringify(m.splitLinkedText('
        ."{$text}, {}, 'https://mimers.test')));");

    expect(json_decode($ut, true))->toBe([
        ['kind' => 'text', 'text' => 'Se '],
        ['kind' => 'missing', 'text' => 'Hemlig'],
        ['kind' => 'text', 'text' => ' och '],
        ['kind' => 'missing', 'text' => 'Slängd'],
        ['kind' => 'text', 'text' => '.'],
    ]);

    $lankad = beskrivningslankKod('components/LinkedText.vue');

    expect($lankad)->toContain("segment.kind === 'missing'")
        ->toContain('<del')
        ->and($lankad)->not->toContain('v-html');
});

/*
 * Klart när: en sida med många rader förladdar alla länkar, så att antalet
 * frågor inte växer med antalet rader (ADR-0120 § 4).
 *
 * **Varje rad länkar till ett eget mål i en egen container.** Memon i
 * `ResolveItemLinks` minns prövade ULID:er under begäran, så en gemensam
 * mål-ULID hade gett ett konstant frågeantal också utan `preload()` — provet
 * hade då varit grönt av fel skäl. Med ett eget mål per rad kostar varje rad
 * ett eget uppslag, och bara förladdningen håller frågeantalet nere.
 */
it('förladdar beskrivningens länkar i en lista med ett konstant antal frågor', function () {
    [, $anvandare, $container, $headers] = beskrivningslankKontext();

    /**
     * Skapar en rad per namn, med ett eget målitem i en egen container.
     *
     * @param  list<string>  $namn
     * @return array<string, Item> radens namn → målitemet
     */
    $skapa = function (array $namn) use ($container, $anvandare): array {
        $mal = [];

        foreach ($namn as $ett) {
            $malContainer = Container::factory()->for($container->account, 'account')->create();
            $mal[$ett] = beskrivningslankItem($malContainer, "Mål {$ett}", $anvandare);

            beskrivningslankItem($container, $ett, $anvandare, [
                'description' => "Se [Mål {$ett}](item:{$mal[$ett]->ulid}).",
            ]);
        }

        return $mal;
    };

    $forstaMal = $skapa(['Alfa', 'Beta', 'Gamma']);

    // Värm guarden, och glöm scoped-memon mellan mätningarna så jämförelsen
    // mäter frågekostnaden och inte memon (samma grepp som ItemSokTest).
    // Tiden är fryst runt mätningen, så UpdateLastActiveAt skriver
    // deterministiskt.
    Carbon::setTestNow(now());

    getJson("/api/containers/{$container->ulid}/items", $headers)->assertOk();
    app()->forgetScopedInstances();

    $fragor = 0;
    DB::listen(function () use (&$fragor): void {
        $fragor++;
    });

    $forsta = getJson("/api/containers/{$container->ulid}/items", $headers)->assertOk();
    expect($forsta->json('data'))->toHaveCount(3);

    // Kartan är faktiskt förladdad och bär varje rads egen länk; annars mätte
    // jämförelsen en väg som aldrig gjorde ett uppslag.
    $kartor = collect($forsta->json('data'))->pluck('item_links', 'name');

    foreach ($forstaMal as $namn => $mal) {
        expect($kartor[$namn])->toHaveKey($mal->ulid);
    }

    $medTre = $fragor;

    $skapa(['Delta', 'Epsilon', 'Zeta', 'Eta', 'Theta']);
    app()->forgetScopedInstances();

    $fragor = 0;
    $andra = getJson("/api/containers/{$container->ulid}/items", $headers)->assertOk();
    expect($andra->json('data'))->toHaveCount(8);

    expect($fragor)->toBe($medTre);
});

/*
 * Klart när: hjälpartikeln nämner beskrivningen bland fälten där `[[`
 * fungerar (ADR-0120 § 3).
 */
it('nämner beskrivningen i hjälpartikeln om länkar', function () {
    $artikel = File::get(lang_path('en/help/articles/how-do-i-link-to-another-item-in-a-note.md'));

    expect($artikel)->toContain("in an item's description")
        ->toContain('custom field of type text')
        ->toContain('`[[`');
});
