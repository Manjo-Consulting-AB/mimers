<?php

use App\Actions\Access\LeaveContainer;
use App\Actions\Access\RevokeContainerAccess;
use App\Actions\Access\UpdateContainerAccess;
use App\Actions\Account\DeleteAccount;
use App\Actions\Inbox\SendToInbox;
use App\Actions\Item\MoveItem;
use App\Actions\OwnershipTransfer\AcceptOwnershipTransfer;
use App\Actions\Schedule\MoveSchedule;
use App\Actions\User\DeleteUser;
use App\Models\Account;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\ItemLink;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/*
 * Issue 2309 · M149 · Nollställningen av en ansvarig som tappat `write` —
 * se App\Actions\Schedule\ReleaseUnreachableAssignees och
 * [[ADR-0123 Ansvarig för en uppgift]] § 8 och § 12.
 *
 * Varje väg som kan ta bort någons `write` har ett test. I varje fall finns
 * också en ansvarig som fortfarande når `write`, och hon står kvar — det är
 * skillnaden mellan att nollställa rätt rad och att nollställa alla.
 *
 * Ändringen går genom modellen, så `updated_at` följer med, och
 * revisionsloggen får en `schedule.updated`-rad utan notis (§ 9). Raden
 * prövas inte här; den hör till revisionssviten.
 *
 * kontoMedMedlem() och skapaÄgarbyteRad() är delade hjälpare i
 * tests/Support/Testhjalpare.php. De två noll*() nedan är filens egna.
 */

/**
 * Ett ägarkonto med en person, en container och ett item.
 *
 * @return array{0: Account, 1: User, 2: Container, 3: Item}
 */
function nollGrund(): array
{
    [$account, $owner] = kontoMedMedlem();
    $container = Container::factory()->for($account, 'account')->create();
    $item = Item::factory()->for($container, 'container')->create();

    return [$account, $owner, $container, $item];
}

/**
 * En container_access-rad med valfri itemavgränsning.
 */
function nollAccess(
    Container $container,
    User|Account $grantee,
    string $level,
    string $kind,
    ?Item $item = null,
): ContainerAccess {
    return ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'item_id' => $item?->id,
        'grantee_type' => $grantee instanceof User ? 'user' : 'account',
        'grantee_id' => $grantee->id,
        'level' => $level,
        'kind' => $kind,
        'expires_at' => null,
        'revoked_at' => null,
        'granted_by_user_id' => User::factory()->create()->id,
    ]);
}

function nollSchema(Item $item, User $assignee): Schedule
{
    return Schedule::factory()->for($item, 'item')->create([
        'assignee_user_id' => $assignee->id,
    ]);
}

it('en ansvarig nollställs när åtkomsten återkallas, och en som behåller write står kvar', function () {
    [, $owner, $container, $item] = nollGrund();

    $tappar = User::factory()->create();
    $access = nollAccess($container, $tappar, 'write', 'member');
    $schema = nollSchema($item, $tappar);

    $behåller = User::factory()->create();
    nollAccess($container, $behåller, 'write', 'member');
    $kvar = nollSchema($item, $behåller);

    app(RevokeContainerAccess::class)->handle($owner, $container, $access);

    expect($schema->fresh()->assignee_user_id)->toBeNull()
        ->and($kvar->fresh()->assignee_user_id)->toBe($behåller->id);
});

it('en ansvarig nollställs när åtkomsten sänks till read, och en som behåller write står kvar', function () {
    [, $owner, $container, $item] = nollGrund();

    $tappar = User::factory()->create();
    $access = nollAccess($container, $tappar, 'write', 'member');
    $schema = nollSchema($item, $tappar);

    $behåller = User::factory()->create();
    nollAccess($container, $behåller, 'write', 'member');
    $kvar = nollSchema($item, $behåller);

    app(UpdateContainerAccess::class)->handle($container, $access, ['level' => 'read'], $owner);

    expect($schema->fresh()->assignee_user_id)->toBeNull()
        ->and($kvar->fresh()->assignee_user_id)->toBe($behåller->id);
});

it('en ansvarig nollställs när personen lämnar containern, och en som behåller write står kvar', function () {
    [, , $container, $item] = nollGrund();

    $lämnar = User::factory()->create();
    nollAccess($container, $lämnar, 'write', 'member');
    $schema = nollSchema($item, $lämnar);

    $behåller = User::factory()->create();
    nollAccess($container, $behåller, 'write', 'member');
    $kvar = nollSchema($item, $behåller);

    app(LeaveContainer::class)->handle($lämnar, $container);

    expect($schema->fresh()->assignee_user_id)->toBeNull()
        ->and($kvar->fresh()->assignee_user_id)->toBe($behåller->id);
});

it('en ansvarig nollställs när containern byter ägare, och en som behåller write står kvar', function () {
    [, $säljare, $container, $item] = nollGrund();

    $tappar = User::factory()->create();
    nollAccess($container, $tappar, 'write', 'member');
    $schema = nollSchema($item, $tappar);

    // Säljaren behåller `write` genom den kvarhållna åtkomsten.
    $kvar = nollSchema($item, $säljare);

    [$köpare] = kontoMedMedlem();
    $transfer = skapaÄgarbyteRad($container, [
        'to_account_id' => $köpare->id,
        'to_email' => null,
        'retain_access_level' => 'write',
    ]);

    app(AcceptOwnershipTransfer::class)->handle($transfer, $köpare);

    expect($schema->fresh()->assignee_user_id)->toBeNull()
        ->and($kvar->fresh()->assignee_user_id)->toBe($säljare->id);
});

it('en ansvarig nollställs när ett undantaget item lyfts ut till säljarens container', function () {
    [, $säljare, $container] = nollGrund();

    $undantaget = Item::factory()->for($container, 'container')->create();

    // Hon nådde itemet genom en grant i den gamla containern. Den nya
    // containern ägs av säljaren och har inga åtkomstrader, så granten når
    // henne inte längre — nollställningen ska ske i ägarbytets transaktion,
    // inte först vid timsvepet.
    $tappar = User::factory()->create();
    nollAccess($container, $tappar, 'write', 'member', item: $undantaget);
    $schema = nollSchema($undantaget, $tappar);

    // Säljaren äger den nya containern och når allt i den — hon står kvar.
    $kvar = nollSchema($undantaget, $säljare);

    [$köpare] = kontoMedMedlem();
    $transfer = skapaÄgarbyteRad($container, [
        'to_account_id' => $köpare->id,
        'to_email' => null,
        'excluded_item_ids' => [$undantaget->ulid],
    ]);

    app(AcceptOwnershipTransfer::class)->handle($transfer, $köpare);

    expect($schema->fresh()->assignee_user_id)->toBeNull()
        ->and($kvar->fresh()->assignee_user_id)->toBe($säljare->id);
});

it('en ansvarig nollställs när itemet flyttas ut ur hennes itemavgränsade omfång', function () {
    [, $owner, $container] = nollGrund();

    $förälder = Item::factory()->for($container, 'container')->create();
    $barn = Item::factory()->for($container, 'container')->create();
    ItemLink::factory()->create([
        'from_item_id' => $förälder->id,
        'to_item_id' => $barn->id,
        'relation' => 'parent',
    ]);

    $tappar = User::factory()->create();
    nollAccess($container, $tappar, 'write', 'member', item: $förälder);
    $schema = nollSchema($barn, $tappar);

    // Ägaren når allt och står kvar oavsett var itemet hamnar.
    $kvar = nollSchema($barn, $owner);

    app(MoveItem::class)->handle($barn, null, $förälder, $owner);

    expect($schema->fresh()->assignee_user_id)->toBeNull()
        ->and($kvar->fresh()->assignee_user_id)->toBe($owner->id);
});

it('en ansvarig nollställs även när omfånget memoiserats före flytten', function () {
    [, $owner, $container] = nollGrund();

    $förälder = Item::factory()->for($container, 'container')->create();
    $barn = Item::factory()->for($container, 'container')->create();
    ItemLink::factory()->create([
        'from_item_id' => $förälder->id,
        'to_item_id' => $barn->id,
        'relation' => 'parent',
    ]);

    // Aktören har containerbred `create` och en itemgrant `write` på
    // föräldern. Hon når barnet bara genom den granten, är ansvarig för en
    // uppgift på det — och flyttar det till toppnivån.
    $aktör = User::factory()->create();
    nollAccess($container, $aktör, 'create', 'member');
    nollAccess($container, $aktör, 'write', 'member', item: $förälder);
    $schema = nollSchema($barn, $aktör);

    // ItemMoveController::authorizeMove() prövar `update` på itemet innan
    // MoveItem körs, och den prövningen memoiserar aktörens omfång med
    // grafen FÖRE flytten. Nollställningen måste tömma memon före sin egen
    // prövning, annars läser den det inaktuella svaret och låter henne stå
    // kvar som ansvarig.
    expect(Gate::forUser($aktör)->allows('update', $barn))->toBeTrue();

    app(MoveItem::class)->handle($barn, null, $förälder, $owner);

    expect($schema->fresh()->assignee_user_id)->toBeNull();
});

it('en ansvarig nollställs när schemat flyttas till ett item hon inte når', function () {
    [, $owner, $container, $item] = nollGrund();

    $annat = Item::factory()->for($container, 'container')->create();

    $tappar = User::factory()->create();
    nollAccess($container, $tappar, 'write', 'member', item: $item);
    $schema = nollSchema($item, $tappar);

    $kvar = nollSchema($item, $owner);

    app(MoveSchedule::class)->handle($schema, $annat, $owner);

    expect($schema->fresh()->assignee_user_id)->toBeNull()
        ->and($kvar->fresh()->assignee_user_id)->toBe($owner->id);
});

it('en ansvarig nollställs när uppgiften skickas till inboxen', function () {
    [, $owner, $container, $item] = nollGrund();

    $person = User::factory()->create();
    nollAccess($container, $person, 'write', 'member');
    $schema = nollSchema($item, $person);

    app(SendToInbox::class)->schedule($schema, $owner);

    expect($schema->fresh()->assignee_user_id)->toBeNull();
});

it('en ansvarig nollställs när kontot med account-raden raderas, och en som behåller write står kvar', function () {
    [, $owner, $container, $item] = nollGrund();

    [$managed] = kontoMedMedlem();
    $person = User::factory()->create();
    $managed->users()->attach($person, ['role' => 'member']);
    nollAccess($container, $managed, 'delete', 'managed');
    $schema = nollSchema($item, $person);

    $kvar = nollSchema($item, $owner);

    app(DeleteAccount::class)->handle($managed, DeleteAccount::REASON_OWNER_DELETED);

    expect($schema->fresh()->assignee_user_id)->toBeNull()
        ->and($kvar->fresh()->assignee_user_id)->toBe($owner->id);
});

it('DeleteUser nollställer kolumnen och schemat står kvar', function () {
    [, , $container, $item] = nollGrund();

    $person = User::factory()->create();
    nollAccess($container, $person, 'write', 'member');
    $schema = nollSchema($item, $person);

    app(DeleteUser::class)->handle($person);

    expect(Schedule::withTrashed()->whereKey($schema->id)->exists())->toBeTrue()
        ->and($schema->fresh()->assignee_user_id)->toBeNull()
        ->and(User::query()->whereKey($person->id)->exists())->toBeFalse();
});
