<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemField;
use App\Models\ItemFieldPoint;
use App\Models\ItemFieldValue;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;
use function Pest\Laravel\withoutVite;

/*
 * Issue 620 · Seriens webbväg — panelen, dialogen och skrivningarna, se
 * [[ADR-0115 Seriefält]] § 11 och App\Http\Controllers\ItemFieldPointController.
 *
 * Rutterna ligger bredvid itemets fältrutter och anropar issue 618:s actions:
 * listan svarar JSON när panelen öppnas, och skrivningarna svarar `back()`
 * med en flash-kod. Ett domänfel blir ett formulärfel på det fält det hör
 * till, aldrig en JSON-kropp på en webbsida ([[ADR-0020
 * Plattformsidentitet och frontendgräns]] § Konsekvenser).
 *
 * Hjälparna har prefixet `serieWebb` — Pest lägger alla testfiler i samma
 * namnrymd, så namnen får inte krocka med serieFalt*.
 */

/**
 * Ett konto med en ägare och en container. Användaren står på UTC, så en
 * tidpunkt utan tidszon inte beror på kontots förval.
 *
 * @return array{0: Account, 1: User, 2: Container}
 */
function serieWebbKontext(): array
{
    [$account, $user] = kontoMedMedlem();
    $user->forceFill(['timezone' => 'UTC'])->save();
    $container = Container::factory()->for($account, 'account')->create();

    return [$account, $user, $container];
}

function serieWebbFalt(Container $container, string $label = 'Engine hours', ?Item $item = null): ItemField
{
    return ItemField::factory()->for($container, 'container')->create([
        'label' => $label,
        'type' => 'series',
        'item_id' => $item?->id,
        'position' => 1,
    ]);
}

function serieWebbItem(Container $container, string $namn = 'Motorn'): Item
{
    return Item::factory()->for($container, 'container')->create(['name' => $namn]);
}

function serieWebbUrl(Container $container, Item $item, ItemField $field): string
{
    return "/containers/{$container->ulid}/items/{$item->ulid}/fields/{$field->ulid}/points";
}

/**
 * Skriver ett värde genom webbens POST, som ägaren.
 */
function serieWebbSkriv(Container $container, Item $item, ItemField $field, array $body): void
{
    post(serieWebbUrl($container, $item, $field), $body)->assertRedirect();
}

// ─── Typen och fältet ─────────────────────────────────────────────────────

it('skapar ett seriefält från containerns inställningar', function () {
    withoutVite();

    [, $user, $container] = serieWebbKontext();

    actingAs($user)
        ->post("/containers/{$container->ulid}/fields", ['label' => 'Engine hours', 'type' => 'series'])
        ->assertSessionHas('status', 'field-created');

    expect(ItemField::query()
        ->where('container_id', $container->id)
        ->where('type', 'series')
        ->exists())->toBeTrue();
});

// ─── Listan ────────────────────────────────────────────────────────────────

it('hämtar seriens värden som JSON i tidsordning', function () {
    [, $user, $container] = serieWebbKontext();
    $item = serieWebbItem($container);
    $field = serieWebbFalt($container);

    actingAs($user);

    serieWebbSkriv($container, $item, $field, ['at' => '2026-09-30T17:30:00Z', 'value' => 1309]);
    serieWebbSkriv($container, $item, $field, ['at' => '2026-09-30T08:00:00Z', 'value' => 1301]);

    getJson(serieWebbUrl($container, $item, $field))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.at', '2026-09-30T08:00:00Z')
        ->assertJsonPath('data.0.value', '1301.000000')
        ->assertJsonPath('data.1.at', '2026-09-30T17:30:00Z')
        ->assertJsonPath('data.1.value', '1309.000000')
        ->assertJsonPath('meta.next_cursor', null);
});

// ─── Skrivningarna ────────────────────────────────────────────────────────

it('lägger till ett värde och svarar med en omdirigering och en flash', function () {
    withoutVite();

    [, $user, $container] = serieWebbKontext();
    $item = serieWebbItem($container);
    $field = serieWebbFalt($container);
    $sida = "/containers/{$container->ulid}/items/{$item->ulid}";

    actingAs($user)
        ->from($sida)
        ->post(serieWebbUrl($container, $item, $field), [
            'at' => '2026-09-30T17:30:00Z',
            'value' => 1301,
            'note' => 'Oljebyte',
        ])
        ->assertRedirect($sida)
        ->assertSessionHas('status', 'field-point-saved');

    $punkt = ItemFieldPoint::query()->firstOrFail();

    expect($punkt->value)->toBe('1301.000000')
        ->and($punkt->note)->toBe('Oljebyte');
});

it('låter 17:30-värdet vara senaste även när det skrevs först', function () {
    withoutVite();

    [, $user, $container] = serieWebbKontext();
    $item = serieWebbItem($container);
    $field = serieWebbFalt($container);

    actingAs($user);

    serieWebbSkriv($container, $item, $field, ['at' => '2026-09-30T17:30:00Z', 'value' => 1309]);
    serieWebbSkriv($container, $item, $field, ['at' => '2026-09-30T08:00:00Z', 'value' => 1301]);

    $props = get("/containers/{$container->ulid}/items/{$item->ulid}")
        ->assertOk()
        ->inertiaProps();

    $serie = collect($props['item']['fields'])->firstWhere('id', $field->ulid);

    expect($serie['value'])->toBe([
        'at' => '2026-09-30T17:30:00Z',
        'value' => '1309.000000',
    ]);
});

it('ersätter ett värde på samma tidpunkt i stället för att lägga till en rad', function () {
    withoutVite();

    [, $user, $container] = serieWebbKontext();
    $item = serieWebbItem($container);
    $field = serieWebbFalt($container);

    actingAs($user);

    serieWebbSkriv($container, $item, $field, ['at' => '2026-09-30T08:00:00Z', 'value' => 1301]);

    post(serieWebbUrl($container, $item, $field), ['at' => '2026-09-30T08:00:00Z', 'value' => 1302])
        ->assertRedirect()
        ->assertSessionHas('status', 'field-point-updated');

    expect(ItemFieldPoint::query()->count())->toBe(1)
        ->and(ItemFieldPoint::query()->firstOrFail()->value)->toBe('1302.000000')
        ->and(ItemFieldValue::query()->firstOrFail()->value_number)->toBe('1302.000000');
});

it('ändrar och tar bort ett värde', function () {
    withoutVite();

    [, $user, $container] = serieWebbKontext();
    $item = serieWebbItem($container);
    $field = serieWebbFalt($container);

    actingAs($user);

    serieWebbSkriv($container, $item, $field, ['at' => '2026-09-30T08:00:00Z', 'value' => 1301]);
    $punkt = ItemFieldPoint::query()->firstOrFail();

    patch(serieWebbUrl($container, $item, $field)."/{$punkt->ulid}", [
        'at' => '2026-09-30T08:00:00Z',
        'value' => 42,
        'note' => 'Rättat',
    ])
        ->assertRedirect()
        ->assertSessionHas('status', 'field-point-updated');

    expect($punkt->fresh()->value)->toBe('42.000000')
        ->and($punkt->fresh()->note)->toBe('Rättat');

    delete(serieWebbUrl($container, $item, $field)."/{$punkt->ulid}")
        ->assertRedirect()
        ->assertSessionHas('status', 'field-point-deleted');

    expect(ItemFieldPoint::query()->count())->toBe(0)
        ->and(ItemFieldValue::query()->count())->toBe(0);
});

it('skriver i itemets eget seriefält', function () {
    withoutVite();

    [, $user, $container] = serieWebbKontext();
    $item = serieWebbItem($container);
    $field = serieWebbFalt($container, 'Egen serie', $item);

    actingAs($user);

    serieWebbSkriv($container, $item, $field, ['at' => '2026-09-30T08:00:00Z', 'value' => 7]);

    getJson(serieWebbUrl($container, $item, $field))
        ->assertOk()
        ->assertJsonPath('data.0.value', '7.000000');
});

// ─── Grindarna ─────────────────────────────────────────────────────────────

it('låter en läsare se värdena men ger 403 på alla skrivningar', function () {
    withoutVite();

    [, $agare, $container] = serieWebbKontext();
    $item = serieWebbItem($container);
    $field = serieWebbFalt($container);

    actingAs($agare);
    serieWebbSkriv($container, $item, $field, ['at' => '2026-09-30T08:00:00Z', 'value' => 1301]);
    $punkt = ItemFieldPoint::query()->firstOrFail();

    $lasare = User::factory()->create();
    beviljaAccess($container, $lasare, 'read', 'guest');

    actingAs($lasare);

    getJson(serieWebbUrl($container, $item, $field))
        ->assertOk()
        ->assertJsonCount(1, 'data');

    post(serieWebbUrl($container, $item, $field), ['at' => '2026-09-30T09:00:00Z', 'value' => 2])
        ->assertForbidden();

    patch(serieWebbUrl($container, $item, $field)."/{$punkt->ulid}", ['value' => 2])
        ->assertForbidden();

    delete(serieWebbUrl($container, $item, $field)."/{$punkt->ulid}")
        ->assertForbidden();

    expect(ItemFieldPoint::query()->firstOrFail()->value)->toBe('1301.000000');
});

// ─── Felen ─────────────────────────────────────────────────────────────────

it('lägger en upptagen tidpunkt på fältet at', function () {
    withoutVite();

    [, $user, $container] = serieWebbKontext();
    $item = serieWebbItem($container);
    $field = serieWebbFalt($container);

    actingAs($user);

    serieWebbSkriv($container, $item, $field, ['at' => '2026-09-30T08:00:00Z', 'value' => 1301]);
    serieWebbSkriv($container, $item, $field, ['at' => '2026-09-30T17:30:00Z', 'value' => 1309]);

    $flyttad = ItemFieldPoint::query()->where('value', '1309.000000')->firstOrFail();

    patch(serieWebbUrl($container, $item, $field)."/{$flyttad->ulid}", ['at' => '2026-09-30T08:00:00Z'])
        ->assertSessionHasErrors('at');
});

it('lägger seriens gräns på fältet value', function () {
    withoutVite();

    config(['fields.max_points_per_series' => 1]);

    [, $user, $container] = serieWebbKontext();
    $item = serieWebbItem($container);
    $field = serieWebbFalt($container);

    actingAs($user);

    serieWebbSkriv($container, $item, $field, ['at' => '2026-09-30T08:00:00Z', 'value' => 1301]);

    post(serieWebbUrl($container, $item, $field), ['at' => '2026-09-30T09:00:00Z', 'value' => 1302])
        ->assertSessionHasErrors(['value' => 'The series has reached its limit of 1 values.']);

    expect(ItemFieldPoint::query()->count())->toBe(1);
});

it('behåller sekunderna när en ändring inte skickar tidpunkten', function () {
    withoutVite();

    [, $user, $container] = serieWebbKontext();
    $item = serieWebbItem($container);
    $field = serieWebbFalt($container);

    actingAs($user);

    // Ett värde som skrivits utan `at` (agent eller API) bär sekunder, och
    // dialogen skickar bara `at` när användaren har rört fältet.
    serieWebbSkriv($container, $item, $field, ['at' => '2026-09-30T08:00:30Z', 'value' => 1301]);
    $punkt = ItemFieldPoint::query()->firstOrFail();

    patch(serieWebbUrl($container, $item, $field)."/{$punkt->ulid}", ['note' => 'Rättat'])
        ->assertRedirect()
        ->assertSessionHas('status', 'field-point-updated');

    expect($punkt->fresh()->recorded_at->utc()->format('Y-m-d\TH:i:s\Z'))->toBe('2026-09-30T08:00:30Z')
        ->and($punkt->fresh()->note)->toBe('Rättat');
});

it('svarar med ett formulärfel när fältet har hamnat i papperskorgen', function () {
    withoutVite();

    [, $user, $container] = serieWebbKontext();
    $item = serieWebbItem($container);
    $field = serieWebbFalt($container);

    actingAs($user);

    serieWebbSkriv($container, $item, $field, ['at' => '2026-09-30T08:00:00Z', 'value' => 1301]);
    $punkt = ItemFieldPoint::query()->firstOrFail();

    // Fältet hamnar i papperskorgen medan panelen är öppen. Raderingen ska
    // svara med en omdirigering och ett formulärfel, aldrig med en rå
    // JSON-kropp på en webbsida.
    $field->delete();

    delete(serieWebbUrl($container, $item, $field)."/{$punkt->ulid}")
        ->assertRedirect()
        ->assertSessionHasErrors('value');

    expect(ItemFieldPoint::query()->count())->toBe(1);
});
