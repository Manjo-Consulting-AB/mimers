<?php

use App\Actions\Inbox\ResolveInbox;
use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\withoutVite;

/*
 * M134 · issue 650 — länkar till items i schemats anteckning och i
 * kommentaren när en uppgift markeras klar, se
 * [[ADR-0120 Länkar mellan items i fler fält]] § 1–6,
 * resources/js/components/ScheduleForm.vue,
 * resources/js/components/OpenOccurrence.vue,
 * resources/js/pages/Containers/Items/Schedules/Show.vue,
 * resources/js/pages/Containers/Tasks.vue,
 * app/Http/Resources/ScheduleResource.php,
 * app/Http/Resources/ScheduleOccurrenceResource.php,
 * app/Http/Controllers/ScheduleOccurrenceController.php,
 * resources/views/export/binder/item.blade.php och
 * lang/en/help/articles/how-do-i-link-to-another-item-in-a-note.md.
 *
 * **Det som går att pröva på serversidan är kartan och propsen.** Sviten har
 * ingen webbläsare: att `[[` öppnar listan prövas som källkod (UiInput och
 * UiTextarea bär listan sedan issue 2188), att sidan ritar länken prövas som
 * källkod, och delningen körs i node. Klart när-punkterna är filens indelning.
 *
 * Hjälparna har prefixet `uppgiftslank` — Pest lägger alla testfiler i samma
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
function uppgiftslankKontext(): array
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
function uppgiftslankItem(Container $container, string $namn, ?User $skapare = null, array $attribut = []): Item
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
function uppgiftslankSchema(Item $item, array $attribut = []): Schedule
{
    return Schedule::factory()->for($item, 'item')->create(array_merge([
        'title' => 'Byt impeller',
        'recurrence_type' => 'interval',
        'interval_unit' => 'month',
        'interval_count' => 12,
        'anchor_date' => '2027-05-05',
    ], $attribut));
}

/** Källkoden med kommentarer borta. */
function uppgiftslankKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/** Kör ett uttryck mot itemLinks.js i node. */
function uppgiftslankNode(string $skript): string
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
 * Klart när: `[[` i schemats anteckning öppnar listan.
 *
 * Fältet säger bara till UiTextarea; listan, sökordet, tangentbordet och
 * infogningen ägs av `useItemLinkInput` sedan issue 2188. ScheduleForm ritas
 * av Create, Edit och inboxens bearbetning, så det ena fältet gäller alla
 * vägar.
 */
it('ger [[-listan till schemats anteckning', function () {
    $formular = uppgiftslankKod('components/ScheduleForm.vue');

    expect($formular)->toContain('id="notes"')
        ->toContain('v-model="form.notes"')
        ->toContain('item-links')
        ->and(substr_count($formular, 'item-links'))->toBe(1)
        // Ingen hjälprad om `[[` under fältet (ADR-0120 § 3).
        ->and($formular)->not->toContain('item.notes.markdown_supported')
        ->and($formular)->not->toContain('item.notes.link');
});

/*
 * Klart när: `[[` i kommentaren när en uppgift markeras klar öppnar listan.
 *
 * Kommentaren är ett enradigt fält och bär listan genom UiInput, samma
 * `useItemLinkInput` som textrutan — komponenten är densamma och
 * inmatningen behöver inte bygga listan igen.
 */
it('ger [[-listan till kommentaren när en uppgift markeras klar', function () {
    $komponent = uppgiftslankKod('components/OpenOccurrence.vue');

    expect($komponent)->toContain("import UiInput from './UiInput.vue'")
        ->toContain('<UiInput')
        ->toContain('v-model="form.completion_note"')
        ->toContain('item-links')
        ->and(substr_count($komponent, 'item-links'))->toBe(1)
        // Den råa inmatningen är utbytt mot kontrollen som bär listan.
        ->and($komponent)->not->toContain('<input');

    $inmatning = uppgiftslankKod('components/UiInput.vue');

    expect($inmatning)->toContain('itemLinks: { type: Boolean, default: false }')
        ->toContain('enabled: () => props.itemLinks')
        ->toContain('<ItemLinkSuggestions');
});

/*
 * Klart när: schemats sida ritar länkarna i anteckningen och i varje
 * kommentar, i sin helhet och utan `v-html` (ADR-0120 § 4).
 */
it('ritar anteckningen och kommentarerna med LinkedText på schemats sida', function () {
    $vy = uppgiftslankKod('pages/Containers/Items/Schedules/Show.vue');

    expect($vy)->toContain("import LinkedText from '../../../../components/LinkedText.vue'")
        ->toContain('<LinkedText')
        ->toContain(':text="schedule.notes"')
        ->toContain(':links="schedule.item_links')
        ->toContain(':text="occurrence.completion_note"')
        ->toContain(':links="occurrence.item_links')
        // Styckenas radbrytningar står kvar, som förut.
        ->toContain('whitespace-pre-line')
        ->and($vy)->not->toContain('v-html');
});

/*
 * Klart när: listorna visar bara länktexten — men de ritar i dag varken
 * schemats anteckning eller förekomstens kommentar. Det finns alltså ingen
 * rå länk att korta, och vyn ska inte börja rita en (ADR-0120 § 5).
 *
 * Provet låser att `Containers/Tasks.vue` och raden den bygger inte börjar
 * skriva ut något av fälten. Den som sedan vill visa texten i en rad ska gå
 * genom `plainItemLinkText()`, som itemlistan gör sedan issue 649.
 */
it('visar ingen rå anteckning eller kommentar i uppgiftslistan', function () {
    $uppgiftsflik = uppgiftslankKod('pages/Containers/Tasks.vue');
    $raden = uppgiftslankKod('components/TodoRow.vue');

    expect($uppgiftsflik)->not->toContain('schedule.notes');
    expect($uppgiftsflik)->not->toContain('completion_note');
    expect($raden)->not->toContain('schedule.notes');
    expect($raden)->not->toContain('completion_note');
    expect($raden)->not->toContain('entry.notes');
});

/*
 * Klart när: `item_links` följer med schemats anteckning och förekomstens
 * kommentar. Kartan bär bara de items läsaren får öppna — ett item utan
 * åtkomst och ett raderat item saknas — och texten är fortfarande orörd
 * (ADR-0120 § 4 och 6).
 */
it('bär item_links för anteckningen och kommentaren och lämnar texten orörd', function () {
    [, $anvandare, $headers, $container, $item] = uppgiftslankKontext();

    $motorn = uppgiftslankItem($container, 'Motorn', $anvandare);

    $raderad = uppgiftslankItem($container, 'Slängd', $anvandare);
    $raderad->delete();

    // Ett item i en container användaren inte når.
    [$annatKonto] = kontoMedMedlem();
    $annanContainer = Container::factory()->for($annatKonto, 'account')->create();
    $hemlig = uppgiftslankItem($annanContainer, 'Hemlig');

    $anteckning = "Se [Motorn](item:{$motorn->ulid}), [Slängd](item:{$raderad->ulid}) och [Hemlig](item:{$hemlig->ulid}).";
    $kommentar = "Bytte även [Motorn](item:{$motorn->ulid}).";
    $adress = "/containers/{$container->ulid}/items/{$motorn->ulid}";

    $schedule = uppgiftslankSchema($item, ['notes' => $anteckning]);
    ScheduleOccurrence::factory()->for($schedule, 'schedule')->completed()->create([
        'completion_note' => $kommentar,
    ]);

    $schemasUrl = "/api/containers/{$container->ulid}/items/{$item->ulid}/schedules";

    // API:et returnerar rå text plus kartan med bara det läsaren får öppna.
    getJson($schemasUrl, $headers)
        ->assertOk()
        ->assertJsonPath('data.0.notes', $anteckning)
        ->assertJsonPath('data.0.item_links', [$motorn->ulid => $adress]);

    getJson("{$schemasUrl}/{$schedule->ulid}/occurrences", $headers)
        ->assertOk()
        ->assertJsonPath('data.0.completion_note', $kommentar)
        ->assertJsonPath('data.0.item_links', [$motorn->ulid => $adress]);

    // Schemats sida får samma två kartor i sina propar.
    withoutVite();

    actingAs($anvandare)
        ->get("/containers/{$container->ulid}/items/{$item->ulid}/schedules/{$schedule->ulid}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Containers/Items/Schedules/Show')
            ->where('schedule.notes', $anteckning)
            ->where('schedule.item_links', [$motorn->ulid => $adress])
            ->where('occurrences.0.completion_note', $kommentar)
            ->where('occurrences.0.item_links', [$motorn->ulid => $adress])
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
// vakt: delningen och <del>-ritningen kom med #2188; provet låser dem för uppgifterna.
it('ritar en länk till ett otillgängligt eller raderat item som struken text', function () {
    $hemlig = '01JABCDEFGHJKLMNPQRSTUVWXY';
    $slangd = '01JABCDEFGHJKLMNPQRSTUVWXZ';
    $text = json_encode("Se [Hemlig](item:{$hemlig}) och [Slängd](item:{$slangd}).");

    $ut = uppgiftslankNode('console.log(JSON.stringify(m.splitLinkedText('
        ."{$text}, {}, 'https://mimers.test')));");

    expect(json_decode($ut, true))->toBe([
        ['kind' => 'text', 'text' => 'Se '],
        ['kind' => 'missing', 'text' => 'Hemlig'],
        ['kind' => 'text', 'text' => ' och '],
        ['kind' => 'missing', 'text' => 'Slängd'],
        ['kind' => 'text', 'text' => '.'],
    ]);

    $lankad = uppgiftslankKod('components/LinkedText.vue');

    expect($lankad)->toContain("segment.kind === 'missing'")
        ->toContain('<del')
        ->and($lankad)->not->toContain('v-html');
});

/*
 * Klart när: antalet frågor växer inte med antalet förekomster med länkar.
 *
 * **Varje förekomst länkar till ett eget mål i en egen container.** Memon i
 * `ResolveItemLinks` minns prövade ULID:er under begäran, så en gemensam
 * mål-ULID hade gett ett konstant frågeantal också utan `preload()` — provet
 * hade då varit grönt av fel skäl. Med ett eget mål per rad kostar varje rad
 * ett eget uppslag, och bara förladdningen håller frågeantalet nere.
 */
it('förladdar historikens länkar med ett konstant antal frågor', function () {
    [, $anvandare, , $container, $item] = uppgiftslankKontext();

    $schedule = uppgiftslankSchema($item);
    $url = "/containers/{$container->ulid}/items/{$item->ulid}/schedules/{$schedule->ulid}";

    /**
     * Skapar en avklarad förekomst per namn, med ett eget målitem i en egen
     * container.
     *
     * @param  list<string>  $namn
     * @return array<string, Item> förekomstens namn → målitemet
     */
    $skapa = function (array $namn) use ($container, $anvandare, $schedule): array {
        $mal = [];

        foreach ($namn as $ett) {
            $malContainer = Container::factory()->for($container->account, 'account')->create();
            $mal[$ett] = uppgiftslankItem($malContainer, "Mål {$ett}", $anvandare);

            ScheduleOccurrence::factory()->for($schedule, 'schedule')->completed()->create([
                'completion_note' => "Se [Mål {$ett}](item:{$mal[$ett]->ulid}).",
            ]);
        }

        return $mal;
    };

    $forstaMal = $skapa(['Alfa', 'Beta', 'Gamma']);

    // Värm guarden, och glöm scoped-memon mellan mätningarna så jämförelsen
    // mäter frågekostnaden och inte memon (samma grepp som
    // BeskrivningslankTest). Tiden är fryst runt mätningen.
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
    $kartor = collect($forsta->viewData('page')['props']['occurrences'])->pluck('item_links', 'completion_note');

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
 * Klart när: antalet frågor växer inte med antalet inboxrader med länkar.
 *
 * `ScheduleResource` bär `item_links` för schemats anteckning, så `/inbox` —
 * som löser upp radernas scheman bredvid raden i `scheduleFields()` — måste
 * förladda kartan precis som historiken gör (ADR-0120 § 4). **Varje rad
 * länkar till ett eget målitem i en egen container**, av samma skäl som i
 * historikprovet: memon i `ResolveItemLinks` minns prövade ULID:er under
 * begäran, så en gemensam mål-ULID hade gett ett konstant frågeantal också
 * utan förladdningen.
 */
it('förladdar inboxens länkar med ett konstant antal frågor', function () {
    [$konto, $anvandare] = kontoMedMedlem();
    $inbox = app(ResolveInbox::class)->handle($anvandare);

    /**
     * Skapar en inboxuppgift per namn, med ett eget målitem i en egen
     * container.
     *
     * @param  list<string>  $namn
     * @return array<string, array{note: string, mal: Item}> schemats ULID → anteckning och mål
     */
    $skapa = function (array $namn) use ($konto, $anvandare, $inbox): array {
        $rader = [];

        foreach ($namn as $ett) {
            $malContainer = Container::factory()->for($konto, 'account')->create();
            $mal = uppgiftslankItem($malContainer, "Mål {$ett}", $anvandare);
            $anteckning = "Se [Mål {$ett}](item:{$mal->ulid}).";

            [$schema] = oppnaForekomst($inbox, [
                'title' => "Fångst {$ett}",
                'recurrence_type' => 'none',
                'interval_unit' => null,
                'interval_count' => null,
                'anchor_date' => null,
                'notes' => $anteckning,
            ]);

            $rader[$schema->ulid] = ['note' => $anteckning, 'mal' => $mal];
        }

        return $rader;
    };

    $forstaRader = $skapa(['Alfa', 'Beta', 'Gamma']);

    // Som historikprovet: värm guarden och glöm scoped-memon mellan
    // mätningarna, så jämförelsen mäter frågekostnaden och inte memon.
    Carbon::setTestNow(now());
    withoutVite();

    actingAs($anvandare)->get('/inbox')->assertOk();
    app()->forgetScopedInstances();

    $fragor = 0;
    DB::listen(function () use (&$fragor): void {
        $fragor++;
    });

    $forsta = actingAs($anvandare)->get('/inbox')->assertOk();

    // Fälten bär varje rads egen länk; annars mätte jämförelsen en väg som
    // aldrig gjorde ett uppslag.
    $falt = $forsta->viewData('page')['props']['scheduleFields'];

    foreach ($forstaRader as $ulid => $rad) {
        expect($falt[$ulid]['notes'])->toBe($rad['note'])
            ->and($falt[$ulid]['item_links'])->toHaveKey($rad['mal']->ulid);
    }

    $medTre = $fragor;

    $skapa(['Delta', 'Epsilon', 'Zeta', 'Eta', 'Theta']);
    app()->forgetScopedInstances();

    $fragor = 0;
    actingAs($anvandare)->get('/inbox')->assertOk();

    expect($fragor)->toBe($medTre);
});

/*
 * Klart när: hjälpartikeln nämner fälten bland dem där `[[` fungerar
 * (ADR-0120 § 3).
 */
it('nämner uppgiftens anteckning och kommentar i hjälpartikeln om länkar', function () {
    $artikel = File::get(lang_path('en/help/articles/how-do-i-link-to-another-item-in-a-note.md'));

    expect($artikel)->toContain("a task's notes")
        ->toContain('the note you add when you complete a task')
        ->toContain("an item's description")
        ->toContain('custom field of type text')
        ->toContain('`[[`');
});
