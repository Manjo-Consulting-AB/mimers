<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\Loan;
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
 * M134 · issue 651 — länkar till items i lånets anteckning, se
 * [[ADR-0120 Länkar mellan items i fler fält]] § 1–6,
 * resources/js/components/ItemLoanSection.vue,
 * app/Http/Resources/LoanResource.php och
 * lang/en/help/articles/how-do-i-link-to-another-item-in-a-note.md.
 *
 * **Det som går att pröva på serversidan är kartan och propsen.** Sviten har
 * ingen webbläsare: att `[[` öppnar listan prövas som källkod (UiTextarea bär
 * listan sedan issue 2188), att sektionen ritar länken prövas som källkod,
 * och delningen körs i node. Klart när-punkterna är filens indelning.
 *
 * Hjälparna har prefixet `lanelank` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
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
function lanelankKontext(): array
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
function lanelankItem(Container $container, string $namn, ?User $skapare = null, array $attribut = []): Item
{
    return Item::factory()->for($container, 'container')->create([
        'name' => $namn,
        'created_by_user_id' => $skapare !== null ? $skapare->id : User::factory()->create()->id,
        'created_by_account_id' => $container->account_id,
        ...$attribut,
    ]);
}

/**
 * @param  array<string, mixed>  $attribut
 */
function lanelankLan(Item $item, array $attribut = []): Loan
{
    return Loan::factory()->for($item, 'item')->create($attribut);
}

/** Källkoden med kommentarer borta. */
function lanelankKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/*
 * Klart när: `[[` i lånets anteckning öppnar listan.
 *
 * Fältet säger bara till UiTextarea; listan, sökordet och infogningen ägs av
 * `useItemLinkInput` sedan issue 2188.
 */
it('ger [[-listan till lånets anteckning', function () {
    $sektion = lanelankKod('components/ItemLoanSection.vue');

    expect($sektion)->toContain('id="note"')
        ->toContain('v-model="loanForm.note"')
        ->toContain('item-links')
        ->and(substr_count($sektion, 'item-links'))->toBe(1)
        // Ingen hjälprad om `[[` under fältet (ADR-0120 § 3).
        ->and($sektion)->not->toContain('item.notes.markdown_supported')
        ->and($sektion)->not->toContain('item.notes.link');
});

/*
 * Klart när: lånet ritar länken i anteckningen, både den öppna utlåningen
 * och historiken, i sin helhet och utan `v-html` (ADR-0120 § 4).
 */
it('ritar lånets anteckning med LinkedText', function () {
    $sektion = lanelankKod('components/ItemLoanSection.vue');

    expect($sektion)->toContain("import LinkedText from './LinkedText.vue'")
        ->toContain('<LinkedText')
        ->toContain(':text="openLoan.note"')
        ->toContain(':links="openLoan.item_links')
        ->toContain(':text="loan.note"')
        ->toContain(':links="loan.item_links')
        // Radbrytningarna står kvar på styckena, som förut.
        ->toContain('whitespace-pre-line')
        ->and($sektion)->not->toContain('v-html');
});

/*
 * Klart när: `item_links` följer med lånets anteckning ur LoanResource.
 * Kartan bär bara de items läsaren får öppna — ett item utan åtkomst och ett
 * raderat item saknas — och texten är fortfarande orörd (ADR-0120 § 4 och
 * 6).
 */
it('bär item_links för anteckningen och lämnar texten orörd', function () {
    [, $anvandare, $headers, $container, $item] = lanelankKontext();

    $motorn = lanelankItem($container, 'Motorn', $anvandare);

    $raderad = lanelankItem($container, 'Slängd', $anvandare);
    $raderad->delete();

    [$annatKonto] = kontoMedMedlem();
    $annanContainer = Container::factory()->for($annatKonto, 'account')->create();
    $hemlig = lanelankItem($annanContainer, 'Hemlig');

    $anteckning = "Lånade ut med [Motorn](item:{$motorn->ulid}), [Slängd](item:{$raderad->ulid}) och [Hemlig](item:{$hemlig->ulid}).";
    $adress = "/containers/{$container->ulid}/items/{$motorn->ulid}";

    $url = "/api/containers/{$container->ulid}/items/{$item->ulid}/loans";

    $skapad = postJson($url, [
        'borrower_name' => 'Grannen',
        'lent_at' => '2026-09-01',
        'note' => $anteckning,
    ], $headers)->assertCreated();

    $skapad->assertJsonPath('data.note', $anteckning)
        ->assertJsonPath('data.item_links', [$motorn->ulid => $adress]);

    $ulid = $skapad->json('data.ulid');

    getJson($url, $headers)
        ->assertOk()
        ->assertJsonPath('data.0.note', $anteckning)
        ->assertJsonPath('data.0.item_links', [$motorn->ulid => $adress]);

    $ny = "Återlämnad, se [Motorn](item:{$motorn->ulid}).";
    patchJson("{$url}/{$ulid}", ['note' => $ny], $headers)
        ->assertOk()
        ->assertJsonPath('data.note', $ny)
        ->assertJsonPath('data.item_links', [$motorn->ulid => $adress]);

    // Itemets sida får samma karta i `openLoan`.
    withoutVite();

    actingAs($anvandare)
        ->get("/containers/{$container->ulid}/items/{$item->ulid}?tab=loans")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Containers/Items/Show')
            ->where('openLoan.note', $ny)
            ->where('openLoan.item_links', [$motorn->ulid => $adress])
        );
});

/*
 * Klart när: lånets historik ritar länkarna — LoanResource::collection bär
 * kartan för varje rad (ADR-0120 § 4).
 */
it('bär item_links på historikens rader', function () {
    [, $anvandare, , $container, $item] = lanelankKontext();

    $motorn = lanelankItem($container, 'Motorn', $anvandare);
    $anteckning = "Se [Motorn](item:{$motorn->ulid}).";
    $adress = "/containers/{$container->ulid}/items/{$motorn->ulid}";

    lanelankLan($item, [
        'borrower_name' => 'Grannen',
        'lent_at' => '2026-01-05',
        'returned_at' => '2026-01-20',
        'note' => $anteckning,
    ]);

    withoutVite();

    $proppar = actingAs($anvandare)
        ->get("/containers/{$container->ulid}/items/{$item->ulid}?tab=loans")
        ->assertOk()
        ->inertiaProps();

    expect($proppar['openLoan'])->toBeNull()
        ->and($proppar['loanHistory'][0]['note'])->toBe($anteckning)
        ->and($proppar['loanHistory'][0]['item_links'])->toBe([$motorn->ulid => $adress]);
});

/*
 * Klart när: en sida med många lån förladdar alla länkar, så att antalet
 * frågor inte växer med antalet rader (ADR-0120 § 4).
 *
 * **Varje lån länkar till ett eget mål i en egen container**, av samma skäl
 * som i TransaktionslankTest: memon i `ResolveItemLinks` minns prövade
 * ULID:er under begäran, så en gemensam mål-ULID hade gett ett konstant
 * frågeantal också utan förladdningen.
 */
it('förladdar historikens länkar med ett konstant antal frågor', function () {
    [, $anvandare, , $container, $item] = lanelankKontext();

    $url = "/containers/{$container->ulid}/items/{$item->ulid}?tab=loans";

    /**
     * @param  list<string>  $namn
     * @return array<string, Item> anteckningen → målitemet
     */
    $skapa = function (array $namn) use ($container, $item, $anvandare): array {
        $mal = [];

        foreach ($namn as $ett) {
            $malContainer = Container::factory()->for($container->account, 'account')->create();
            $target = lanelankItem($malContainer, "Mål {$ett}", $anvandare);
            $anteckning = "Se [Mål {$ett}](item:{$target->ulid}).";

            $mal[$anteckning] = $target;

            lanelankLan($item, [
                'borrower_name' => 'Grannen',
                'lent_at' => '2026-01-05',
                'returned_at' => '2026-01-20',
                'note' => $anteckning,
                'billed_account_id' => $container->account_id,
            ]);
        }

        return $mal;
    };

    $forsta = $skapa(['Alfa', 'Beta', 'Gamma']);

    Carbon::setTestNow(now());
    withoutVite();

    actingAs($anvandare)->get($url)->assertOk();
    app()->forgetScopedInstances();

    $fragor = 0;
    DB::listen(function () use (&$fragor): void {
        $fragor++;
    });

    $svar = actingAs($anvandare)->get($url)->assertOk();

    $kartor = collect($svar->inertiaProps()['loanHistory'])->pluck('item_links', 'note');

    foreach ($forsta as $anteckning => $mal) {
        expect($kartor[$anteckning])->toHaveKey($mal->ulid);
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
it('nämner lånets anteckning i hjälpartikeln om länkar', function () {
    $artikel = File::get(lang_path('en/help/articles/how-do-i-link-to-another-item-in-a-note.md'));

    expect($artikel)->toContain("a loan's note")
        ->toContain('`[[`');
});
