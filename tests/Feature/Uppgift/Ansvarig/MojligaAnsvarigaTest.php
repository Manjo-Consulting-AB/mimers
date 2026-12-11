<?php

use App\Actions\Inbox\ResolveInbox;
use App\Actions\Schedule\ListAssignableUsers;
use App\Models\Account;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\ItemLink;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/*
 * Issue 2309 · M149 · Vilka som får vara ansvariga för en uppgift — se
 * App\Actions\Schedule\ListAssignableUsers och
 * [[ADR-0123 Ansvarig för en uppgift]] § 4 och § 12.
 *
 * Varje "Klart när"-punkt om vilka som är möjliga motsvaras av ett namngivet
 * test här. Grinden är densamma som för att bocka av uppgiften:
 * `ResolveItemScope` mot uppgiftens item på `AccessLevel::WRITE`.
 *
 * kontoMedMedlem() är den delade hjälparen i
 * tests/Support/Testhjalpare.php. De tre mojlig*() nedan är filens egna.
 */

/**
 * Ett ägarkonto med en person, en container och ett item.
 *
 * @return array{0: Account, 1: User, 2: Container, 3: Item}
 */
function mojligGrund(): array
{
    [$account, $owner] = kontoMedMedlem();
    $container = Container::factory()->for($account, 'account')->create();
    $item = Item::factory()->for($container, 'container')->create();

    return [$account, $owner, $container, $item];
}

/**
 * En container_access-rad med valfri itemavgränsning, utgång och
 * återkallelse. `beviljaAccess()` i den delade hjälparen täcker den
 * container-breda raden; den här behöver `item_id` också.
 */
function mojligAccess(
    Container $container,
    User|Account $grantee,
    string $level,
    string $kind,
    ?Item $item = null,
    ?Carbon $expiresAt = null,
    ?Carbon $revokedAt = null,
): ContainerAccess {
    return ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'item_id' => $item?->id,
        'grantee_type' => $grantee instanceof User ? 'user' : 'account',
        'grantee_id' => $grantee->id,
        'level' => $level,
        'kind' => $kind,
        'expires_at' => $expiresAt,
        'revoked_at' => $revokedAt,
        'granted_by_user_id' => User::factory()->create()->id,
    ]);
}

function mojligLista(Item $item): array
{
    return app(ListAssignableUsers::class)->handle($item)->pluck('id')->all();
}

it('kolumnen är nullbar med FK mot user och index, och assignee() ger personen', function () {
    [, , , $item] = mojligGrund();

    $kolumn = collect(Schema::getColumns('schedule'))->firstWhere('name', 'assignee_user_id');
    expect($kolumn['nullable'])->toBeTrue();

    $index = collect(Schema::getIndexes('schedule'))
        ->first(fn (array $index): bool => $index['columns'] === ['assignee_user_id']);
    expect($index)->not->toBeNull();

    $nyckel = collect(Schema::getForeignKeys('schedule'))->firstWhere('columns', ['assignee_user_id']);
    expect($nyckel)->not->toBeNull()
        ->and($nyckel['foreign_table'])->toBe('user')
        ->and($nyckel['on_delete'])->toBe('restrict');

    $person = User::factory()->create();
    $schema = Schedule::factory()->for($item, 'item')->create([
        'assignee_user_id' => $person->id,
    ]);

    expect($schema->assignee->is($person))->toBeTrue();
});

it('ägerkontots användare är möjliga', function () {
    [$account, $owner, , $item] = mojligGrund();

    $medlem = User::factory()->create();
    $account->users()->attach($medlem, ['role' => 'member']);

    expect(mojligLista($item))->toContain($owner->id, $medlem->id);
});

it('en user-medlem med write är möjlig', function () {
    [, , $container, $item] = mojligGrund();

    $person = User::factory()->create();
    mojligAccess($container, $person, 'write', 'member');

    expect(mojligLista($item))->toContain($person->id)
        ->and(app(ListAssignableUsers::class)->allows($item, $person))->toBeTrue();
});

it('en managed-rad (account) med delete är möjlig', function () {
    [, , $container, $item] = mojligGrund();

    [$managed] = kontoMedMedlem();
    $person = User::factory()->create();
    $managed->users()->attach($person, ['role' => 'member']);

    mojligAccess($container, $managed, 'delete', 'managed');

    expect(mojligLista($item))->toContain($person->id);
});

it('en gäst med write är möjlig', function () {
    [, , $container, $item] = mojligGrund();

    $gäst = User::factory()->create();
    mojligAccess($container, $gäst, 'write', 'guest', expiresAt: now()->addDay());

    expect(mojligLista($item))->toContain($gäst->id);
});

it('en medlem med read eller create är inte möjlig', function () {
    [, , $container, $item] = mojligGrund();

    $läser = User::factory()->create();
    $skapar = User::factory()->create();
    mojligAccess($container, $läser, 'read', 'member');
    mojligAccess($container, $skapar, 'create', 'member');

    $lista = mojligLista($item);

    expect($lista)->not->toContain($läser->id, $skapar->id);
});

it('en återkallad rad gör personen omöjlig', function () {
    [, , $container, $item] = mojligGrund();

    $person = User::factory()->create();
    mojligAccess($container, $person, 'write', 'member', revokedAt: now());

    expect(mojligLista($item))->not->toContain($person->id);
});

it('en utgången gäst är inte möjlig', function () {
    [, , $container, $item] = mojligGrund();

    $gäst = User::factory()->create();
    mojligAccess($container, $gäst, 'write', 'guest', expiresAt: now()->subMinute());

    expect(mojligLista($item))->not->toContain($gäst->id)
        ->and(app(ListAssignableUsers::class)->allows($item, $gäst))->toBeFalse();
});

it('en itemavgränsad rad på ett syskonitem når inte itemet', function () {
    [, , $container, $item] = mojligGrund();

    $syskon = Item::factory()->for($container, 'container')->create();
    $person = User::factory()->create();
    mojligAccess($container, $person, 'write', 'member', item: $syskon);

    expect(mojligLista($item))->not->toContain($person->id);
});

it('en itemavgränsad rad på en förälder når ett barnitem', function () {
    [, , $container, $item] = mojligGrund();

    $förälder = Item::factory()->for($container, 'container')->create();
    ItemLink::factory()->create([
        'from_item_id' => $förälder->id,
        'to_item_id' => $item->id,
        'relation' => 'parent',
    ]);

    $person = User::factory()->create();
    mojligAccess($container, $person, 'write', 'member', item: $förälder);

    expect(mojligLista($item))->toContain($person->id)
        ->and(app(ListAssignableUsers::class)->allows($item, $person))->toBeTrue();
});

it('ett inbox-item ger en tom lista', function () {
    [, $person] = kontoMedMedlem();
    $item = app(ResolveInbox::class)->handle($person);

    expect(mojligLista($item))->toBe([])
        ->and(app(ListAssignableUsers::class)->allows($item, $person))->toBeFalse();
});

it('listan sorteras på name och sedan id', function () {
    [, , $container, $item] = mojligGrund();

    $zed = User::factory()->create(['name' => 'Zed']);
    $annaFörst = User::factory()->create(['name' => 'Anna']);
    $annaSedan = User::factory()->create(['name' => 'Anna']);

    mojligAccess($container, $zed, 'write', 'member');
    mojligAccess($container, $annaSedan, 'write', 'member');
    mojligAccess($container, $annaFörst, 'write', 'member');

    $ids = mojligLista($item);

    expect(array_search($annaFörst->id, $ids, true))
        ->toBeLessThan(array_search($annaSedan->id, $ids, true))
        ->and(array_search($annaSedan->id, $ids, true))
        ->toBeLessThan(array_search($zed->id, $ids, true));
});
