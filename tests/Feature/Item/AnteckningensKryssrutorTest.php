<?php

use App\Actions\Item\RenderItemNotes;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\User;

use function Pest\Laravel\actingAs;

/*
 * M167 · issue 2485 — kryssrutor i anteckningen, [[ADR-0127 Anteckningens
 * verktyg]] § 4 och [[ADR-0066 Itemets anteckning]] § 10.
 *
 * Hjälparna har prefixet `kryssruta`. kontoMedMedlem() är en global
 * testhjälpare.
 */

/**
 * @return array{0: User, 1: Container, 2: Item}
 */
function kryssrutaItem(string $anteckning): array
{
    [$konto, $anvandare] = kontoMedMedlem();
    $container = Container::factory()->for($konto, 'account')->create();
    $item = Item::factory()->for($container, 'container')->create([
        'name' => 'Motorn',
        'notes' => $anteckning,
        'created_by_user_id' => $anvandare->id,
        'created_by_account_id' => $container->account_id,
    ]);

    return [$anvandare, $container, $item];
}

function kryssrutaSatt(User $anvandare, Container $container, Item $item, mixed $index, bool $checked)
{
    return actingAs($anvandare)->patchJson(
        "/containers/{$container->ulid}/items/{$item->ulid}/notes/tasks",
        ['index' => $index, 'checked' => $checked],
    );
}

function kryssrutaMottagare(Container $container): User
{
    $mottagare = User::factory()->create();

    ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'item_id' => null,
        'grantee_type' => 'user',
        'grantee_id' => $mottagare->id,
        'level' => 'read',
        'kind' => 'guest',
        'granted_by_user_id' => User::factory()->create()->id,
    ]);

    return $mottagare;
}

it('ritar data-task-index från 0 med disabled kvar, också för pärmen', function () {
    $text = "- [ ] a\n- [x] b\n\n- [ ] c";

    foreach (['handle', 'handleForExport'] as $metod) {
        $html = (new RenderItemNotes)->{$metod}($text);

        expect($html)->toContain('<input checked="" disabled="" type="checkbox" data-task-index="1">')
            ->and($html)->toContain('disabled="" type="checkbox" data-task-index="0"')
            ->and($html)->toContain('data-task-index="2"')
            ->and($html)->not->toContain('data-task-index="3"');
    }

    // Räknaren börjar om för varje ritning.
    expect((new RenderItemNotes)->handle('- [ ] x'))->toContain('data-task-index="0"');
});

it('byter rätt rad i två listor, nästlad lista, citat och numrerad lista', function () {
    $text = "- [ ] a\n  - [ ] b\n\n> - [ ] c\n\n1. [ ] d\n2) [x] e\n\n* [ ] f";
    [$anvandare, $container, $item] = kryssrutaItem($text);

    kryssrutaSatt($anvandare, $container, $item, 1, true)->assertOk();
    expect($item->fresh()->notes)->toBe("- [ ] a\n  - [x] b\n\n> - [ ] c\n\n1. [ ] d\n2) [x] e\n\n* [ ] f");

    kryssrutaSatt($anvandare, $container, $item, 2, true)->assertOk();
    kryssrutaSatt($anvandare, $container, $item, 3, true)->assertOk();
    kryssrutaSatt($anvandare, $container, $item, 4, false)->assertOk();
    kryssrutaSatt($anvandare, $container, $item, 5, true)->assertOk();

    expect($item->fresh()->notes)->toBe("- [ ] a\n  - [x] b\n\n> - [x] c\n\n1. [x] d\n2) [ ] e\n\n* [x] f");
});

it('räknar inte en ruta i ett kodblock och rör den inte', function () {
    $text = "```\n- [ ] kod\n```\n\n- [ ] riktig";
    [$anvandare, $container, $item] = kryssrutaItem($text);

    kryssrutaSatt($anvandare, $container, $item, 0, true)->assertOk();

    expect($item->fresh()->notes)->toBe("```\n- [ ] kod\n```\n\n- [x] riktig");

    kryssrutaSatt($anvandare, $container, $item, 1, true)->assertStatus(422);
});

it('sätter läget i stället för att växla det', function () {
    [$anvandare, $container, $item] = kryssrutaItem("- [ ] a\n- [x] b");

    kryssrutaSatt($anvandare, $container, $item, 0, true);
    $forsta = $item->fresh()->notes;
    kryssrutaSatt($anvandare, $container, $item, 0, true)->assertOk();

    expect($item->fresh()->notes)->toBe($forsta)->toBe("- [x] a\n- [x] b");
});

it('ger 422 och oförändrad text för ett ordningstal som saknas', function () {
    [$anvandare, $container, $item] = kryssrutaItem('- [ ] a');

    kryssrutaSatt($anvandare, $container, $item, 5, true)->assertStatus(422)->assertJsonValidationErrors('index');

    expect($item->fresh()->notes)->toBe('- [ ] a');
});

it('ger 403 för den som har view men inte update', function () {
    [, $container, $item] = kryssrutaItem('- [ ] a');
    $mottagare = kryssrutaMottagare($container);

    kryssrutaSatt($mottagare, $container, $item, 0, true)->assertForbidden();

    expect($item->fresh()->notes)->toBe('- [ ] a');
});

it('behåller \r\n och resten av texten', function () {
    [$anvandare, $container, $item] = kryssrutaItem("Rubrik\r\n\r\n- [ ] a\r\n- [ ] b\r\n");

    kryssrutaSatt($anvandare, $container, $item, 1, true)->assertOk();

    // Laravels TrimStrings påverkar bara begäran; texten ligger orörd.
    expect($item->fresh()->notes)->toBe("Rubrik\r\n\r\n- [ ] a\r\n- [x] b\r\n");
});

it('svarar med notes och notes_html', function () {
    [$anvandare, $container, $item] = kryssrutaItem('- [ ] a');

    kryssrutaSatt($anvandare, $container, $item, 0, true)
        ->assertOk()
        ->assertJsonPath('notes', '- [x] a')
        ->assertJsonPath('notes_html', (new RenderItemNotes)->handle('- [x] a', $anvandare));
});

it('loggar två avbockningar i rad av samma användare som en rad', function () {
    [$anvandare, $container, $item] = kryssrutaItem("- [ ] a\n- [ ] b");

    kryssrutaSatt($anvandare, $container, $item, 0, true)->assertOk();
    kryssrutaSatt($anvandare, $container, $item, 1, true)->assertOk();

    expect(AuditLog::query()->where('item_id', $item->id)->where('action', AuditLog::ACTION_ITEM_UPDATED)->count())->toBe(1);
});
