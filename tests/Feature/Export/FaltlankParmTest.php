<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\User;

/*
 * M134 · issue 648 — PDF-pärmen visar bara länktexten i ett textfält, se
 * resources/views/export/binder/item.blade.php och
 * [[ADR-0120 Länkar mellan items i fler fält]] § 5.
 *
 * Pärmen är serverrenderad och behöver ingen webbläsare: provet renderar
 * vyn direkt med de data BinderBuilder skickar, och läser HTML:en. Ingen
 * uppslagning behövs — länktexten är det skribenten själv skrev.
 *
 * Hjälparna har prefixet `faltlankParm` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

/**
 * @return array{0: Account, 1: User, 2: Container}
 */
function faltlankParmKontext(): array
{
    [$konto, $anvandare] = kontoMedMedlem();

    return [$konto, $anvandare, Container::factory()->for($konto, 'account')->create()];
}

function faltlankParmItem(Container $container, string $namn): Item
{
    return Item::factory()->for($container, 'container')->create([
        'name' => $namn,
        'created_by_account_id' => $container->account_id,
    ]);
}

it('visar bara länktexten för ett textfält i pärmen', function () {
    [, , $container] = faltlankParmKontext();

    $motorn = faltlankParmItem($container, 'Motorn');
    $item = faltlankParmItem($container, 'Båten');

    $html = view('export.binder.item', [
        'item' => $item,
        'level' => 2,
        'sections' => [],
        'notesHtml' => null,
        'fields' => [
            ['label' => 'Länk', 'type' => 'text', 'value' => "Se [Motorn](item:{$motorn->ulid}) nu."],
            ['label' => 'Antal', 'type' => 'number', 'value' => '5.000000'],
        ],
        'relations' => [],
        'history' => [],
        'costs' => null,
        'attachments' => [],
    ])->render();

    expect($html)->toContain('Se Motorn nu.')
        ->and($html)->not->toContain('item:'.$motorn->ulid)
        ->and($html)->not->toContain('](')
        // Ett tal rörs inte: bara textfält går genom ItemLinkText::plain().
        ->and($html)->toContain('5.000000');
});

/*
 * M134 · issue 649 — pärmen visar bara länktexten också i itemets
 * beskrivning, se resources/views/export/binder/item.blade.php och
 * [[ADR-0120 Länkar mellan items i fler fält]] § 5. Ingen uppslagning
 * behövs: länktexten är det skribenten själv skrev.
 */
it('visar bara länktexten för beskrivningen i pärmen', function () {
    [, , $container] = faltlankParmKontext();

    $motorn = faltlankParmItem($container, 'Motorn');

    $item = faltlankParmItem($container, 'Båten');
    $item->forceFill(['description' => "Se [Motorn](item:{$motorn->ulid}) nu."])->save();

    $html = view('export.binder.item', [
        'item' => $item,
        'level' => 2,
        'sections' => [],
        'notesHtml' => null,
        'fields' => [],
        'relations' => [],
        'history' => [],
        'costs' => null,
        'attachments' => [],
    ])->render();

    expect($html)->toContain('Se Motorn nu.')
        ->and($html)->not->toContain('item:'.$motorn->ulid)
        ->and($html)->not->toContain('](');
});

/*
 * M139 · containerns beskrivning på pärmens försättsblad visar bara
 * länktexten, se resources/views/export/binder/cover.blade.php och
 * [[ADR-0120 Länkar mellan items i fler fält]] § 5. Ingen uppslagning
 * behövs: länktexten är det skribenten själv skrev.
 */
it('visar bara länktexten för containerns beskrivning på försättsbladet', function () {
    [, , $container] = faltlankParmKontext();

    $motorn = faltlankParmItem($container, 'Motorn');

    $container->update(['description' => "Se [Motorn](item:{$motorn->ulid}) nu."]);

    $html = view('export.binder.cover', [
        'container' => $container,
        'owner' => $container->account->name,
        'image' => null,
        'date' => '2026-12-09',
        'fields' => [],
    ])->render();

    expect($html)->toContain('Se Motorn nu.')
        ->and($html)->not->toContain('item:'.$motorn->ulid)
        ->and($html)->not->toContain('](');
});
