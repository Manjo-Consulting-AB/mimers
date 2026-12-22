<?php

use App\Models\Container;
use App\Models\Item;
use App\Models\ItemTransaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

/*
 * Issue 606 · M122 Format för tal och datum — datum och beskrivning är
 * frivilliga i webben. Se [[ADR-0114 Format för tal och datum]] § 7 och § 8.
 *
 * Formulärets och listornas beteende prövas som källkodsprov, samma form som
 * grannfilerna: hur en `<span v-if>` ter sig i en webbläsare går inte att
 * avgöra här. Den väg en webbläsare tar — POST med tomt datum och tom
 * beskrivning, och PATCH som tömmer beskrivningen — prövas mot rutten.
 *
 * Hjälparna har prefixet `frivilligwebb` — Pest lägger alla testfiler i samma
 * namnrymd.
 */

beforeEach(function () {
    withoutVite();
    Carbon::setTestNow(Carbon::parse('2026-12-02 12:00:00', 'UTC'));
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Ett konto med en medlem, en container och ett item i den.
 *
 * @return array{0: User, 1: Container, 2: Item}
 */
function frivilligwebbKontext(): array
{
    [$account, $user] = kontoMedMedlem();

    $user->timezone = 'Pacific/Auckland';
    $user->save();

    $container = Container::factory()->for($account, 'account')->create(['currency' => 'SEK']);
    $item = Item::factory()->for($container, 'container')->create([
        'name' => 'Motorn',
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);

    return [$user, $container, $item];
}

/**
 * En komponents källkod med kommentarerna borttagna — samma städning som
 * BeloppstolkningIWebbenTest och KostnadsvyTest gör.
 */
function frivilligwebbKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

// --- skapaformuläret -------------------------------------------------------

/*
 * Klart när: skapaformuläret har hjälptexten *Today if left empty* under
 * datumet, och ett tomt datum skickas inte alls — då sätter servern dagens
 * datum i användarens tidszon.
 */
it('visar hjälptexten under datumfältet och skickar inte ett tomt datum', function () {
    $form = frivilligwebbKod('components/TransactionForm.vue');

    expect(Lang::get('ui.item.cost.form_incurred_on_hint', [], 'en'))->toBe('Today if left empty')
        ->and($form)->toContain('id="cost-incurred-on-hint"')
        ->and($form)->toContain("t('item.cost.form_incurred_on_hint')")
        // Fältet pekar ut hjälpen för skärmläsaren, tillsammans med felet.
        ->and($form)->toContain("'cost-incurred-on-hint'].filter(Boolean).join(' ')")
        // Det tomma datumet lämnar aldrig formuläret.
        ->and($form)->toMatch("/if \\(body\\.incurred_on === ''\\) \\{\\s*delete body\\.incurred_on;/");
});

/*
 * Klart när: att spara med tomt datum och tom beskrivning skapar en rad med
 * dagens datum. Det är samma kropp formuläret skickar — datumet saknas helt
 * och beskrivningen är `null` — och klockan står på den 2 december i UTC,
 * alltså den 3:e i användarens tidszon.
 */
it('skapar en rad med dagens datum när datum och beskrivning är tomma', function () {
    [$user, $container, $item] = frivilligwebbKontext();

    actingAs($user)
        ->post("/containers/{$container->ulid}/items/{$item->ulid}/costs", [
            'amount' => '100',
            'currency' => 'SEK',
            'description' => null,
        ])
        ->assertRedirect();

    $kostnad = ItemTransaction::query()->sole();

    expect($kostnad->incurred_on->toDateString())->toBe('2026-12-03')
        ->and($kostnad->description)->toBeNull();
});

/*
 * En tom sträng från ett fält som ändå skickas betyder samma sak:
 * ConvertEmptyStringsToNull gör den till `null`, och servern daterar raden
 * idag (ADR-0114 § 8).
 */
it('daterar raden idag när datumet skickas som en tom sträng', function () {
    [$user, $container, $item] = frivilligwebbKontext();

    actingAs($user)
        ->post("/containers/{$container->ulid}/items/{$item->ulid}/costs", [
            'incurred_on' => '',
            'amount' => '100',
            'currency' => 'SEK',
            'description' => '',
        ])
        ->assertRedirect();

    $kostnad = ItemTransaction::query()->sole();

    expect($kostnad->incurred_on->toDateString())->toBe('2026-12-03')
        ->and($kostnad->description)->toBeNull();
});

// --- redigeringen ----------------------------------------------------------

/*
 * Klart när: att tömma beskrivningen i redigeringen sparar `null`. Kroppen är
 * den ItemCostSection.vue skickar — bara beskrivningen, som en tom sträng —
 * och servern lagrar `NULL` efter trimning (ADR-0114 § 8).
 */
it('tömmer beskrivningen när redigeringen skickar en tom sträng', function () {
    [$user, $container, $item] = frivilligwebbKontext();

    $kostnad = ItemTransaction::factory()->for($item, 'item')->create([
        'description' => 'Impeller',
        'incurred_on' => '2026-04-12',
        'created_by_account_id' => $container->account_id,
    ]);

    actingAs($user)
        ->patch("/containers/{$container->ulid}/items/{$item->ulid}/costs/{$kostnad->ulid}", [
            'description' => '',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($kostnad->fresh()->description)->toBeNull();
});

/*
 * Redigeringen jämför mot radens värde normaliserat till en sträng, så ett
 * radat `null` inte blir en ändring av ett orört fält — och en tömning blir
 * en ändring som skickas.
 */
it('normaliserar redigeringens beskrivning mot radens null', function () {
    $vy = frivilligwebbKod('components/ItemCostSection.vue');

    expect($vy)->toContain("editForm.description = cost.description ?? ''")
        ->and($vy)->toContain("if (editForm.description !== (cost.description ?? ''))")
        ->and($vy)->toContain('body.description = editForm.description;');
});

// --- listorna --------------------------------------------------------------

/*
 * Klart när: en rad utan beskrivning visar varken motpart, streck eller typ i
 * beskrivningens ställe. Varje yta som ritar beskrivningen vaktar den med
 * `v-if`, och cellen/raden visar sina övriga fält som förut.
 */
it('ritar ingenting i beskrivningens ställe i tabellen på /finances och containerns Costs', function () {
    $tabell = frivilligwebbKod('components/TransactionTable.vue');

    expect($tabell)
        // Beskrivningen ritas med LinkedText sedan issue 651, men vakten är
        // densamma: en rad utan beskrivning ritar ingenting i cellen.
        ->toContain('v-if="row.description"')
        ->toContain(':text="row.description"')
        ->toContain('class="block [&_a]:text-accent [&_a]:underline"')
        // Ingen ersättningstext: cellen nämner varken motparten eller typen.
        ->and($tabell)->not->toMatch('/row\.description\s*(\?\?|\|\|)\s*row\./');

    // Beskrivningens cell ritar inget annat än beskrivningen och bilagorna.
    preg_match('#<td role="cell" :class="\[\'py-1 pr-4 text-body text-ink(?: max-md:[^\']*)?\', wrap\]">(.*?)</td>#s', $tabell, $cell);

    expect($cell[1] ?? '')->toContain('row.description')
        ->and($cell[1])->not->toContain('counterparty')
        ->and($cell[1])->not->toContain('row.supplier')
        ->and($cell[1])->not->toContain('row.kind');
});

it('ritar ingenting i beskrivningens ställe i itemets Costs och lämnar ingen tom rubrikrad', function () {
    $sektion = frivilligwebbKod('components/ItemCostSection.vue');

    expect($sektion)
        // Beskrivningen ritas med LinkedText sedan issue 651, men vakten är
        // densamma: en rad utan beskrivning ritar ingenting.
        ->toContain('v-if="cost.description"')
        ->toContain(':text="cost.description"')
        ->toContain('class="text-title text-ink [&_a]:text-accent [&_a]:underline"')
        // Hela beskrivningsblocket vaktas, så en rad utan beskrivning och
        // utan bilagor inte lämnar en tom flexkolumn efter sig.
        ->toContain('v-if="cost.description || (cost.attachments ?? []).length > 0 || (cost.tags ?? []).length > 0"');
});

it('ritar ingenting i beskrivningens ställe i bilagefliken, visaren och dokumentfliken', function () {
    // Bilagefliken ligger utanför issue 651 och ritar beskrivningen som förut.
    $fliken = frivilligwebbKod('components/ItemAttachmentSection.vue');

    expect(str_contains(
        $fliken,
        '<span v-if="transaction.description" class="font-medium">{{ transaction.description }}</span>',
    ))->toBeTrue('components/ItemAttachmentSection.vue vaktar inte beskrivningen');

    // Visaren och dokumentfliken ritar den med LinkedText sedan issue 651;
    // vakten mot en tom beskrivning står kvar.
    foreach ([
        'components/AttachmentViewer.vue',
        'pages/Containers/Documents.vue',
    ] as $sokvag) {
        $kod = frivilligwebbKod($sokvag);

        expect($kod)
            ->toContain('v-if="transaction.description"')
            ->toContain(':text="transaction.description"')
            ->toContain('transaction.item_links ?? {}');
    }
});
