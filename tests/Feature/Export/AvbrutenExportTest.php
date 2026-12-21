<?php

use App\Console\PurgesExpiredExports;
use App\Jobs\BuildAccountExport;
use App\Jobs\BuildContainerExport;
use App\Models\Container;
use App\Models\Export;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\postJson;

/*
 * Issue 2624 · En export som avbryts mitt i bygget blir `failed` — jobbens
 * failed() och timsvepet i PurgesExpiredExports.
 */

beforeEach(function () {
    Storage::fake('files');
});

/**
 * @return array{0: mixed, 1: mixed, 2: array<string, string>, 3: Container}
 */
function avbrutenKontext(): array
{
    [$account, $user, $headers] = kontoMedMedlem();
    $container = Container::factory()->for($account, 'account')->create();

    return [$account, $user, $headers, $container];
}

function avbrutenRad(Container $container, string $status, int $timmarGammal = 0): Export
{
    $export = Export::factory()->create([
        'container_id' => $container->id,
        'status' => $status,
    ]);

    $tid = now()->subHours($timmarGammal);
    DB::table((new Export)->getTable())->where('id', $export->id)->update(['created_at' => $tid, 'updated_at' => $tid]);

    return $export->refresh();
}

it('sätter en running-rad failed och tar bort .part när containerjobbet avbryts', function () {
    [, , , $container] = avbrutenKontext();
    $export = avbrutenRad($container, Export::STATUS_RUNNING);
    $part = 'exports/'.$container->ulid.'/'.$export->ulid.'.zip.part';
    Storage::disk('files')->put($part, 'halv');

    (new BuildContainerExport($export))->failed(new RuntimeException('timeout'));

    $export->refresh();
    expect($export->status)->toBe(Export::STATUS_FAILED)
        ->and($export->failure_reason)->toBe('timeout');
    Storage::disk('files')->assertMissing($part);
});

it('sätter en running-rad failed och tar bort .part när kontojobbet avbryts', function () {
    [$konto] = kontoMedMedlem();
    $export = Export::factory()->account($konto)->create(['status' => Export::STATUS_RUNNING]);
    $part = 'exports/account-'.$konto->ulid.'/'.$export->ulid.'.zip.part';
    Storage::disk('files')->put($part, 'halv');

    (new BuildAccountExport($export))->failed(null);

    $export->refresh();
    expect($export->status)->toBe(Export::STATUS_FAILED)
        ->and($export->failure_reason)->toBe('Jobbet avbröts.');
    Storage::disk('files')->assertMissing($part);
});

it('ändrar inte en rad som redan är ready', function () {
    [, , , $container] = avbrutenKontext();
    $export = avbrutenRad($container, Export::STATUS_READY);

    (new BuildContainerExport($export))->failed(new RuntimeException('sent'));

    expect($export->refresh()->status)->toBe(Export::STATUS_READY)
        ->and($export->failure_reason)->toBeNull();
});

it('sätter gamla running- och pending-rader failed i svepet', function () {
    [, , , $container] = avbrutenKontext();
    $running = avbrutenRad($container, Export::STATUS_RUNNING, 3);
    $pending = avbrutenRad($container, Export::STATUS_PENDING, 25);

    expect((new PurgesExpiredExports)->handle())->toBe(0);

    foreach ([$running, $pending] as $rad) {
        expect($rad->refresh()->status)->toBe(Export::STATUS_FAILED)
            ->and($rad->failure_reason)->toBe('Exporten avbröts och markerades av gallringen.');
    }
});

it('lämnar en running-rad på 1 timme och en pending-rad på 23 timmar', function () {
    // vakt: negativt prov, en rad inom gränsen får inte fällas av svepet
    [, , , $container] = avbrutenKontext();
    $running = avbrutenRad($container, Export::STATUS_RUNNING, 1);
    $pending = avbrutenRad($container, Export::STATUS_PENDING, 23);

    (new PurgesExpiredExports)->handle();

    expect($running->refresh()->status)->toBe(Export::STATUS_RUNNING)
        ->and($pending->refresh()->status)->toBe(Export::STATUS_PENDING);
});

it('går att beställa en ny export efter svepet', function () {
    Queue::fake();
    [, , $headers, $container] = avbrutenKontext();
    avbrutenRad($container, Export::STATUS_RUNNING, 3);

    postJson("/api/containers/{$container->ulid}/exports", [], $headers)->assertStatus(422);

    (new PurgesExpiredExports)->handle();

    postJson("/api/containers/{$container->ulid}/exports", [], $headers)->assertStatus(202);
});
