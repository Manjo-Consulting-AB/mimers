<?php

use App\Models\Account;
use App\Models\Attachment;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemTransaction;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withoutVite;

/*
 * M134 · issue 651 — länkar till items i transaktionens beskrivning, se
 * [[ADR-0120 Länkar mellan items i fler fält]] § 1–6,
 * resources/js/components/TransactionForm.vue,
 * resources/js/components/TransactionTable.vue,
 * resources/js/components/ItemCostSection.vue,
 * resources/js/components/AttachmentViewer.vue,
 * resources/js/pages/Containers/Documents.vue,
 * app/Http/Resources/ItemTransactionResource.php,
 * app/Http/Resources/AttachmentResource.php,
 * app/Actions/Transaction/ListContainerCosts.php,
 * app/Actions/Transaction/ListAccessibleTransactions.php och
 * lang/en/help/articles/how-do-i-link-to-another-item-in-a-note.md.
 *
 * **Det som går att pröva på serversidan är kartan och propsen.** Sviten har
 * ingen webbläsare: att `[[` öppnar listan prövas som källkod (UiInput bär
 * listan sedan issue 2188), att ytorna ritar länken prövas som källkod, och
 * delningen körs i node. Klart när-punkterna är filens indelning.
 *
 * Hjälparna har prefixet `transaktionslank` — Pest lägger alla testfiler i
 * samma namnrymd när hela sviten körs.
 */

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Ett konto med en ägare, en container ägd av kontot, ett item i den och
 * API-huvudena.
 *
 * @return array{0: Account, 1: User, 2: array<string, string>, 3: Container, 4: Item}
 */
function transaktionslankKontext(): array
{
    [$konto, $anvandare, $headers] = kontoMedMedlem();
    $container = Container::factory()->for($konto, 'account')->create();
    $item = Item::factory()->for($container, 'container')->create([
        'name' => 'Båten',
        'created_by_user_id' => $anvandare->id,
        'created_by_account_id' => $konto->id,
    ]);

    return [$konto, $anvandare, $headers, $container, $item];
}

/**
 * @param  array<string, mixed>  $attribut
 */
function transaktionslankItem(Container $container, string $namn, ?User $skapare = null, array $attribut = []): Item
{
    return Item::factory()->for($container, 'container')->create([
        'name' => $namn,
        'created_by_user_id' => $skapare !== null ? $skapare->id : User::factory()->create()->id,
        'created_by_account_id' => $container->account_id,
        ...$attribut,
    ]);
}

/**
 * En kostnadsrad på itemet.
 *
 * @param  array<string, mixed>  $attribut
 */
function transaktionslankRad(Item $item, array $attribut = []): ItemTransaction
{
    return ItemTransaction::factory()->for($item, 'item')->create(array_merge([
        'container_id' => $item->container_id,
        'currency' => 'EUR',
    ], $attribut));
}

/** Källkoden med kommentarer borta. */
function transaktionslankKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/** Kör ett uttryck mot itemLinks.js i node. */
function transaktionslankNode(string $skript): string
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
 * Klart när: `[[` i transaktionens beskrivning, när den skapas, öppnar
 * listan.
 *
 * Fältet säger bara till UiInput; listan, sökordet och infogningen ägs av
 * `useItemLinkInput` sedan issue 2188.
 */
it('ger [[-listan till beskrivningen när en transaktion skapas', function () {
    $formular = transaktionslankKod('components/TransactionForm.vue');

    expect($formular)->toContain('id="cost-description"')
        ->toContain('v-model="form.description"')
        ->toContain('item-links')
        ->and(substr_count($formular, 'item-links'))->toBe(1)
        // Ingen hjälprad om `[[` under fältet (ADR-0120 § 3).
        ->and($formular)->not->toContain('item.notes.markdown_supported')
        ->and($formular)->not->toContain('item.notes.link');
});

/*
 * Klart när: `[[` i beskrivningen när transaktionen redigeras öppnar listan.
 */
it('ger [[-listan till beskrivningen i transaktionens ändringsläge', function () {
    $sektion = transaktionslankKod('components/ItemCostSection.vue');

    expect($sektion)->toContain('id="cost-edit-description"')
        ->toContain('v-model="editForm.description"')
        ->toContain('item-links')
        ->and(substr_count($sektion, 'item-links'))->toBe(1);
});

/*
 * Klart när: transaktionstabellen och itemets kostnader ritar länken i
 * beskrivningen, i sin helhet och utan `v-html` (ADR-0120 § 4).
 */
it('ritar transaktionens beskrivning med LinkedText i tabellen och på itemet', function () {
    $tabell = transaktionslankKod('components/TransactionTable.vue');

    expect($tabell)->toContain("import LinkedText from './LinkedText.vue'")
        ->toContain('<LinkedText')
        ->toContain(':text="row.description"')
        ->toContain(':links="row.item_links')
        ->and($tabell)->not->toContain('v-html');

    $sektion = transaktionslankKod('components/ItemCostSection.vue');

    expect($sektion)->toContain("import LinkedText from './LinkedText.vue'")
        ->toContain('<LinkedText')
        ->toContain(':text="cost.description"')
        ->toContain(':links="cost.item_links')
        ->and($sektion)->not->toContain('v-html');
});

/*
 * Klart när: dokumentvyn ritar länken i bilagans transaktionsbeskrivning,
 * i sin helhet och utan `v-html` (ADR-0120 § 4). Visaren ritar samma rad på
 * itemets sida och på dokumentvyn.
 */
it('ritar transaktionens beskrivning med LinkedText i dokumentvyn och visaren', function () {
    foreach (['pages/Containers/Documents.vue', 'components/AttachmentViewer.vue'] as $sokvag) {
        $kod = transaktionslankKod($sokvag);

        expect($kod)->toContain('import LinkedText from')
            ->toContain('<LinkedText')
            ->toContain(':text="transaction.description"')
            ->toContain(':links="transaction.item_links')
            ->and($kod)->not->toContain('v-html');
    }
});

/*
 * Klart när: en länk till ett item läsaren inte får öppna ritas struken,
 * utan `href` och utan något om målet utöver länktexten — både för ett item
 * utan åtkomst och för ett raderat item.
 *
 * Kartan nedan visar att servern utelämnar båda. Här prövas ritningen:
 * segmentet blir `missing` utan `href`, och LinkedText.vue ritar det som
 * `<del>` (§ 4 och ADR-0117 § 3).
 */
// vakt: delningen och <del>-ritningen kom med #2188; provet låser dem för
// transaktionerna.
it('ritar en länk till ett otillgängligt eller raderat item som struken text', function () {
    $hemlig = '01JABCDEFGHJKLMNPQRSTUVWXY';
    $slangd = '01JABCDEFGHJKLMNPQRSTUVWXZ';
    $text = json_encode("Se [Hemlig](item:{$hemlig}) och [Slängd](item:{$slangd}).");

    $ut = transaktionslankNode('console.log(JSON.stringify(m.splitLinkedText('
        ."{$text}, {}, 'https://mimers.test')));");

    expect(json_decode($ut, true))->toBe([
        ['kind' => 'text', 'text' => 'Se '],
        ['kind' => 'missing', 'text' => 'Hemlig'],
        ['kind' => 'text', 'text' => ' och '],
        ['kind' => 'missing', 'text' => 'Slängd'],
        ['kind' => 'text', 'text' => '.'],
    ]);

    $lankad = transaktionslankKod('components/LinkedText.vue');

    expect($lankad)->toContain("segment.kind === 'missing'")
        ->toContain('<del')
        ->and($lankad)->not->toContain('v-html');
});

/*
 * Klart när: `item_links` följer med transaktionens beskrivning ur
 * ItemTransactionResource. Kartan bär bara de items läsaren får öppna — ett
 * item utan åtkomst och ett raderat item saknas — och texten är fortfarande
 * orörd (ADR-0120 § 4 och 6).
 */
it('bär item_links för beskrivningen och lämnar texten orörd', function () {
    [, $anvandare, $headers, $container, $item] = transaktionslankKontext();

    $motorn = transaktionslankItem($container, 'Motorn', $anvandare);

    $raderad = transaktionslankItem($container, 'Slängd', $anvandare);
    $raderad->delete();

    // Ett item i en container användaren inte når.
    [$annatKonto] = kontoMedMedlem();
    $annanContainer = Container::factory()->for($annatKonto, 'account')->create();
    $hemlig = transaktionslankItem($annanContainer, 'Hemlig');

    $beskrivning = "Se [Motorn](item:{$motorn->ulid}), [Slängd](item:{$raderad->ulid}) och [Hemlig](item:{$hemlig->ulid}).";
    $adress = "/containers/{$container->ulid}/items/{$motorn->ulid}";

    $url = "/api/containers/{$container->ulid}/items/{$item->ulid}/transactions";

    $skapad = postJson($url, [
        'incurred_on' => '2026-04-12',
        'amount' => '1200,50',
        'currency' => 'EUR',
        'description' => $beskrivning,
    ], $headers)->assertCreated();

    // API:et returnerar rå text plus kartan med bara det läsaren får öppna.
    $skapad->assertJsonPath('data.description', $beskrivning)
        ->assertJsonPath('data.item_links', [$motorn->ulid => $adress]);

    $ulid = $skapad->json('data.ulid');

    getJson($url, $headers)
        ->assertOk()
        ->assertJsonPath('data.0.description', $beskrivning)
        ->assertJsonPath('data.0.item_links', [$motorn->ulid => $adress]);

    $ny = "Bytte [Motorn](item:{$motorn->ulid}) igen.";
    patchJson("{$url}/{$ulid}", ['description' => $ny], $headers)
        ->assertOk()
        ->assertJsonPath('data.description', $ny)
        ->assertJsonPath('data.item_links', [$motorn->ulid => $adress]);

    // Itemets sida får samma karta i `costs`.
    withoutVite();

    actingAs($anvandare)
        ->get("/containers/{$container->ulid}/items/{$item->ulid}?tab=costs")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Containers/Items/Show')
            ->where('costs.0.description', $ny)
            ->where('costs.0.item_links', [$motorn->ulid => $adress])
        );
});

/*
 * Klart när: containerns kostnadstabell och `/finances` ritar länkarna —
 * radformerna bär `item_links` (ADR-0120 § 4).
 */
it('bär item_links på raderna i containerns kostnadstabell och på /finances', function () {
    [, $anvandare, , $container, $item] = transaktionslankKontext();

    $motorn = transaktionslankItem($container, 'Motorn', $anvandare);
    $beskrivning = "Se [Motorn](item:{$motorn->ulid}).";
    $adress = "/containers/{$container->ulid}/items/{$motorn->ulid}";

    transaktionslankRad($item, ['description' => $beskrivning, 'incurred_on' => '2026-04-12']);

    withoutVite();

    $tabell = actingAs($anvandare)
        ->get("/containers/{$container->ulid}/costs")
        ->assertOk()
        ->inertiaProps();

    expect($tabell['rows']['data'][0]['description'])->toBe($beskrivning)
        ->and($tabell['rows']['data'][0]['item_links'])->toBe([$motorn->ulid => $adress]);

    $finanser = actingAs($anvandare)
        ->get('/finances')
        ->assertOk()
        ->inertiaProps();

    $raden = collect($finanser['rows']['data'])->firstWhere('ulid', $tabell['rows']['data'][0]['ulid']);

    expect($raden['description'])->toBe($beskrivning)
        ->and($raden['item_links'])->toBe([$motorn->ulid => $adress]);
});

/*
 * Klart när: dokumentvyn ritar länkarna — bilagans transaktioner bär
 * `item_links` ur AttachmentResource (ADR-0120 § 4).
 */
it('bär item_links på bilagans transaktioner i dokumentvyn', function () {
    [, $anvandare, , $container, $item] = transaktionslankKontext();

    $motorn = transaktionslankItem($container, 'Motorn', $anvandare);
    $beskrivning = "Se [Motorn](item:{$motorn->ulid}).";
    $adress = "/containers/{$container->ulid}/items/{$motorn->ulid}";

    $rad = transaktionslankRad($item, ['description' => $beskrivning, 'incurred_on' => '2026-04-12']);

    $stored = StoredFile::factory()->create();
    $bilaga = Attachment::factory()->for($item, 'item')->create([
        'stored_file_id' => $stored->id,
        'uploaded_by_user_id' => $anvandare->id,
        'billed_account_id' => $container->account_id,
    ]);

    DB::table('item_transaction_attachment')->insert([
        'item_transaction_id' => $rad->id,
        'attachment_id' => $bilaga->id,
        'created_at' => now(),
    ]);

    withoutVite();

    $proppar = actingAs($anvandare)
        ->get("/containers/{$container->ulid}/documents")
        ->assertOk()
        ->inertiaProps();

    $transaktion = collect($proppar['attachments']['data'])
        ->flatMap(fn (array $row): array => $row['transactions'] ?? [])
        ->firstWhere('ulid', $rad->ulid);

    expect($transaktion['description'])->toBe($beskrivning)
        ->and($transaktion['item_links'])->toBe([$motorn->ulid => $adress]);
});

/*
 * Klart när: antalet frågor i tabellen växer inte med antalet rader med
 * länkar.
 *
 * **Varje rad länkar till ett eget mål i en egen container.** Memon i
 * `ResolveItemLinks` minns prövade ULID:er under begäran, så en gemensam
 * mål-ULID hade gett ett konstant frågeantal också utan `preload()` — provet
 * hade då varit grönt av fel skäl. Med ett eget mål per rad kostar varje rad
 * ett eget uppslag, och bara förladdningen håller frågeantalet nere.
 */
it('förladdar kostnadstabellens länkar med ett konstant antal frågor', function () {
    [, $anvandare, , $container, $item] = transaktionslankKontext();

    $url = "/containers/{$container->ulid}/costs";

    /**
     * Skapar en rad per namn, med ett eget målitem i en egen container.
     *
     * @param  list<string>  $namn
     * @return array<string, Item> radens beskrivning → målitemet
     */
    $skapa = function (array $namn) use ($container, $item, $anvandare): array {
        $mal = [];

        foreach ($namn as $ett) {
            $malContainer = Container::factory()->for($container->account, 'account')->create();
            $mal[$ett] = transaktionslankItem($malContainer, "Mål {$ett}", $anvandare);

            transaktionslankRad($item, [
                'incurred_on' => '2026-04-12',
                'created_by_user_id' => $anvandare->id,
                'created_by_account_id' => $container->account_id,
                'description' => "Se [Mål {$ett}](item:{$mal[$ett]->ulid}).",
            ]);
        }

        return $mal;
    };

    $forstaMal = $skapa(['Alfa', 'Beta', 'Gamma']);

    // Värm guarden, och glöm scoped-memon mellan mätningarna så jämförelsen
    // mäter frågekostnaden och inte memon. Tiden är fryst runt mätningen.
    Carbon::setTestNow(now());
    withoutVite();

    actingAs($anvandare)->get($url)->assertOk();
    app()->forgetScopedInstances();

    $fragor = 0;
    DB::listen(function () use (&$fragor): void {
        $fragor++;
    });

    $forsta = actingAs($anvandare)->get($url)->assertOk();

    // Kartan är faktiskt förladdad och bär varje rads egen länk; annars mätte
    // jämförelsen en väg som aldrig gjorde ett uppslag.
    $kartor = collect($forsta->inertiaProps()['rows']['data'])->pluck('item_links', 'description');

    foreach ($forstaMal as $namn => $mal) {
        expect($kartor["Se [Mål {$namn}](item:{$mal->ulid})."])->toHaveKey($mal->ulid);
    }

    $medTre = $fragor;

    $skapa(['Delta', 'Epsilon', 'Zeta', 'Eta', 'Theta']);
    app()->forgetScopedInstances();

    $fragor = 0;
    actingAs($anvandare)->get($url)->assertOk();

    expect($fragor)->toBe($medTre);
});

/*
 * Klart när: hjälpartikeln nämner fälten bland dem där `[[` fungerar
 * (ADR-0120 § 3).
 */
it('nämner transaktionens beskrivning i hjälpartikeln om länkar', function () {
    $artikel = File::get(lang_path('en/help/articles/how-do-i-link-to-another-item-in-a-note.md'));

    expect($artikel)->toContain("a transaction's description")
        ->toContain("an item's description")
        ->toContain('`[[`');
});
