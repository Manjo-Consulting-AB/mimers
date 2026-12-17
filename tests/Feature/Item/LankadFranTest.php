<?php

// rott-pa-basen: issue 2486 (M167), ny testfil — ingen befintlig test rörs.

use App\Actions\Item\FindItemBacklinks;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

/*
 * M167 · issue 2486 · [[ADR-0127 Anteckningens verktyg]] § 5. Kortet
 * *Linked from*: åtkomsten är SearchAccessibleItems::query()s, och ett item
 * läsaren inte når varken syns, räknas eller påverkar `more`.
 */

/** @return array{0: User, 1: Container, 2: Item} */
function lankadBas(): array
{
    [$konto, $anvandare] = kontoMedMedlem();
    $container = Container::factory()->for($konto, 'account')->create();

    return [$anvandare, $container, lankadItem($container, 'Mål')];
}

function lankadItem(Container $container, string $namn, array $attribut = []): Item
{
    return Item::factory()->for($container, 'container')->create([
        'name' => $namn,
        'created_by_user_id' => User::factory()->create()->id,
        'created_by_account_id' => $container->account_id,
        ...$attribut,
    ]);
}

function lankadNamn(Item $mal, User $lasare): array
{
    return array_column(app(FindItemBacklinks::class)->handle($mal, $lasare)['items'], 'name');
}

it('listar items vars anteckning eller beskrivning länkar hit', function () {
    [$anvandare, $container, $mal] = lankadBas();

    lankadItem($container, 'Från anteckning', ['notes' => "Se [x](item:{$mal->ulid})"]);
    lankadItem($container, 'Från beskrivning', ['description' => "/containers/{$container->ulid}/items/{$mal->ulid}"]);
    lankadItem($container, 'Orelaterad', ['notes' => 'inget']);

    expect(lankadNamn($mal, $anvandare))->toBe(['Från anteckning', 'Från beskrivning']);
});

it('utesluter itemet självt, mjukraderade items och items i mjukraderad container', function () {
    [$anvandare, $container, $mal] = lankadBas();
    $mal->update(['notes' => "[själv](item:{$mal->ulid})"]);

    lankadItem($container, 'Raderad', ['notes' => "item:{$mal->ulid}"])->delete();
    $annan = Container::factory()->for($container->account, 'account')->create();
    lankadItem($annan, 'I raderad container', ['notes' => "item:{$mal->ulid}"]);
    $annan->delete();
    lankadItem($container, 'Synlig', ['notes' => "item:{$mal->ulid}"]);

    expect(lankadNamn($mal, $anvandare))->toBe(['Synlig']);
});

it('visar eller räknar inte items i ett annat konto', function () {
    [$anvandare, $container, $mal] = lankadBas();
    [$annatKonto] = kontoMedMedlem();
    $annan = Container::factory()->for($annatKonto, 'account')->create();

    foreach (range(1, 25) as $i) {
        lankadItem($annan, "Främmande {$i}", ['notes' => "item:{$mal->ulid}"]);
    }

    $svar = app(FindItemBacklinks::class)->handle($mal, $anvandare);

    expect($svar)->toBe(['items' => [], 'more' => false]);
});

it('hoppar över items utanför en begränsad grant', function () {
    [, $container, $mal] = lankadBas();
    [, $mottagare] = kontoMedMedlem();
    $synlig = lankadItem($container, 'Synlig', ['notes' => "item:{$mal->ulid}"]);
    lankadItem($container, 'Dold', ['notes' => "item:{$mal->ulid}"]);

    $grant = beviljaAccess($container, $mottagare, 'read', 'guest');
    ContainerAccess::query()->whereKey($grant->id)->update(['item_id' => $synlig->id]);

    expect(lankadNamn($mal, $mottagare))->toBe(['Synlig']);
});

it('hoppar över en container som kräver tvåfaktor när läsaren saknar det', function () {
    [$anvandare, $container, $mal] = lankadBas();
    [$konto] = kontoMedMedlem();
    $last = Container::factory()->for($konto, 'account')->create(['require_two_factor' => true]);
    beviljaAccess($last, $anvandare, 'read', 'guest');
    lankadItem($last, 'Låst', ['notes' => "item:{$mal->ulid}"]);

    expect(lankadNamn($mal, $anvandare))->toBe([]);
});

it('ger 20 rader och more när det finns 21 länkande items', function () {
    [$anvandare, $container, $mal] = lankadBas();

    foreach (range(1, 21) as $i) {
        lankadItem($container, sprintf('Källa %02d', $i), ['notes' => "item:{$mal->ulid}"]);
    }

    $svar = app(FindItemBacklinks::class)->handle($mal, $anvandare);

    expect($svar['items'])->toHaveCount(20)
        ->and($svar['more'])->toBeTrue()
        ->and($svar['items'][0])->toBe([
            'ulid' => $svar['items'][0]['ulid'],
            'name' => 'Källa 01',
            'container' => ['ulid' => $container->ulid, 'name' => $container->name],
        ]);
});

it('skickar backlinks på sidan och frågorna växer inte med antalet', function () {
    withoutVite();
    Carbon::setTestNow('2026-12-17 12:00:00');
    [$anvandare, $container, $mal] = lankadBas();

    $fragor = function () use ($anvandare, $container, $mal): int {
        $antal = 0;
        DB::listen(function () use (&$antal): void {
            $antal++;
        });
        actingAs($anvandare)->get("/containers/{$container->ulid}/items/{$mal->ulid}")->assertOk();

        return $antal;
    };

    lankadItem($container, 'Första', ['notes' => "item:{$mal->ulid}"]);
    $fragor();
    $fore = $fragor();

    foreach (range(1, 8) as $i) {
        lankadItem($container, "Fler {$i}", ['notes' => "item:{$mal->ulid}"]);
    }
    $efter = $fragor();

    expect($efter)->toBe($fore);

    actingAs($anvandare)->get("/containers/{$container->ulid}/items/{$mal->ulid}")
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Containers/Items/Show')
            ->has('backlinks.items', 9)
            ->where('backlinks.more', false));

    Carbon::setTestNow();
});
