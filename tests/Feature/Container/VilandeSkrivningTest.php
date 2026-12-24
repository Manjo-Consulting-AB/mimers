<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Plan\DormantContainers;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\deleteJson;

/*
 * Issue 879 · Vilande containrar får inte ändras, se [[ADR-0138 Vilande
 * containrar]] § 3 och 6. Regeln bor i App\Support\Plan\DormantContainers;
 * här prövas bara att behörigheterna läser den. Hjälparna har prefixet
 * `vilskr`.
 */

beforeEach(function () {
    DormantContainers::flush();
});

afterEach(function () {
    DormantContainers::flush();
});

/**
 * Ett Free-konto med en aktiv (äldst) och en vilande container.
 *
 * @return array{0: Account, 1: User, 2: array<string, string>, 3: Container, 4: Container}
 */
function vilskrKonto(): array
{
    [$konto, $user, $headers] = kontoMedMedlem();
    $aktiv = Container::factory()->for($konto, 'account')->create(['created_at' => now()->subDays(2)]);
    $vilande = Container::factory()->for($konto, 'account')->create(['created_at' => now()->subDay()]);

    return [$konto, $user, $headers, $aktiv, $vilande];
}

/**
 * @param  array<string, string>  $headers
 */
function vilskrSom(array $headers): TestCase
{
    return medToken(substr($headers['Authorization'], 7));
}

function vilskrItem(Container $container): Item
{
    return Item::factory()->for($container, 'container')->create(['name' => 'Motorn']);
}

it('nekar skapande och ändring i en vilande container med container.dormant och går igenom i den aktiva', function () {
    [$konto, , $headers, $aktiv, $vilande] = vilskrKonto();
    $item = vilskrItem($vilande);

    $rader = [
        ['post', "/api/containers/{$vilande->ulid}/items", ['name' => 'Ny', 'account' => $konto->ulid]],
        ['patch', "/api/containers/{$vilande->ulid}/items/{$item->ulid}", ['name' => 'Ändrad']],
        ['post', "/api/containers/{$vilande->ulid}/tags", ['name' => 'Tagg']],
        ['post', "/api/containers/{$vilande->ulid}/categories", ['name' => 'Kategori']],
        ['patch', "/api/containers/{$vilande->ulid}", ['name' => 'Nytt namn']],
    ];

    foreach ($rader as [$metod, $url, $kropp]) {
        $svar = vilskrSom($headers)->json($metod, $url, $kropp);

        expect($svar->status())->toBe(403, "{$metod} {$url} ".$svar->getContent());
        expect($svar->json('error.code'))->toBe('container.dormant');
        expect($svar->getContent())->toContain('"data":{}');
    }

    expect($item->refresh()->name)->toBe('Motorn');

    // Den aktiva containern på samma konto påverkas inte.
    vilskrSom($headers)->postJson("/api/containers/{$aktiv->ulid}/items", ['name' => 'Ny', 'account' => $konto->ulid])->assertCreated();
});

it('nekar varje skrivande containerbehörighet men släpper igenom de oförändrade', function () {
    [, $user, , , $vilande] = vilskrKonto();
    $gate = Gate::forUser($user);

    foreach (['update', 'createItem', 'manageAccess', 'manageAgentRules', 'transfer'] as $förmåga) {
        expect($gate->allows($förmåga, $vilande))->toBeFalse($förmåga);
    }

    foreach (['view', 'delete', 'viewAccesses', 'viewTransfers', 'viewAuditLog', 'revokeAccess', 'emptyTrash'] as $förmåga) {
        expect($gate->allows($förmåga, $vilande))->toBeTrue($förmåga);
    }

    $item = vilskrItem($vilande);

    expect($gate->allows('create', $item))->toBeFalse()
        ->and($gate->allows('update', $item))->toBeFalse()
        ->and($gate->allows('view', $item))->toBeTrue()
        ->and($gate->allows('delete', $item))->toBeTrue();
});

it('låter ägaren radera objekt och hela containern, och återställa ett raderat objekt', function () {
    [, , $headers, , $vilande] = vilskrKonto();
    $item = vilskrItem($vilande);

    vilskrSom($headers)->deleteJson("/api/containers/{$vilande->ulid}/items/{$item->ulid}")->assertNoContent();
    expect(Item::query()->whereKey($item->id)->exists())->toBeFalse();

    vilskrSom($headers)
        ->postJson("/api/containers/{$vilande->ulid}/trash/restore", ['type' => 'item', 'ulid' => $item->ulid])
        ->assertSuccessful();
    expect(Item::query()->whereKey($item->id)->exists())->toBeTrue();

    vilskrSom($headers)->deleteJson("/api/containers/{$vilande->ulid}")->assertSuccessful();
    expect(Container::query()->whereKey($vilande->id)->exists())->toBeFalse();
});

it('låter en mottagare med delete radera och nekar en med läsrätt', function () {
    [, , , , $vilande] = vilskrKonto();
    $item = vilskrItem($vilande);
    [, $raderare] = kontoMedMedlem();
    [, $läsare] = kontoMedMedlem();
    beviljaAccess($vilande, $raderare, 'delete', 'member');
    beviljaAccess($vilande, $läsare, 'read', 'member');

    somAnvandare($läsare);
    deleteJson("/api/containers/{$vilande->ulid}/items/{$item->ulid}")->assertForbidden();
    expect(Item::query()->whereKey($item->id)->exists())->toBeTrue();

    somAnvandare($raderare);
    deleteJson("/api/containers/{$vilande->ulid}/items/{$item->ulid}")->assertNoContent();
    expect(Item::query()->whereKey($item->id)->exists())->toBeFalse();
});

it('nekar en flytt i en vilande container men inte i den aktiva', function () {
    [, , $headers, $aktiv, $vilande] = vilskrKonto();
    $a = vilskrItem($vilande);
    $b = vilskrItem($vilande);
    $c = vilskrItem($aktiv);
    $d = vilskrItem($aktiv);

    $svar = vilskrSom($headers)->postJson("/api/containers/{$vilande->ulid}/items/{$a->ulid}/move", ['to_parent' => $b->ulid]);
    expect($svar->status())->toBe(403)->and($svar->json('error.code'))->toBe('container.dormant');

    // Till toppnivån nekas också: createItem på containern.
    vilskrSom($headers)->postJson("/api/containers/{$vilande->ulid}/items/{$a->ulid}/move", ['to_parent' => null])->assertForbidden();

    vilskrSom($headers)->postJson("/api/containers/{$aktiv->ulid}/items/{$c->ulid}/move", ['to_parent' => $d->ulid])->assertNoContent();
});

it('låter exporten beställas och listas', function () {
    Queue::fake();
    [, , $headers, , $vilande] = vilskrKonto();

    vilskrSom($headers)->postJson("/api/containers/{$vilande->ulid}/exports")->assertStatus(202);
    vilskrSom($headers)->getJson("/api/containers/{$vilande->ulid}/exports")->assertOk();
});

it('låter allt ändras igen efter en uppgradering', function () {
    [$konto, , $headers, , $vilande] = vilskrKonto();
    $kropp = ['name' => 'Ny', 'account' => $konto->ulid];

    vilskrSom($headers)->postJson("/api/containers/{$vilande->ulid}/items", $kropp)->assertForbidden();

    Subscription::factory()->for($konto)->for(Plan::query()->where('code', 'pro')->firstOrFail())->create(['status' => 'active']);
    DormantContainers::flush();

    vilskrSom($headers)->postJson("/api/containers/{$vilande->ulid}/items", $kropp)->assertCreated();
});

it('ger MCP-agenten container.dormant med hint men släpper igenom läsning och radering', function () {
    config(['mcp.enabled' => true]);
    mcpSakerstallNycklar();
    sättPlangräns('pro', 'containers', 1);

    [$agent, $token] = mcpAgentMedToken();
    $aktiv = mcpEgenContainer($agent);
    $aktiv->forceFill(['created_at' => now()->subDays(2)])->save();
    $vilande = mcpEgenContainer($agent);
    $vilande->forceFill(['created_at' => now()->subDay()])->save();
    DormantContainers::flush();

    $item = vilskrItem($vilande);

    $fel = mcpFel(mcpVerktyg($token, 'items_update', ['item' => $item->ulid, 'name' => 'Ändrad']));
    expect($fel['code'])->toBe('container.dormant')
        ->and($fel['hint'])->toBe('This container is paused because the owner\'s plan includes fewer containers. You can read it, but not change it.')
        ->and($item->refresh()->name)->toBe('Motorn');

    expect(mcpFel(mcpVerktyg($token, 'items_create', ['container' => $vilande->ulid, 'name' => 'Ny']))['code'])->toBe('container.dormant');

    mcpResultat(mcpVerktyg($token, 'items_get', ['item' => $item->ulid]));

    mcpResultat(mcpVerktyg($token, 'items_delete', ['item' => $item->ulid]));
    expect(Item::query()->whereKey($item->id)->exists())->toBeFalse();
});
