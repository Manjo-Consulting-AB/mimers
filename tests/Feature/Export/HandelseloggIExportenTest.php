<?php

use App\Actions\Access\ResolveItemScope;
use App\Jobs\BuildContainerExport;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Export;
use App\Models\Item;
use App\Models\SecurityLog;
use App\Models\User;
use App\Support\Access\ItemScope;
use App\Support\Export\ContainerExportBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/*
 * M111 · Händelseloggen i exporten: `events` i container.json och ett avsnitt
 * i index.html, med läsregeln från ListAuditEvents.
 */

beforeEach(function () {
    Storage::fake('files');
});

/** @return array{0: Container, 1: Account, 2: User} */
function hlKontext(): array
{
    [$account, $user] = kontoMedMedlem();
    $container = Container::factory()->for($account, 'account')->create();

    return [$container, $account, $user];
}

function hlItem(Container $container, Account $account, User $user, array $attribut = []): Item
{
    return Item::factory()->for($container, 'container')->create(array_merge([
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ], $attribut));
}

function hlRad(Container $container, Account $account, ?User $user, ?Item $item, int $minuterSedan, string $action = 'item.updated'): AuditLog
{
    return AuditLog::factory()->create([
        'action' => $action,
        'container_id' => $container->id,
        'account_id' => $account->id,
        'user_id' => $user?->id,
        'item_id' => $item?->id,
        'created_at' => Carbon::now()->subMinutes($minuterSedan),
    ]);
}

/** @return array{0: array<string, mixed>, 1: string, 2: string} */
function hlKör(Container $container, User $beställare, ?ItemScope $omfång = null): array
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
    $namn = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $namn[] = $zip->getNameIndex($i);
    }
    $zip->close();

    return [json_decode($json, true), $html, $json.$html.implode("\n", $namn)];
}

it('events bär varje rad nyast först i PresentAuditEvents form plus item_ulid', function () {
    [$container, $account, $user] = hlKontext();
    $item = hlItem($container, $account, $user, ['name' => 'Pumpen']);
    $gammal = hlRad($container, $account, $user, $item, 30);
    $ny = hlRad($container, $account, $user, null, 5, 'container.updated');

    [$payload] = hlKör($container, $user);

    expect($payload['events'])->toHaveCount(2)
        ->and($payload['events'][0]['ulid'])->toBe($ny->ulid)
        ->and($payload['events'][0]['item_ulid'])->toBeNull()
        ->and($payload['events'][1]['ulid'])->toBe($gammal->ulid)
        ->and($payload['events'][1]['item_ulid'])->toBe($item->ulid)
        ->and($payload['events'][1]['item'])->toBe('Pumpen')
        ->and(array_keys($payload['events'][1]))->toBe(['ulid', 'action', 'created_at', 'user', 'agent', 'item', 'container', 'changed', 'item_ulid'])
        ->and($payload['format_version'])->toBe(1);
});

it('fler än hundra rader följer alla med', function () {
    [$container, $account, $user] = hlKontext();

    for ($i = 0; $i < 101; $i++) {
        hlRad($container, $account, $user, null, $i + 1, 'container.updated');
    }

    [$payload] = hlKör($container, $user);

    expect($payload['events'])->toHaveCount(101);
});

it('en omfångsbegränsad beställare får bara sina egna rader inom omfånget', function () {
    [$container, $account, $user] = hlKontext();
    $synligt = hlItem($container, $account, $user, ['name' => 'Synligt']);
    $dolt = hlItem($container, $account, $user, ['name' => 'Dolt']);
    $gäst = User::factory()->create();
    ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'item_id' => $synligt->id,
        'grantee_type' => 'user',
        'grantee_id' => $gäst->id,
        'level' => 'read',
        'kind' => 'guest',
        'granted_by_user_id' => $user->id,
    ]);

    $egen = hlRad($container, $account, $gäst, $synligt, 5);
    $egenDold = hlRad($container, $account, $gäst, $dolt, 6);
    $annans = hlRad($container, $account, $user, $synligt, 7);

    [$payload, , $allt] = hlKör($container, $gäst);

    expect(array_column($payload['events'], 'ulid'))->toBe([$egen->ulid])
        ->and($allt)->not->toContain($egenDold->ulid)
        ->and($allt)->not->toContain($annans->ulid);
});

it('inget ur security_log står i ZIP:en', function () {
    [$container, $account, $user] = hlKontext();
    hlRad($container, $account, $user, null, 5, 'container.updated');
    $säkerhet = SecurityLog::factory()->create(['user_id' => $user->id, 'action' => 'login.sentinel-xyz']);

    [$payload, , $allt] = hlKör($container, $user);

    expect($payload['events'])->toHaveCount(1)
        ->and($allt)->not->toContain('login.sentinel-xyz');
});

it('events finns som tom lista och index.html ritar ingen rubrik', function () {
    [$container, , $user] = hlKontext();

    [$payload, $html] = hlKör($container, $user);

    expect($payload)->toHaveKey('events')
        ->and($payload['events'])->toBe([])
        ->and($html)->not->toContain('<h2>'.__('export.history').'</h2>');
});

it('index.html visar meningen med användarens namn, itemets namn och reserven för ett raderat item', function () {
    [$container, $account, $user] = hlKontext();
    $item = hlItem($container, $account, $user, ['name' => 'Pumpen']);
    hlRad($container, $account, $user, $item, 5, 'item.created');
    $raderat = hlItem($container, $account, $user, ['name' => 'Borta']);
    hlRad($container, $account, $user, $raderat, 10, 'item.created');
    $raderat->forceDelete();

    [, $html] = hlKör($container, $user);

    expect($html)->toContain('<h2>'.__('export.history').'</h2>')
        ->and($html)->toContain(e(__('ui.audit.action.item.created', ['user' => $user->name, 'item' => 'Pumpen'])))
        ->and($html)->toContain(e(__('ui.audit.action.item.created', ['user' => $user->name, 'item' => __('ui.audit.fallback.item')])));
});

it('utan beställare är events en tom lista', function () {
    [$container, , $user] = hlKontext();
    $zip = new ZipArchive;
    $fil = tempnam(sys_get_temp_dir(), 'he');
    $zip->open($fil, ZipArchive::OVERWRITE);
    app(ContainerExportBuilder::class)
        ->addContainerTo($zip, Container::query()->with(ContainerExportBuilder::CONTAINER_RELATIONS)->find($container->id), ItemScope::unrestricted('owner'), null, 'c/');
    $zip->close();
    $läs = new ZipArchive;
    $läs->open($fil);
    $payload = json_decode($läs->getFromName('c/container.json'), true);
    $läs->close();
    File::delete($fil);

    expect($payload['events'])->toBe([]);
});

it('kontoexportens containermapp bär events', function () {
    [$container, $account, $user] = hlKontext();
    $rad = hlRad($container, $account, $user, null, 5, 'container.updated');

    $fil = tempnam(sys_get_temp_dir(), 'he');
    $zip = new ZipArchive;
    $zip->open($fil, ZipArchive::OVERWRITE);
    app(ContainerExportBuilder::class)
        ->addContainerTo($zip, Container::query()->with(ContainerExportBuilder::CONTAINER_RELATIONS)->find($container->id), ItemScope::unrestricted('owner'), $user, 'containers/x/');
    $zip->close();
    $läs = new ZipArchive;
    $läs->open($fil);
    $payload = json_decode($läs->getFromName('containers/x/container.json'), true);
    $läs->close();
    File::delete($fil);

    expect(array_column($payload['events'], 'ulid'))->toBe([$rad->ulid]);
});

it('antalet frågor växer inte med antalet rader', function () {
    $fyll = function (int $antal): Export {
        [$container, $account, $user] = hlKontext();
        $item = hlItem($container, $account, $user);

        for ($i = 0; $i < $antal; $i++) {
            hlRad($container, $account, $user, $i % 2 === 0 ? $item : null, $i + 1);
        }

        return Export::factory()->create([
            'container_id' => $container->id,
            'requested_by_user_id' => $user->id,
        ]);
    };

    $liten = $fyll(2);
    $stor = $fyll(12);

    DB::flushQueryLog();
    DB::enableQueryLog();
    (new BuildContainerExport($liten))->handle();
    $frågorLiten = count(DB::getQueryLog());

    DB::flushQueryLog();
    (new BuildContainerExport($stor))->handle();
    $frågorStor = count(DB::getQueryLog());

    expect($frågorStor)->toBe($frågorLiten);
});

it('intro och hjälpartikeln nämner händelseloggen', function () {
    $artikel = File::get(base_path('lang/en/help/articles/can-i-export-my-data.md'));

    expect(__('ui.export.intro'))->toContain('event log')
        ->and($artikel)->toContain('event log');
});
