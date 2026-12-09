<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\User;

/*
 * M134 · issue 650 — PDF-pärmen visar bara länktexten i kommentaren när en
 * uppgift markerats klar, se resources/views/export/binder/item.blade.php
 * och [[ADR-0120 Länkar mellan items i fler fält]] § 5.
 *
 * Pärmen är serverrenderad och behöver ingen webbläsare: provet renderar
 * vyn direkt med de data BinderBuilder skickar, och läser HTML:en. Ingen
 * uppslagning behövs — länktexten är det skribenten själv skrev.
 *
 * Hjälparna har prefixet `uppgiftslankParm` — Pest lägger alla testfiler i
 * samma namnrymd när hela sviten körs.
 */

/**
 * @return array{0: Account, 1: User, 2: Container, 3: Item}
 */
function uppgiftslankParmKontext(): array
{
    [$konto, $anvandare] = kontoMedMedlem();
    $container = Container::factory()->for($konto, 'account')->create();
    $item = Item::factory()->for($container, 'container')->create([
        'name' => 'Båten',
        'created_by_account_id' => $konto->id,
    ]);

    return [$konto, $anvandare, $container, $item];
}

it('visar bara länktexten för kommentaren i pärmen', function () {
    [, , $container, $item] = uppgiftslankParmKontext();

    $motorn = Item::factory()->for($container, 'container')->create([
        'name' => 'Motorn',
        'created_by_account_id' => $container->account_id,
    ]);

    $schedule = Schedule::factory()->for($item, 'item')->create(['title' => 'Byt impeller']);

    ScheduleOccurrence::factory()->for($schedule, 'schedule')->completed()->create([
        'completion_note' => "Se [Motorn](item:{$motorn->ulid}) nu.",
    ]);

    $item->load('schedules.occurrences');

    $html = view('export.binder.item', [
        'item' => $item,
        'level' => 2,
        'sections' => ['schedules'],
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
