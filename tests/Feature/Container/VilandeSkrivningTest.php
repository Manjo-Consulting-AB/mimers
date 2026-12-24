<?php

use App\Models\Account;
use App\Models\Attachment;
use App\Models\Category;
use App\Models\Container;
use App\Models\Export;
use App\Models\Item;
use App\Models\ItemTransaction;
use App\Models\Loan;
use App\Models\Plan;
use App\Models\Schedule;
use App\Models\Subscription;
use App\Models\Tag;
use App\Models\User;
use App\Support\Plan\DormantContainers;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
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

function vilskrBilaga(Item $item, Account $konto, User $user): Attachment
{
    return papperskorgsBilaga($item, $konto, $user);
}

function vilskrNekad($svar, string $vad): void
{
    expect($svar->status())->toBe(403, $vad.' '.$svar->getContent());
    expect($svar->json('error.code'))->toBe('container.dormant', $vad);
    expect($svar->getContent())->toContain('"data":{}');
}

it('nekar skapande och ändring av varje slag i API:et, en rad per slag', function () {
    [$konto, $user, $headers, , $vilande] = vilskrKonto();
    $item = vilskrItem($vilande);
    $schema = Schedule::factory()->for($item, 'item')->create();
    $kostnad = ItemTransaction::factory()->for($item, 'item')->create();
    $lan = Loan::factory()->for($item, 'item')->create();
    $bilaga = vilskrBilaga($item, $konto, $user);
    $kategori = Category::factory()->for($vilande, 'container')->create(['name' => 'K']);
    $tagg = Tag::factory()->for($vilande, 'container')->create(['name' => 'T']);
    [, $mottagare] = kontoMedMedlem();
    $access = beviljaAccess($vilande, $mottagare, 'read', 'member');
    [, $ny] = kontoMedMedlem();
    $c = "/api/containers/{$vilande->ulid}";
    $i = "{$c}/items/{$item->ulid}";

    $rader = [
        'objekt skapa' => ['post', "{$c}/items", ['name' => 'Ny', 'account' => $konto->ulid]],
        'objekt ändra' => ['patch', $i, ['name' => 'Ändrad']],
        'uppgift skapa' => ['post', "{$i}/schedules", forekomstSchemaKropp()],
        'uppgift ändra' => ['patch', "{$i}/schedules/{$schema->ulid}", ['title' => 'Ändrad']],
        'kostnad skapa' => ['post', "{$i}/transactions", ['amount' => '10.00', 'currency' => 'EUR']],
        'kostnad ändra' => ['patch', "{$i}/transactions/{$kostnad->ulid}", ['description' => 'x']],
        'bilaga skapa' => ['post', "{$i}/attachments", ['account' => $konto->ulid, 'file' => UploadedFile::fake()->create('a.pdf', 1)]],
        'utlåning skapa' => ['post', "{$i}/loans", ['borrower_name' => 'Kalle', 'lent_at' => '2027-01-01']],
        'utlåning ändra' => ['patch', "{$i}/loans/{$lan->ulid}", ['borrower_name' => 'Pelle']],
        'kategori skapa' => ['post', "{$c}/categories", ['name' => 'Ny']],
        'kategori ändra' => ['patch', "{$c}/categories/{$kategori->ulid}", ['name' => 'Ny']],
        'kategori ta bort' => ['delete', "{$c}/categories/{$kategori->ulid}", []],
        'tagg skapa' => ['post', "{$c}/tags", ['name' => 'Ny']],
        'tagg ändra' => ['patch', "{$c}/tags/{$tagg->ulid}", ['name' => 'Ny']],
        'tagg ta bort' => ['delete', "{$c}/tags/{$tagg->ulid}", []],
        'delning bevilja' => ['post', "{$c}/accesses", ['grantee_type' => 'user', 'grantee' => $ny->ulid, 'level' => 'read', 'kind' => 'member']],
        'delning ändra' => ['patch', "{$c}/accesses/{$access->ulid}", ['level' => 'write']],
    ];

    foreach ($rader as $vad => [$metod, $url, $kropp]) {
        vilskrNekad(vilskrSom($headers)->json($metod, $url, $kropp), $vad);
    }

    expect(Category::query()->whereKey($kategori->id)->exists())->toBeTrue()
        ->and(Tag::query()->whereKey($tagg->id)->exists())->toBeTrue();
});

it('nekar skrivning på webben med 403 för objekt, uppgift, bilaga och delning', function () {
    [$konto, $user, , , $vilande] = vilskrKonto();
    $item = vilskrItem($vilande);
    $schema = Schedule::factory()->for($item, 'item')->create();
    [, $mottagare] = kontoMedMedlem();
    $access = beviljaAccess($vilande, $mottagare, 'read', 'member');
    $c = "/containers/{$vilande->ulid}";
    $i = "{$c}/items/{$item->ulid}";

    actingAs($user)->postJson("{$c}/items", ['name' => 'Ny', 'account' => $konto->ulid])->assertForbidden();
    actingAs($user)->patchJson($i, ['name' => 'Ändrad'])->assertForbidden();
    actingAs($user)->postJson("{$i}/schedules", forekomstSchemaKropp())->assertForbidden();
    actingAs($user)->postJson("{$i}/attachments", ['account' => $konto->ulid, 'file' => UploadedFile::fake()->create('a.pdf', 1)])->assertForbidden();
    actingAs($user)->patchJson("{$c}/accesses/{$access->ulid}", ['level' => 'write'])->assertForbidden();

    expect($item->refresh()->name)->toBe('Motorn')->and($schema->refresh()->title)->not->toBe('Ändrad');
});

it('låter ägaren radera bilaga, uppgift, kostnad och utlåning', function () {
    [$konto, $user, $headers, , $vilande] = vilskrKonto();
    $item = vilskrItem($vilande);
    $i = "/api/containers/{$vilande->ulid}/items/{$item->ulid}";
    $schema = Schedule::factory()->for($item, 'item')->create();
    $kostnad = ItemTransaction::factory()->for($item, 'item')->create();
    $lan = Loan::factory()->for($item, 'item')->create();
    $bilaga = vilskrBilaga($item, $konto, $user);

    vilskrSom($headers)->deleteJson("{$i}/attachments/{$bilaga->ulid}")->assertSuccessful();
    vilskrSom($headers)->deleteJson("{$i}/schedules/{$schema->ulid}")->assertSuccessful();
    vilskrSom($headers)->deleteJson("{$i}/transactions/{$kostnad->ulid}")->assertSuccessful();
    vilskrSom($headers)->deleteJson("{$i}/loans/{$lan->ulid}")->assertSuccessful();
});

it('låter en delete-mottagare radera en bilaga och nekar en läsmottagare', function () {
    [$konto, $user, , , $vilande] = vilskrKonto();
    $item = vilskrItem($vilande);
    $bilaga = vilskrBilaga($item, $konto, $user);
    [, $raderare] = kontoMedMedlem();
    [, $läsare] = kontoMedMedlem();
    beviljaAccess($vilande, $raderare, 'delete', 'member');
    beviljaAccess($vilande, $läsare, 'read', 'member');
    $url = "/api/containers/{$vilande->ulid}/items/{$item->ulid}/attachments/{$bilaga->ulid}";

    somAnvandare($läsare);
    deleteJson($url)->assertForbidden();

    somAnvandare($raderare);
    deleteJson($url)->assertSuccessful();
});

it('nekar flytt av objekt, uppgift och bilaga från och till en vilande container', function () {
    [$konto, $user, $headers, $aktiv, $vilande] = vilskrKonto();
    $vItem = vilskrItem($vilande);
    $v2Item = vilskrItem($vilande);
    $aItem = vilskrItem($aktiv);
    $a2Item = vilskrItem($aktiv);
    $vSchema = Schedule::factory()->for($vItem, 'item')->create();
    $aSchema = Schedule::factory()->for($aItem, 'item')->create();
    $aSchema2 = Schedule::factory()->for($aItem, 'item')->create();
    $vBilaga = vilskrBilaga($vItem, $konto, $user);
    $aBilaga = vilskrBilaga($aItem, $konto, $user);
    $aBilaga2 = vilskrBilaga($aItem, $konto, $user);
    $v = "/api/containers/{$vilande->ulid}/items/{$vItem->ulid}";
    $a = "/api/containers/{$aktiv->ulid}/items/{$aItem->ulid}";

    // Objekt: flytten sker inom en container; i den vilande nekas den, i den aktiva går den igenom.
    vilskrNekad(vilskrSom($headers)->postJson("{$v}/move", ['to_parent' => $v2Item->ulid]), 'objekt vilande');
    vilskrSom($headers)->postJson("{$a}/move", ['to_parent' => $a2Item->ulid])->assertNoContent();

    // Uppgift: ut nekas via moveFrom, in nekas via create på målet.
    vilskrNekad(vilskrSom($headers)->postJson("{$v}/schedules/{$vSchema->ulid}/move", ['target' => $aItem->ulid]), 'uppgift ut');
    vilskrNekad(vilskrSom($headers)->postJson("{$a}/schedules/{$aSchema->ulid}/move", ['target' => $vItem->ulid]), 'uppgift in');
    vilskrNekad(vilskrSom($headers)->postJson("{$v}/schedules/{$vSchema->ulid}/inbox"), 'uppgift till inbox');
    vilskrSom($headers)->postJson("{$a}/schedules/{$aSchema2->ulid}/move", ['target' => $a2Item->ulid])->assertSuccessful();

    // Bilaga på samma sätt.
    vilskrNekad(vilskrSom($headers)->postJson("{$v}/attachments/{$vBilaga->ulid}/move", ['target' => $aItem->ulid]), 'bilaga ut');
    vilskrNekad(vilskrSom($headers)->postJson("{$a}/attachments/{$aBilaga->ulid}/move", ['target' => $vItem->ulid]), 'bilaga in');
    vilskrNekad(vilskrSom($headers)->postJson("{$v}/attachments/{$vBilaga->ulid}/inbox"), 'bilaga till inbox');
    vilskrSom($headers)->postJson("{$a}/attachments/{$aBilaga2->ulid}/move", ['target' => $a2Item->ulid])->assertSuccessful();

    expect($vSchema->refresh()->item_id)->toBe($vItem->id)
        ->and($vBilaga->refresh()->item_id)->toBe($vItem->id);
});

it('nekar flytt av uppgift och bilaga ut ur en vilande container på webben', function () {
    [$konto, $user, , $aktiv, $vilande] = vilskrKonto();
    $vItem = vilskrItem($vilande);
    $aItem = vilskrItem($aktiv);
    $schema = Schedule::factory()->for($vItem, 'item')->create();
    $bilaga = vilskrBilaga($vItem, $konto, $user);
    $v = "/containers/{$vilande->ulid}/items/{$vItem->ulid}";

    actingAs($user)->postJson("{$v}/schedules/{$schema->ulid}/move", ['target' => $aItem->ulid])->assertForbidden();
    actingAs($user)->postJson("{$v}/schedules/{$schema->ulid}/inbox")->assertForbidden();
    actingAs($user)->postJson("{$v}/attachments/{$bilaga->ulid}/move", ['target' => $aItem->ulid])->assertForbidden();
    actingAs($user)->postJson("{$v}/attachments/{$bilaga->ulid}/inbox")->assertForbidden();
});

it('låter en raderad bilaga återställas ur papperskorgen', function () {
    [$konto, $user, $headers, , $vilande] = vilskrKonto();
    $item = vilskrItem($vilande);
    $bilaga = vilskrBilaga($item, $konto, $user);
    $bilaga->delete();

    vilskrSom($headers)
        ->postJson("/api/containers/{$vilande->ulid}/trash/restore", ['type' => 'attachment', 'ulid' => $bilaga->ulid])
        ->assertSuccessful();
    expect(Attachment::query()->whereKey($bilaga->id)->exists())->toBeTrue();
});

it('låter en färdig export hämtas', function () {
    Storage::fake('files');
    config(['files.internal_redirect' => false]);
    [, $user, , , $vilande] = vilskrKonto();
    $export = Export::factory()->create([
        'container_id' => $vilande->id,
        'requested_by_user_id' => $user->id,
        'status' => Export::STATUS_READY,
        'expires_at' => now()->addDays(7),
    ]);
    $export->storage_path = 'exports/'.$vilande->ulid.'/'.$export->ulid.'.zip';
    $export->byte_size = 3;
    $export->save();
    Storage::disk('files')->put($export->storage_path, 'zip');

    $svar = actingAs($user)->get("/exports/{$export->ulid}/download");
    $svar->assertOk();
    expect($svar->streamedContent())->toBe('zip');
});
