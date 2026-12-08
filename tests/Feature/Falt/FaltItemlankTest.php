<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemField;
use App\Models\ItemFieldValue;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\withoutVite;

/*
 * M134 · issue 648 — länkar till items i egna textfält, se
 * [[ADR-0120 Länkar mellan items i fler fält]] § 1–6,
 * resources/js/components/fields/FieldValueField.vue,
 * resources/js/components/fields/fieldPresentation.js,
 * resources/js/components/ItemFieldGrid.vue,
 * resources/js/components/ItemPreview.vue,
 * app/Http/Resources/ItemResource.php och
 * app/Http/Controllers/ItemPreviewController.php.
 *
 * **Det som går att pröva på serversidan är kartan och propsen.** Sviten har
 * ingen webbläsare: att `[[` öppnar listan prövas som källkod (UiInput bär
 * listan sedan issue 2188), att rutan ritar länken prövas som källkod och
 * delningen körs i node. Klart när-punkterna är filens indelning.
 *
 * Hjälparna har prefixet `faltItemlank` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Ett konto med en ägare, en container ägd av kontot och API-huvudena.
 *
 * @return array{0: Account, 1: User, 2: Container, 3: array<string, string>}
 */
function faltItemlankKontext(): array
{
    [$konto, $anvandare, $headers] = kontoMedMedlem();
    $container = Container::factory()->for($konto, 'account')->create();

    return [$konto, $anvandare, $container, $headers];
}

function faltItemlankItem(Container $container, string $namn, ?User $skapare = null): Item
{
    return Item::factory()->for($container, 'container')->create([
        'name' => $namn,
        'created_by_user_id' => $skapare !== null ? $skapare->id : User::factory()->create()->id,
        'created_by_account_id' => $container->account_id,
    ]);
}

function faltItemlankFalt(Container $container, string $label, string $type = 'text', int $position = 1): ItemField
{
    return ItemField::factory()->for($container, 'container')->create([
        'label' => $label,
        'type' => $type,
        'position' => $position,
    ]);
}

/**
 * Ett värde skrivet direkt på raden, som FaltGrassnittTest gör.
 */
function faltItemlankVarde(ItemField $falt, Item $item, string $value): ItemFieldValue
{
    return ItemFieldValue::factory()->create([
        'item_id' => $item->id,
        'item_field_id' => $falt->id,
        'billed_account_id' => $item->container->account_id,
        'value_text' => $value,
    ]);
}

/** Källkoden med kommentarer borta. */
function faltItemlankKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/** Kör ett uttryck mot fieldPresentation.js i node. */
function faltItemlankNode(string $skript): string
{
    $kod = implode("\n", [
        "const { pathToFileURL } = await import('node:url');",
        'const m = await import(pathToFileURL('
            .json_encode(resource_path('js/components/fields/fieldPresentation.js'), JSON_UNESCAPED_SLASHES).').href);',
        $skript,
    ]);

    $rader = [];
    $status = 0;

    exec('node --input-type=module -e '.escapeshellarg($kod).' 2>&1', $rader, $status);

    expect($status)->toBe(0, implode("\n", $rader));

    return implode("\n", $rader);
}

/*
 * Klart när: `[[` i ett textfält öppnar listan, och ett val infogar
 * `[namn](item:<ULID>)`. Tal-, datum- och ja/nej-fält öppnar ingen lista.
 *
 * Fältet säger bara till UiInput; listan, sökordet och infogningen ägs av
 * `useItemLinkInput` sedan issue 2188, och det är samma del som anteckningen
 * använder. `item-links` sätts för typen `text` och för ingenting annat.
 */
it('ger [[-listan till textfältet och aldrig till de andra typerna', function () {
    $komponent = faltItemlankKod('components/fields/FieldValueField.vue');

    expect($komponent)->toContain(':item-links="field.type === \'text\'"')
        // Ett enda ställe sätter prop: ja/nej-fältet ritas av UiCheckbox och
        // når aldrig UiInput, och tal, datum och serier får `false`.
        ->and(substr_count($komponent, ':item-links='))->toBe(1)
        // Ingen hjälprad om `[[` under fältet (ADR-0120 § 3).
        ->and($komponent)->not->toContain('item.notes.markdown_supported')
        ->and($komponent)->not->toContain('item.notes.link');

    // Omslaget som bär listan finns sedan issue 2188 (utanför den här
    // rutan); fältet behöver inte bygga den igen.
    $inmatning = faltItemlankKod('components/UiInput.vue');

    expect($inmatning)->toContain("import { useItemLinkInput } from '../composables/useItemLinkInput.js'")
        ->toContain('itemLinks: { type: Boolean, default: false }')
        ->toContain('enabled: () => props.itemLinks')
        ->toContain('<ItemLinkSuggestions');
});

/*
 * Klart när: itemets vy ritar en länk till ett item läsaren får öppna som en
 * länk i samma flik, och adresser som förut i ny flik.
 *
 * Delningen är en ren funktion och körs i node. Kartan kommer ur serverns
 * `item_links` — fältet självt ser aldrig till vilka items läsaren har
 * åtkomst.
 */
it('delar textfältets värde med kartan och markerar den saknade länken', function () {
    $ulid = '01JABCDEFGHJKLMNPQRSTUVWXY';
    $saknad = '01JABCDEFGHJKLMNPQRSTUVWXZ';
    $container = '01JABCDEFGHJKLMNPQRSTUVWX0';
    $adress = "/containers/{$container}/items/{$ulid}";

    $item = json_encode([
        'item_links' => [$ulid => $adress],
        'fields' => [
            ['id' => 'a', 'label' => 'Länk', 'type' => 'text', 'value' => "Se [Motorn](item:{$ulid}) och [Borta](item:{$saknad}) samt https://a.se."],
        ],
    ]);

    $rader = json_decode(faltItemlankNode(
        'console.log(JSON.stringify(m.customFieldRows('.$item.", 'en')));",
    ), true, 512, JSON_THROW_ON_ERROR);

    expect($rader[0])->toHaveKey('segments')
        ->and($rader[0]['links'])->toBe([$ulid => $adress])
        ->and($rader[0]['segments'])->toBe([
            ['text' => 'Se '],
            ['text' => 'Motorn', 'href' => $adress],
            ['text' => ' och '],
            // Saknas i kartan: bara länktexten. LinkedText.vue ritar den
            // struken, och linkSegments() lämnar den utan href.
            ['text' => 'Borta'],
            ['text' => ' samt '],
            ['text' => 'https://a.se', 'href' => 'https://a.se'],
            ['text' => '.'],
        ]);
});

/*
 * Klart när: tal, datum, ja/nej och serier aldrig får en länk — inte heller
 * när värdet av en slump ser ut som en itemlänk.
 */
it('ger ingen delning till andra typer än text', function () {
    $ulid = '01JABCDEFGHJKLMNPQRSTUVWXY';
    $adress = "/containers/01JABCDEFGHJKLMNPQRSTUVWX0/items/{$ulid}";

    $item = json_encode([
        'item_links' => [$ulid => $adress],
        'fields' => [
            ['id' => 'n', 'label' => 'Tal', 'type' => 'number', 'value' => "item:{$ulid}"],
            ['id' => 'd', 'label' => 'Datum', 'type' => 'date', 'value' => '2026-12-08'],
            ['id' => 'b', 'label' => 'Ja', 'type' => 'boolean', 'value' => true],
            ['id' => 's', 'label' => 'Serie', 'type' => 'series', 'value' => ['at' => '2026-12-08T10:00:00Z', 'value' => '5.000000']],
        ],
    ]);

    $rader = json_decode(faltItemlankNode(
        'console.log(JSON.stringify(m.customFieldRows('.$item.', \'en\', (k) => k, { canEdit: true })));',
    ), true, 512, JSON_THROW_ON_ERROR);

    foreach ($rader as $rad) {
        expect($rad)->not->toHaveKey('segments');
    }
});

/*
 * Klart när: `item_links` följer med fälten ur ItemResource. Kartan bär bara
 * de items läsaren får öppna — ett item utan åtkomst och ett raderat item
 * saknas — och fältets värde är fortfarande orörd text.
 */
it('bär item_links per item ur ItemResource och lämnar texten orörd', function () {
    [$konto, $anvandare, $container, $headers] = faltItemlankKontext();

    $motorn = faltItemlankItem($container, 'Motorn', $anvandare);
    $raderad = faltItemlankItem($container, 'Slängd', $anvandare);
    $raderad->delete();

    // Ett item i en container användaren inte når.
    [$annatKonto] = kontoMedMedlem();
    $annanContainer = Container::factory()->for($annatKonto, 'account')->create();
    $hemlig = faltItemlankItem($annanContainer, 'Hemlig');

    $falt = faltItemlankFalt($container, 'Länk');
    $item = faltItemlankItem($container, 'Båten', $anvandare);
    $text = "Se [Motorn](item:{$motorn->ulid}), [Slängd](item:{$raderad->ulid}) och [Hemlig](item:{$hemlig->ulid}).";

    faltItemlankVarde($falt, $item, $text);

    // API:et returnerar rå text — ingen Markdown och ingen HTML.
    getJson(
        "/api/containers/{$container->ulid}/items/{$item->ulid}",
        $headers,
    )
        ->assertOk()
        ->assertJsonPath('data.fields.0.value', $text)
        ->assertJsonPath('data.item_links', [
            $motorn->ulid => "/containers/{$container->ulid}/items/{$motorn->ulid}",
        ]);

    // Itemets vy får samma karta i sin prop.
    withoutVite();

    actingAs($anvandare)
        ->get("/containers/{$container->ulid}/items/{$item->ulid}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Containers/Items/Show')
            ->where('item.fields.0.value', $text)
            ->where('item.item_links', [
                $motorn->ulid => "/containers/{$container->ulid}/items/{$motorn->ulid}",
            ])
        );
});

/*
 * Klart när: en sida med många rader förladdar alla länkar, så antalet
 * frågor inte växer med antalet rader (ADR-0120 § 4).
 *
 * **Varje rad länkar till ett eget mål i en egen container.** Memon i
 * `ResolveItemLinks` minns prövade ULID:er under begäran, så en gemensam
 * mål-ULID hade gett ett konstant frågeantal också utan `preload()` — provet
 * hade då varit grönt av fel skäl. Med ett eget mål per rad kostar varje rad
 * ett eget uppslag, och bara förladdningen håller frågeantalet nere.
 */
it('förladdar länkarna i en lista med ett konstant antal frågor', function () {
    [, $anvandare, $container, $headers] = faltItemlankKontext();

    $falt = faltItemlankFalt($container, 'Länk');

    /**
     * Skapar en rad per namn, med ett eget målitem i en egen container.
     *
     * @param  list<string>  $namn
     * @return array<string, Item> radens namn → målitemet
     */
    $skapa = function (array $namn) use ($container, $falt, $anvandare): array {
        $mal = [];

        foreach ($namn as $ett) {
            $malContainer = Container::factory()->for($container->account, 'account')->create();
            $mal[$ett] = faltItemlankItem($malContainer, "Mål {$ett}", $anvandare);

            $item = faltItemlankItem($container, $ett, $anvandare);
            faltItemlankVarde($falt, $item, "Se [Mål {$ett}](item:{$mal[$ett]->ulid}).");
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
 * Klart när: en sida med många rader förladdar alla länkar, så antalet frågor
 * inte växer med antalet rader (ADR-0120 § 4). `/search` bygger sina rader
 * själv med `ItemResource::make(...)->resolve()` i stället för
 * `ItemResource::collection()`, så den måste be om förladdningen explicit.
 * Se arkitektsvaret till issue 648: samma regel ska gälla där.
 */
it('förladdar länkarna på söksidan med ett konstant antal frågor', function () {
    withoutVite();

    [, $anvandare, $container] = faltItemlankKontext();

    $falt = faltItemlankFalt($container, 'Länk');

    /**
     * Skapar en träff per namn, med ett eget målitem i en egen container —
     * samma upplägg som provet ovan, av samma skäl: ett eget mål per rad
     * kräver ett eget uppslag om förladdningen saknas.
     *
     * @param  list<string>  $namn
     * @return array<string, Item> radens namn → målitemet
     */
    $skapa = function (array $namn) use ($container, $falt, $anvandare): array {
        $mal = [];

        foreach ($namn as $ett) {
            $malContainer = Container::factory()->for($container->account, 'account')->create();
            $mal[$ett] = faltItemlankItem($malContainer, "Mål {$ett}", $anvandare);

            $item = faltItemlankItem($container, "Impeller {$ett}", $anvandare);
            faltItemlankVarde($falt, $item, "Se [Mål {$ett}](item:{$mal[$ett]->ulid}).");
        }

        return $mal;
    };

    $sok = fn () => actingAs($anvandare)->get('/search?q='.urlencode('Impeller'));

    $forstaMal = $skapa(['Alfa', 'Beta', 'Gamma']);

    // Värm guarderna, och glöm scoped-memon mellan mätningarna så
    // jämförelsen mäter frågekostnaden och inte memon. Tiden är fryst runt
    // mätningen, som i provet ovan.
    Carbon::setTestNow(now());

    $sok()->assertOk();
    app()->forgetScopedInstances();

    $fragor = 0;
    DB::listen(function () use (&$fragor): void {
        $fragor++;
    });

    $forsta = $sok()->assertOk();
    $forstaProppar = $forsta->inertiaProps();
    expect($forstaProppar['results'])->toHaveCount(3);

    // Kartan är faktiskt förladdad och bär varje rads egen länk; annars mätte
    // jämförelsen en väg som aldrig gjorde ett uppslag.
    $kartor = collect($forstaProppar['results'])->pluck('item_links', 'name');

    foreach ($forstaMal as $namn => $mal) {
        expect($kartor["Impeller {$namn}"])->toHaveKey($mal->ulid);
    }

    $medTre = $fragor;

    $skapa(['Delta', 'Epsilon', 'Zeta', 'Eta', 'Theta']);
    app()->forgetScopedInstances();

    $fragor = 0;
    $andra = $sok()->assertOk();
    $andraProppar = $andra->inertiaProps();
    expect($andraProppar['results'])->toHaveCount(8);

    expect($fragor)->toBe($medTre);
});

/*
 * Klart när: inget nytt `v-html`. Rutnätet och förhandsvisningen ritar
 * fältet med LinkedText.vue, som delar texten i Vue-element.
 */
it('ritar fältet med LinkedText och aldrig med v-html', function () {
    $rutnat = faltItemlankKod('components/ItemFieldGrid.vue');
    $forhandsvisning = faltItemlankKod('components/ItemPreview.vue');
    $lankad = faltItemlankKod('components/LinkedText.vue');

    expect($rutnat)->toContain("import LinkedText from './LinkedText.vue'")
        ->toContain('<LinkedText')
        ->toContain(':text="field.value"')
        ->toContain(':links="field.links"')
        ->and($rutnat)->not->toContain('v-html');

    expect($forhandsvisning)->toContain("import LinkedText from './LinkedText.vue'")
        ->toContain('<LinkedText')
        ->toContain('item_links')
        ->and($forhandsvisning)->not->toContain('v-html');

    // Komponenten ritar adresser i ny flik och itemlänkar i samma flik
    // ([[ADR-0089 Egna fält på items]] § Tillägg 2026-11-26).
    expect($lankad)->toContain('target="_blank"')
        ->toContain('rel="noopener noreferrer nofollow"')
        ->and($lankad)->not->toContain('v-html');
});

/*
 * Klart när: hjälpartikeln nämner fältet bland dem där `[[` fungerar
 * (ADR-0120 § 3).
 */
it('nämner textfältet i hjälpartikeln om länkar', function () {
    $artikel = File::get(lang_path('en/help/articles/how-do-i-link-to-another-item-in-a-note.md'));

    expect($artikel)->toContain('custom field of type text')
        ->toContain('`[[`')
        ->toContain('Number, date, yes/no and series fields never open the list.');
});

/*
 * Klart när: versionshistoriken visar vad som sparades — rå text, ingen
 * länkritning (ADR-0120 § 5 och item 5 i issue 648).
 */
it('visar versionshistoriken värdet som rå text', function () {
    $dialog = faltItemlankKod('components/ItemVersionDialog.vue');

    expect($dialog)->toContain('{{ row.value }}')
        ->and($dialog)->not->toContain('LinkedText')
        ->and($dialog)->not->toContain('splitLinkedText')
        ->and($dialog)->not->toContain('v-html');
});
