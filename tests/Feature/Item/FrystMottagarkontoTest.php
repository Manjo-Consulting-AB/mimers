<?php

use App\Actions\Access\ResolveItemScope;
use App\Models\Account;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\User;
use App\Support\Access\AccessLevel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/*
 * Åtkomst som ett konto fått ger bara läsning så länge mottagarkontot är
 * fryst — på items som på containrar. Se ResolveItemScope regel 5.
 */

/**
 * En ägd container med ett item och ett barn, samt en person i ett
 * mottagarkonto med angiven frysning.
 *
 * @return array{0: Container, 1: Item, 2: Item, 3: User, 4: Account}
 */
function frystMottagare(array $kontoAttribut): array
{
    $container = Container::factory()->create();
    $item = Item::factory()->for($container, 'container')->create();
    $barn = Item::factory()->for($container, 'container')->create();
    DB::table('item_link')->insert([
        'from_item_id' => $item->id,
        'to_item_id' => $barn->id,
        'relation' => 'parent',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $konto = Account::factory()->create($kontoAttribut);
    $person = User::factory()->create();
    $konto->users()->attach($person, ['role' => 'member']);

    return [$container, $item, $barn, $person->fresh(), $konto];
}

function frystItemRad(Container $container, Item $item, Account|User $mottagare, string $nivå): ContainerAccess
{
    $rad = beviljaAccess($container, $mottagare, $nivå, 'managed');
    $rad->forceFill(['item_id' => $item->id])->save();

    return $rad;
}

dataset('frysta konton', [
    'read_only' => [['status' => 'read_only']],
    'closed' => [['status' => 'closed']],
    'bekräftat dödsfall' => [['deceased_status' => 'confirmed']],
]);

it('nekar skrivning på item men släpper läsning när mottagarkontot är fryst', function (array $attribut) {
    [$container, $item, , $person, $konto] = frystMottagare($attribut);
    beviljaAccess($container, $konto, 'write', 'managed');

    expect(Gate::forUser($person)->allows('view', $item))->toBeTrue()
        ->and(Gate::forUser($person)->allows('update', $item))->toBeFalse();
})->with('frysta konton');

it('nekar delete på item vid en delete-rad på itemet och på dess barn', function () {
    [$container, $item, $barn, $person, $konto] = frystMottagare(['status' => 'read_only']);
    frystItemRad($container, $item, $konto, 'delete');

    foreach ([$item, $barn] as $mål) {
        expect(Gate::forUser($person)->allows('view', $mål))->toBeTrue()
            ->and(Gate::forUser($person)->allows('update', $mål))->toBeFalse()
            ->and(Gate::forUser($person)->allows('delete', $mål))->toBeFalse();
    }
});

// vakt: raden till personen själv gav full nivå redan före ändringen och ska fortsätta göra det
it('ger fortfarande skrivrätt via en rad till personen själv', function () {
    [$container, $item, , $person] = frystMottagare(['status' => 'read_only']);
    beviljaAccess($container, $person, 'write', 'member');

    expect(Gate::forUser($person)->allows('update', $item))->toBeTrue();
});

// vakt: den aktiva kontots rad vann redan före ändringen; sänkningen före max() får inte ändra det
it('låter det aktiva kontots nivå gälla fullt ut', function () {
    [$container, $item, , $person, $fruset] = frystMottagare(['status' => 'read_only']);
    $aktivt = Account::factory()->create();
    $aktivt->users()->attach($person, ['role' => 'member']);
    beviljaAccess($container, $fruset, 'delete', 'managed');
    beviljaAccess($container, $aktivt, 'write', 'managed');

    $person = $person->fresh();

    expect(Gate::forUser($person)->allows('update', $item))->toBeTrue();
});

it('ger nivån read för det frysta kontots rad direkt i ResolveItemScope', function () {
    [$container, $item, $barn, $person, $konto] = frystMottagare(['status' => 'closed']);
    beviljaAccess($container, $konto, 'write', 'managed');

    $scope = app(ResolveItemScope::class)->handle($person, $container);

    expect($scope->allows($item->id, AccessLevel::READ))->toBeTrue()
        ->and($scope->allows($item->id, AccessLevel::WRITE))->toBeFalse()
        ->and($scope->allows($barn->id, AccessLevel::WRITE))->toBeFalse();
});

it('sänker även en itemrad i ResolveItemScope', function () {
    [$container, $item, $barn, $person, $konto] = frystMottagare(['status' => 'read_only']);
    frystItemRad($container, $item, $konto, 'delete');

    $scope = app(ResolveItemScope::class)->handle($person, $container);

    expect($scope->allows($barn->id, AccessLevel::READ))->toBeTrue()
        ->and($scope->allows($barn->id, AccessLevel::WRITE))->toBeFalse();
});

it('har ingen egen isFrozen kvar i policyerna', function () {
    foreach (['ContainerPolicy', 'ItemPolicy', 'AccountPolicy'] as $fil) {
        expect(file_get_contents(base_path("app/Policies/{$fil}.php")))
            ->not->toContain('function isFrozen');
    }
});
