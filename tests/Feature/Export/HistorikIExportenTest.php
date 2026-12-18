<?php

use App\Actions\Access\ResolveItemScope;
use App\Actions\Transaction\SyncTransactionAttachments;
use App\Actions\Transaction\SyncTransactionTags;
use App\Jobs\BuildContainerExport;
use App\Models\Account;
use App\Models\Attachment;
use App\Models\Container;
use App\Models\Export;
use App\Models\Item;
use App\Models\ItemTransaction;
use App\Models\ItemVersion;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tag;
use App\Models\User;
use App\Support\Access\ItemScope;
use App\Support\Export\ContainerExportBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/*
 * Issue 538 · Historiken i exporten: item.notes, item_version och
 * item_transaction följer med i container.json och index.html. Tre nya
 * nycklar per item: `notes`, `versions`, `transactions`.
 */

beforeEach(function () {
    Storage::fake('files');
});

/**
 * @return array{0: Container, 1: Account, 2: User}
 */
function exporthistKontext(?int $tak = 3): array
{
    [$account, $user] = kontoMedMedlem();
    $account->forceFill(['versioning_max_versions' => $tak])->save();
    $container = Container::factory()->for($account, 'account')->create();

    return [$container, $account, $user];
}

function exporthistItem(Container $container, Account $account, User $user, array $attribut = []): Item
{
    return Item::factory()->for($container, 'container')->create(array_merge([
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ], $attribut));
}

/**
 * Kör exportjobbet och returnerar [payload, html, zip-text].
 *
 * @return array{0: array<string, mixed>, 1: string, 2: string}
 */
function exporthistKör(Container $container, User $beställare, ?ItemScope $omfång = null): array
{
    if ($omfång !== null) {
        $upplösare = Mockery::mock(ResolveItemScope::class)->makePartial();
        $upplösare->shouldReceive('handle')->andReturn($omfång);
        app()->instance(ResolveItemScope::class, $upplösare);
    }

    $export = Export::factory()->create([
        'container_id' => $container->id,
        'requested_by_user_id' => $beställare->id,
    ]);

    (new BuildContainerExport($export))->handle();
    $export->refresh();

    $zip = new ZipArchive;
    expect($zip->open(Storage::disk('files')->path($export->storage_path)))->toBeTrue();

    $json = $zip->getFromName('container.json');
    $html = $zip->getFromName('index.html');
    $zip->close();

    return [json_decode($json, true), $html, $json.$html];
}

function exporthistVersion(Item $item, string $namn, int $minuterSedan): ItemVersion
{
    return ItemVersion::factory()->create([
        'item_id' => $item->id,
        'name' => $namn,
        'replaced_at' => now()->subMinutes($minuterSedan),
        'created_at' => now()->subMinutes($minuterSedan),
    ]);
}

it('versions bär versionerna nyast först med ItemVersionResources nycklar', function () {
    [$container, $account, $user] = exporthistKontext(3);
    $item = exporthistItem($container, $account, $user);
    $gammal = exporthistVersion($item, 'Gammal', 20);
    $nyare = exporthistVersion($item, 'Nyare', 10);

    [$payload] = exporthistKör($container, $user);
    $versioner = $payload['items'][0]['versions'];

    expect(collect($versioner)->pluck('ulid')->all())->toBe([$nyare->ulid, $gammal->ulid])
        ->and(array_keys($versioner[0]))->toBe([
            'ulid', 'name', 'description', 'notes', 'icon', 'icon_color', 'category',
            'cover', 'tags', 'fields', 'replaced_at', 'replaced_by',
        ]);
});

it('taket begränsar versions, och taket 0 ger en tom lista', function () {
    [$container, $account, $user] = exporthistKontext(1);
    $item = exporthistItem($container, $account, $user);
    exporthistVersion($item, 'Äldst', 30);
    exporthistVersion($item, 'Mitten', 20);
    $nyast = exporthistVersion($item, 'Nyast', 10);

    [$payload] = exporthistKör($container, $user);
    expect(collect($payload['items'][0]['versions'])->pluck('ulid')->all())->toBe([$nyast->ulid]);

    $account->forceFill(['versioning_max_versions' => 0])->save();
    [$payload] = exporthistKör($container->fresh(), $user);
    expect($payload['items'][0]['versions'])->toBe([]);
});

it('transactions bär utgift och intäkt, men inte mjukraderade rader eller konton', function () {
    [$container, $account, $user] = exporthistKontext();
    $item = exporthistItem($container, $account, $user);

    $senare = ItemTransaction::factory()->create([
        'item_id' => $item->id, 'incurred_on' => '2026-05-02', 'kind' => 'income', 'amount' => 250000,
        'currency' => 'EUR', 'description' => 'Såldes',
    ]);
    $tidigare = ItemTransaction::factory()->create([
        'item_id' => $item->id, 'incurred_on' => '2026-05-01', 'kind' => 'expense', 'amount' => 12050,
        'currency' => 'EUR', 'description' => 'Service', 'counterparty' => 'Verkstan',
    ]);
    $raderad = ItemTransaction::factory()->create(['item_id' => $item->id, 'description' => 'Borta']);
    $raderad->delete();

    [$payload] = exporthistKör($container, $user);
    $rader = $payload['items'][0]['transactions'];

    expect(collect($rader)->pluck('ulid')->all())->toBe([$tidigare->ulid, $senare->ulid])
        ->and($rader[0]['amount'])->toBe(12050)
        ->and($rader[0]['incurred_on'])->toBe('2026-05-01')
        ->and($rader[0]['kind'])->toBe('expense')
        ->and($rader[1]['kind'])->toBe('income')
        ->and(array_keys($rader[0]))->toBe([
            'ulid', 'incurred_on', 'kind', 'amount', 'quantity', 'currency',
            'description', 'counterparty', 'attachment_ulids', 'tag_ulids', 'created_at', 'updated_at',
        ]);
});

it('transaktionen bär bilagornas ulid, och de finns bland samma items bilagor', function () {
    [$container, $account, $user] = exporthistKontext();
    $item = exporthistItem($container, $account, $user);

    $zeta = Attachment::factory()->for($item, 'item')->create(['filename' => 'zeta.pdf']);
    $alfa = Attachment::factory()->for($item, 'item')->create(['filename' => 'alfa.pdf']);
    $borta = Attachment::factory()->for($item, 'item')->create(['filename' => 'borta.pdf']);
    $borta->delete();

    $rad = ItemTransaction::factory()->create(['item_id' => $item->id]);
    app(SyncTransactionAttachments::class)->handle($rad, [$zeta->ulid, $alfa->ulid]);

    [$payload] = exporthistKör($container, $user);

    $transaktion = $payload['items'][0]['transactions'][0];
    $förväntade = collect([$zeta->ulid, $alfa->ulid])->sort()->values()->all();

    expect($transaktion['attachment_ulids'])->toBe($förväntade)
        ->and($payload['format_version'])->toBe(1);

    // Varje ULID pekar på en bilaga i SAMMA items `attachments`.
    $bilageUlids = collect($payload['items'][0]['attachments'])->pluck('ulid');

    foreach ($transaktion['attachment_ulids'] as $ulid) {
        expect($bilageUlids)->toContain($ulid);
    }
});

it('notes bär den nuvarande anteckningen och är null utan anteckning', function () {
    [$container, $account, $user] = exporthistKontext();
    exporthistItem($container, $account, $user, ['name' => 'Med', 'notes' => "Rad ett\nRad två"]);
    exporthistItem($container, $account, $user, ['name' => 'Utan', 'notes' => null]);

    [$payload, $html] = exporthistKör($container, $user);
    $efterNamn = collect($payload['items'])->keyBy('name');

    expect($efterNamn['Med']['notes'])->toBe("Rad ett\nRad två")
        ->and($efterNamn['Utan'])->toHaveKey('notes')
        ->and($efterNamn['Utan']['notes'])->toBeNull()
        ->and($html)->toContain('Rad ett');
});

it('en beställare med åtkomst till ett av två items får inget av det andra någonstans i ZIP:en', function () {
    [$container, $account, $user] = exporthistKontext();
    $synligt = exporthistItem($container, $account, $user, ['name' => 'Synligt']);
    $dolt = exporthistItem($container, $account, $user, ['name' => 'Dolt', 'notes' => 'HEMLIG-ANTECKNING']);

    $synligVersion = exporthistVersion($synligt, 'V-synlig', 5);
    $doldVersion = exporthistVersion($dolt, 'V-dold', 5);
    $synligRad = ItemTransaction::factory()->create(['item_id' => $synligt->id]);
    $doldRad = ItemTransaction::factory()->create(['item_id' => $dolt->id]);

    $gäst = User::factory()->create();
    [$payload, , $allt] = exporthistKör($container, $gäst, ItemScope::restricted([$synligt->id => 'read']));

    expect($payload['items'])->toHaveCount(1)
        ->and($payload['items'][0]['versions'][0]['ulid'])->toBe($synligVersion->ulid)
        ->and($payload['items'][0]['transactions'][0]['ulid'])->toBe($synligRad->ulid)
        ->and($allt)->not->toContain($doldVersion->ulid)
        ->and($allt)->not->toContain($doldRad->ulid)
        ->and($allt)->not->toContain('HEMLIG-ANTECKNING');
});

it('index.html visar kostnadstabellen med belopp och valuta och versionerna med vem som ersatte dem', function () {
    [$container, $account, $user] = exporthistKontext();
    $user->forceFill(['name' => 'Ersättar-Eva'])->save();
    $item = exporthistItem($container, $account, $user);

    ItemTransaction::factory()->create([
        'item_id' => $item->id, 'kind' => 'expense', 'amount' => 120050, 'currency' => 'EUR',
        'description' => 'Ny motor', 'counterparty' => 'Motorbolaget',
    ]);
    ItemTransaction::factory()->create([
        'item_id' => $item->id, 'kind' => 'income', 'amount' => 5000, 'currency' => 'EUR', 'description' => 'Pant',
    ]);
    ItemVersion::factory()->create([
        'item_id' => $item->id, 'name' => 'Gamla namnet', 'description' => 'Gamla texten',
        'replaced_by_user_id' => $user->id, 'replaced_at' => now()->subHour(),
    ]);

    [, $html] = exporthistKör($container, $user);

    expect($html)->toContain('Finances')
        ->and($html)->toContain('Expense')
        ->and($html)->toContain('Income')
        ->and($html)->toContain('Ny motor')
        ->and($html)->toContain('Motorbolaget')
        ->and($html)->toContain('1200.50 EUR')
        ->and($html)->toContain('Version history')
        ->and($html)->toContain('Replaced by')
        ->and($html)->toContain('Ersättar-Eva')
        ->and($html)->toContain('Gamla namnet')
        ->and($html)->toContain('Gamla texten');
});

it('en tom lista ritar ingen rubrik', function () {
    [$container, $account, $user] = exporthistKontext();
    exporthistItem($container, $account, $user);

    [, $html] = exporthistKör($container, $user);

    expect($html)->not->toContain('Version history')
        ->and($html)->not->toContain('Finances');
});

it('antalet frågor växer inte med antalet items, versioner och rader', function () {
    $fyll = function (int $antal): array {
        [$container, $account, $user] = exporthistKontext(5);

        for ($i = 0; $i < $antal; $i++) {
            $item = exporthistItem($container, $account, $user, ['notes' => 'n'.$i]);
            exporthistVersion($item, 'a'.$i, 20);
            exporthistVersion($item, 'b'.$i, 10);
            ItemTransaction::factory()->count(2)->create(['item_id' => $item->id]);
        }

        $export = Export::factory()->create([
            'container_id' => $container->id,
            'requested_by_user_id' => $user->id,
        ]);

        return [$export];
    };

    [$liten] = $fyll(2);
    [$stor] = $fyll(5);

    DB::flushQueryLog();
    DB::enableQueryLog();
    (new BuildContainerExport($liten))->handle();
    $frågorLiten = count(DB::getQueryLog());

    DB::flushQueryLog();
    (new BuildContainerExport($stor))->handle();
    $frågorStor = count(DB::getQueryLog());

    expect($frågorStor)->toBe($frågorLiten);
});

it('kontoexportens containermappar bär versions, transactions och notes', function () {
    [$container, $account, $user] = exporthistKontext();
    $item = exporthistItem($container, $account, $user, ['notes' => 'Kontoanteckning']);
    exporthistVersion($item, 'Kontoversion', 5);
    $bilaga = Attachment::factory()->for($item, 'item')->create();
    $rad = ItemTransaction::factory()->create(['item_id' => $item->id]);
    app(SyncTransactionAttachments::class)->handle($rad, [$bilaga->ulid]);

    $zipFil = tempnam(sys_get_temp_dir(), 'kx');
    $zip = new ZipArchive;
    $zip->open($zipFil, ZipArchive::OVERWRITE);
    app(ContainerExportBuilder::class)
        ->addContainerTo($zip, Container::query()->with(ContainerExportBuilder::CONTAINER_RELATIONS)->find($container->id), ItemScope::unrestricted('owner'), $user, 'containers/x/');
    $zip->close();

    $läs = new ZipArchive;
    $läs->open($zipFil);
    $payload = json_decode($läs->getFromName('containers/x/container.json'), true);
    $läs->close();
    File::delete($zipFil);

    expect($payload['items'][0]['notes'])->toBe('Kontoanteckning')
        ->and($payload['items'][0]['versions'])->toHaveCount(1)
        ->and($payload['items'][0]['transactions'])->toHaveCount(1)
        ->and($payload['items'][0]['transactions'][0]['attachment_ulids'])->toBe([$bilaga->ulid]);
});

it('texterna lovar inte längre history', function () {
    $intro = __('ui.export.intro');
    $artikel = File::get(base_path('lang/en/help/articles/can-i-export-my-data.md'));

    expect(strtolower($intro))->not->toContain('history')
        ->and(strtolower($artikel))->not->toContain('history')
        ->and($artikel)->toContain('- Costs and income');
});

it('transaktionen bär tag_ulids som pekar på taggar i exportens tags, också för ett begränsat omfång', function (bool $begränsat) {
    [$container, $account, $user] = exporthistKontext();
    $item = exporthistItem($container, $account, $user);

    // Taggarna sitter bara på transaktionen, inte på något item.
    $ett = Tag::factory()->for($container, 'container')->create(['name' => 'Ett']);
    $två = Tag::factory()->for($container, 'container')->create(['name' => 'Två']);
    $borta = Tag::factory()->for($container, 'container')->create(['name' => 'Borta']);

    $rad = ItemTransaction::factory()->create(['item_id' => $item->id, 'container_id' => $container->id]);
    app(SyncTransactionTags::class)->handle($rad, [$två->ulid, $ett->ulid, $borta->ulid]);
    $borta->delete();

    [$payload] = exporthistKör($container, $user, $begränsat ? ItemScope::restricted([$item->id => 'read']) : null);

    $förväntade = collect([$ett->ulid, $två->ulid])->sort()->values()->all();

    expect($payload['items'][0]['transactions'][0]['tag_ulids'])->toBe($förväntade)
        ->and(collect($payload['tags'])->pluck('ulid')->sort()->values()->all())->toBe($förväntade)
        ->and($payload['format_version'])->toBe(1);
})->with([false, true]);

it('exporten följer planens tak när kontots sparade värde ligger över', function () {
    [$container, $account, $user] = exporthistKontext();
    $account->forceFill(['versioning_max_versions' => 20])->save();
    Subscription::factory()
        ->for($account, 'account')
        ->for(Plan::query()->where('code', 'pro')->firstOrFail(), 'plan')
        ->create();

    $item = exporthistItem($container, $account, $user);

    for ($i = 0; $i < 12; $i++) {
        exporthistVersion($item, 'Version '.($i + 1), 30 - $i);
    }

    [$payload] = exporthistKör($container->fresh(), $user);

    expect($payload['items'][0]['versions'])->toHaveCount(10);
});
