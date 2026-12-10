<?php

use App\Jobs\BuildContainerExport;
use App\Models\Account;
use App\Models\Container;
use App\Models\Export;
use App\Models\Item;
use App\Models\ItemField;
use App\Models\ItemFieldPoint;
use App\Models\ItemFieldValue;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/*
 * Issue 2263 · HTML-exportens index.html skriver talfält och seriers senaste
 * värde utan serverns sex decimaler. Formatet är landsneutralt — punkt som
 * decimaltecken och ingen tusentalsavgränsare — och följer därför INTE
 * `format_locale` ([[ADR-0114 Format för tal och datum]] § 9 gäller bara
 * pärmen).
 *
 * JSON-exporten är maskinläsbar och behåller den råa decimalsträngen
 * ([[ADR-0089 Egna fält på items]] § Riktning 9); proven vaktar båda.
 *
 * Hjälparna heter talHtml* för att inte krocka med parm*-hjälparna i
 * ExportTest.php och PdfParmFormatTest.php.
 */

beforeEach(function () {
    Storage::fake('files');
    Carbon::setTestNow('2026-12-10 10:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

/** Ett konto, en medlem och en container, som exporteringKontext(). */
function talHtmlKontext(): array
{
    [$account, $user] = kontoMedMedlem();

    $container = Container::factory()->for($account, 'account')->create([
        'name' => 'Båten',
        'currency' => 'SEK',
    ]);

    return [$account, $user, $container];
}

function talHtmlItem(Container $container, Account $account, User $user): Item
{
    return Item::factory()->for($container, 'container')->create([
        'name' => 'Prylen',
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);
}

/** Ett talfält på itemet med $värde som decimalsträng (DECIMAL(20,6)). */
function talHtmlTal(Item $item, Account $account, string $värde, string $etikett): ItemField
{
    $fält = ItemField::factory()->forItem($item)->create(['label' => $etikett, 'type' => 'number']);

    ItemFieldValue::factory()->create([
        'item_id' => $item->id,
        'item_field_id' => $fält->id,
        'value_number' => $värde,
        'billed_account_id' => $account->id,
    ]);

    return $fält;
}

/** Ett seriefält på itemet med ett enda värde, $värde som decimalsträng. */
function talHtmlSerie(Item $item, Account $account, string $värde, string $etikett): ItemField
{
    $fält = ItemField::factory()->forItem($item)->create(['label' => $etikett, 'type' => 'series']);

    $punkt = new ItemFieldPoint;
    $punkt->item_id = $item->id;
    $punkt->item_field_id = $fält->id;
    $punkt->recorded_at = Carbon::parse('2026-11-30 08:00:00');
    $punkt->value = $värde;
    $punkt->billed_account_id = $account->id;
    $punkt->save();

    return $fält;
}

function talHtmlKörExport(Container $container, User $user): Export
{
    $export = Export::factory()->create([
        'container_id' => $container->id,
        'requested_by_user_id' => $user->id,
        'kind' => Export::KIND_ZIP,
    ]);

    (new BuildContainerExport($export))->handle();

    $export->refresh();

    return $export;
}

/** @return array{0: string, 1: string} index.html och container.json ur ZIP:en. */
function talHtmlLäs(Export $export): array
{
    $zip = new ZipArchive;
    expect($zip->open(Storage::disk('files')->path($export->storage_path)))->toBeTrue();

    $html = $zip->getFromName('index.html');
    $json = $zip->getFromName('container.json');

    $zip->close();

    expect($html)->not->toBeFalse()
        ->and($json)->not->toBeFalse();

    return [$html, $json];
}

// --- Klart när: index.html -------------------------------------------------

it('ett talfält med värdet 12.5 står som 12.5 i index.html, aldrig 12.500000', function () {
    [$account, $user, $container] = talHtmlKontext();

    talHtmlTal(talHtmlItem($container, $account, $user), $account, '12.5', 'Årsmodell');

    [$html] = talHtmlLäs(talHtmlKörExport($container, $user));

    expect($html)->toContain('12.5')
        ->and($html)->not->toContain('12.500000');
});

it('ett talfält med värdet 1985 står som 1985, utan tusentalsavgränsare', function () {
    [$account, $user, $container] = talHtmlKontext();

    talHtmlTal(talHtmlItem($container, $account, $user), $account, '1985', 'Årsmodell');

    [$html] = talHtmlLäs(talHtmlKörExport($container, $user));

    expect($html)->toContain('1985')
        ->and($html)->not->toContain('1985.000000');
});

it('ett seriefält vars senaste värde är 1301.25 står som 1301.25 i index.html', function () {
    [$account, $user, $container] = talHtmlKontext();

    talHtmlSerie(talHtmlItem($container, $account, $user), $account, '1301.25', 'Drifttimmar');

    [$html] = talHtmlLäs(talHtmlKörExport($container, $user));

    expect($html)->toContain('1301.25')
        // Läs inte ihop ett landsneutralt format med pärmens gruppering.
        ->and($html)->not->toContain('1 301.25')
        ->and($html)->not->toContain('1,301.25')
        ->and($html)->not->toContain('1301.250000');
});

// --- Klart när: JSON-exporten är orörd -------------------------------------

it('JSON-filen i samma export har fortfarande 12.500000 för talfältet', function () {
    [$account, $user, $container] = talHtmlKontext();

    talHtmlTal(talHtmlItem($container, $account, $user), $account, '12.5', 'Årsmodell');

    [, $json] = talHtmlLäs(talHtmlKörExport($container, $user));

    $payload = json_decode($json, true);
    $rad = collect($payload['items'][0]['fields'])->firstWhere('label', 'Årsmodell');

    expect($rad['value'])->toBe('12.500000')
        // Den råa strängen står också kvar i JSON-texten.
        ->and($json)->toContain('12.500000');
});
