<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\Export;
use App\Models\Item;
use App\Models\ItemTransaction;
use App\Models\User;
use App\Support\Export\AccountExportBuilder;
use App\Support\Export\BinderBuilder;
use App\Support\Export\ContainerExportBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
 * Issue 605 · M122 Format för tal och datum — datum och beskrivning är
 * frivilliga när en transaktion registreras. Se
 * [[ADR-0114 Format för tal och datum]] § 8 och
 * [[Items och organisation]] § cost_entry.
 *
 * Varje "Klart när"-punkt i issuen har ett namngivet prov här; MCP-ytan
 * prövas i tests/Feature/Mcp/SkrivverktygTest.php.
 */

beforeEach(function (): void {
    Storage::fake('files');
    config(['files.internal_redirect' => false]);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * Ett konto med en medlem, en container och ett item i den.
 *
 * @return array{0: Account, 1: User, 2: array<string, string>, 3: Container, 4: Item}
 */
function frivilligKontext(): array
{
    [$account, $user, $headers] = kontoMedMedlem();
    $container = Container::factory()->for($account, 'account')->create(['name' => 'Båten']);
    $item = Item::factory()->for($container, 'container')->create([
        'name' => 'Motorn',
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);

    return [$account, $user, $headers, $container, $item];
}

/**
 * Den minsta kropp som krävs sedan datum och beskrivning blev frivilliga.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function frivilligKropp(array $overrides = []): array
{
    return array_merge([
        'amount' => '100',
        'currency' => 'SEK',
    ], $overrides);
}

it('post utan incurred_on daterar raden idag i användarens tidszon', function () {
    // Klockan är 20:00 UTC den 2 december; på Nya Zeeland är den redan
    // den 3:e. Datumet ska bli användarens, inte UTC:s (ADR-0114 § 8).
    Carbon::setTestNow(Carbon::parse('2026-12-02 20:00:00', 'UTC'));

    [, $user, $headers, $container, $item] = frivilligKontext();
    $user->timezone = 'Pacific/Auckland';
    $user->save();

    $url = "/api/containers/{$container->ulid}/items/{$item->ulid}/transactions";

    $response = postJson($url, frivilligKropp(), $headers);

    $response->assertCreated();
    expect($response->json('data.incurred_on'))->toBe('2026-12-03');
    expect(ItemTransaction::query()->sole()->incurred_on->toDateString())->toBe('2026-12-03');
});

it('post utan, med null och med bara blank beskrivning lagrar NULL', function () {
    [, , $headers, $container, $item] = frivilligKontext();
    $url = "/api/containers/{$container->ulid}/items/{$item->ulid}/transactions";

    foreach ([frivilligKropp(), frivilligKropp(['description' => null]), frivilligKropp(['description' => '   '])] as $kropp) {
        $response = postJson($url, $kropp, $headers);

        $response->assertCreated();
        expect($response->json('data.description'))->toBeNull();
    }

    expect(ItemTransaction::query()->orderBy('id')->pluck('description')->all())->toBe([null, null, null]);
});

it('patch med description null tömmer beskrivningen och patch med incurred_on null avvisas', function () {
    [, , $headers, $container, $item] = frivilligKontext();
    $kostnad = ItemTransaction::factory()->for($item, 'item')->create([
        'description' => 'Impeller',
        'incurred_on' => '2026-04-12',
        'created_by_account_id' => $container->account_id,
    ]);
    $url = "/api/containers/{$container->ulid}/items/{$item->ulid}/transactions/{$kostnad->ulid}";

    patchJson($url, ['description' => null], $headers)->assertOk();
    expect($kostnad->fresh()->description)->toBeNull();

    // En tom sträng betyder samma sak som null (ADR-0114 § 8).
    patchJson($url, ['description' => 'Ny beskrivning'], $headers)->assertOk();
    patchJson($url, ['description' => ''], $headers)->assertOk();
    expect($kostnad->fresh()->description)->toBeNull();

    // Datumet får bytas men inte tömmas.
    $avvisad = patchJson($url, ['incurred_on' => null], $headers);

    $avvisad->assertUnprocessable();
    expect($avvisad->json('error.code'))->toBe('validation.failed')
        ->and($avvisad->json('error.data.fields'))->toHaveKey('incurred_on');
    expect($kostnad->fresh()->incurred_on->toDateString())->toBe('2026-04-12');
});

it('containerexporten byggs med en transaktion utan beskrivning', function () {
    [, $user, , $container, $item] = frivilligKontext();
    ItemTransaction::factory()->for($item, 'item')->create([
        'description' => null,
        'created_by_account_id' => $container->account_id,
    ]);

    $export = Export::factory()->create([
        'container_id' => $container->id,
        'requested_by_user_id' => $user->id,
    ]);

    $sökväg = app(ContainerExportBuilder::class)->build($export);

    $zip = new ZipArchive;
    expect($zip->open(Storage::disk('files')->path($sökväg)))->toBeTrue();
    $payload = json_decode((string) $zip->getFromName('container.json'), true);
    $zip->close();

    expect($payload['items'][0]['transactions'][0]['description'])->toBeNull();
});

it('kontoexporten byggs med en transaktion utan beskrivning', function () {
    [$account, $user, , $container, $item] = frivilligKontext();
    ItemTransaction::factory()->for($item, 'item')->create([
        'description' => null,
        'created_by_account_id' => $container->account_id,
    ]);

    $export = Export::factory()->account($account)->create([
        'requested_by_user_id' => $user->id,
    ]);

    $sökväg = app(AccountExportBuilder::class)->build($export);

    $zip = new ZipArchive;
    expect($zip->open(Storage::disk('files')->path($sökväg)))->toBeTrue();
    $namn = $zip->getNameIndex(0);
    expect($namn)->toContain('/container.json');
    $payload = json_decode((string) $zip->getFromName($namn), true);
    $zip->close();

    expect($payload['items'][0]['transactions'][0]['description'])->toBeNull();
});

it('pdf-pärmen byggs med en transaktion utan beskrivning', function () {
    [, $user, , $container, $item] = frivilligKontext();
    ItemTransaction::factory()->for($item, 'item')->create([
        'description' => null,
        'created_by_account_id' => $container->account_id,
    ]);

    $export = Export::factory()->create([
        'container_id' => $container->id,
        'requested_by_user_id' => $user->id,
        'kind' => Export::KIND_BINDER,
        'options' => [
            'sections' => ['items'],
            'costs' => true,
            'attachment_mode' => 'link',
            'attachments' => [],
        ],
    ]);

    $sökväg = app(BinderBuilder::class)->build($export);

    expect(Storage::disk('files')->exists($sökväg))->toBeTrue()
        ->and(Storage::disk('files')->size($sökväg))->toBeGreaterThan(0);
});
