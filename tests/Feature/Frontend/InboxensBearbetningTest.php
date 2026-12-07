<?php

use App\Actions\Inbox\ResolveInbox;
use App\Models\Container;
use App\Models\Item;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use Illuminate\Support\Facades\File;

use function Pest\Laravel\from;
use function Pest\Laravel\withoutVite;

/*
 * M128 · Bearbeta hela uppgiften — issue 2117. Se
 * resources/js/components/ScheduleForm.vue, resources/js/pages/Inbox/Index.vue,
 * App\Http\Controllers\InboxController och [[ADR-0054 Inboxen]] § 6 samt
 * tillägget 2026-12-06.
 *
 * Filen bevisar att bearbetningssteget ritar SAMMA formulär som skapandet på
 * ett item, att det förifylls med uppgiftens värden och att sidans POST med
 * de fält formuläret skickar ger ett återkommande schema på målitemet. Att
 * skapandet och redigeringen är oförändrade prövas av de befintliga
 * provfilerna som läser ScheduleForm.vue (NyUppgiftTest, SchemavyTest,
 * ListaIWebbenTest, UppgiftsformularetTest m.fl.).
 *
 * Hjälparna har prefixet `inboxensBearbetning` — Pest lägger alla testfiler i
 * samma namnrymd när hela sviten körs.
 */

/**
 * Ett konto med sin ägare, ett målitem att bearbeta till och personens inbox.
 *
 * @return array{0: User, 1: Item, 2: Item}
 */
function inboxensBearbetningKontext(): array
{
    [$konto, $person] = kontoMedMedlem();

    $container = Container::factory()->for($konto, 'account')->create(['name' => 'Varvet']);

    $mål = Item::factory()->for($container, 'container')->create([
        'name' => 'Motorn',
        'created_by_user_id' => $person->id,
        'created_by_account_id' => $konto->id,
    ]);

    $inbox = app(ResolveInbox::class)->handle($person);

    return [$person, $mål, $inbox];
}

/**
 * En obearbetad uppgift i inboxen — `none` utan datum, den vanligaste vägen
 * in, så att proven själva kan sätta typen vid bearbetningen.
 *
 * @return array{0: Schedule, 1: ScheduleOccurrence}
 */
function inboxensBearbetningUppgift(Item $inbox): array
{
    return oppnaForekomst($inbox, [
        'title' => 'Ring leverantören',
        'recurrence_type' => 'none',
        'interval_unit' => null,
        'interval_count' => null,
        'anchor_date' => null,
    ]);
}

// --- steget ritar formuläret ------------------------------------------------

/*
 * Klart när: efter målväljaren visar inboxen `ScheduleForm` i stället för
 * sidans egna fält för lista och datum. Ett källkodsprov, som de andra
 * vy-kontrollerna: formen — komponenten, propparna och händelserna — går att
 * avgöra ur markupen.
 */
it('ritar ScheduleForm i steget efter målväljaren', function () {
    $sida = File::get(resource_path('js/pages/Inbox/Index.vue'));

    expect($sida)->toContain('<ScheduleForm')
        ->toContain(':schedule="scheduleFields[processingTask.schedule.ulid]"')
        ->toContain(':open-due-at="scheduleFields[processingTask.schedule.ulid]?.open_due_at"')
        ->toContain(':process-url="`/inbox/tasks/${processingTask.schedule.ulid}/process`"')
        ->toContain(':process-target="processTarget.ulid"')
        ->toContain('@processed="finishProcess"')
        ->toContain('@failed="processFailed"')
        ->toContain("t('inbox.page.process_heading')");

    // Rubriken med målitemets namn står kvar ovanför formuläret.
    expect($sida)->toContain('{{ processTarget.name }}');
});

/*
 * Klart när: sidan inte har egna fält för lista och datum kvar. Nycklarna
 * som bar dem är borta ur katalogen, och ingen av dem läses någonstans.
 */
it('har inga egna fält för lista och datum kvar', function () {
    $sida = File::get(resource_path('js/pages/Inbox/Index.vue'));

    expect($sida)->not->toContain('inbox.page.list_label');
    expect($sida)->not->toContain('inbox.page.due_label');
    expect($sida)->not->toContain('inbox.page.due_none');
    expect($sida)->not->toContain('id="inbox-process-list"');
    expect($sida)->not->toContain('id="inbox-process-due"');
});

// --- POST:en med formulärets fält -------------------------------------------

/*
 * Klart när: *Interval*, 6 månader och ett datum ger ett återkommande schema
 * på målitemet. Kroppen är de fält `ScheduleForm` skickar i läget *process*:
 * schemats sju fält, `gtd_list` och `target` — och aldrig `due_at`.
 */
it('bearbetar med formulärets fält till ett återkommande schema', function () {
    withoutVite();

    [$person, $mål, $inbox] = inboxensBearbetningKontext();
    [$schema] = inboxensBearbetningUppgift($inbox);

    from('/inbox')->actingAs($person)->post("/inbox/tasks/{$schema->ulid}/process", [
        'target' => $mål->ulid,
        'gtd_list' => 'next',
        'title' => 'Byt impeller',
        'notes' => 'efter säsongen',
        'recurrence_type' => 'interval',
        'interval_unit' => 'month',
        'interval_count' => 6,
        'anchor_date' => '2027-01-15',
        'lead_days' => 5,
    ])->assertRedirect('/inbox');

    $schema->refresh();
    $öppen = $schema->openOccurrence()->firstOrFail();

    expect($schema->item_id)->toBe($mål->id)
        ->and($schema->title)->toBe('Byt impeller')
        ->and($schema->notes)->toBe('efter säsongen')
        ->and($schema->recurrence_type)->toBe('interval')
        ->and($schema->interval_unit)->toBe('month')
        ->and($schema->interval_count)->toBe(6)
        ->and($schema->anchor_date->toDateString())->toBe('2027-01-15')
        ->and($schema->lead_days)->toBe(5)
        ->and($schema->default_gtd_list)->toBe('next')
        ->and($öppen->gtd_list)->toBe('next')
        ->and($öppen->due_at->toDateString())->toBe('2027-01-15')
        ->and($öppen->visible_from->toDateString())->toBe('2027-01-10');
});

/*
 * Klart när: en uppgift som bearbetas utan att något fält ändras hamnar på
 * itemet med vald lista, som i dag. Kroppen är den förifyllda formen —
 * titeln och typen är uppgiftens egna, datumet tomt och listan vald.
 */
it('bearbetar utan ändrade fält och ger uppgiften vald lista', function () {
    withoutVite();

    [$person, $mål, $inbox] = inboxensBearbetningKontext();
    [$schema] = inboxensBearbetningUppgift($inbox);

    from('/inbox')->actingAs($person)->post("/inbox/tasks/{$schema->ulid}/process", [
        'target' => $mål->ulid,
        'gtd_list' => 'someday',
        'title' => 'Ring leverantören',
        'notes' => '',
        'recurrence_type' => 'none',
        'interval_unit' => '',
        'interval_count' => '',
        'anchor_date' => '',
        'lead_days' => 0,
    ])->assertRedirect('/inbox');

    $schema->refresh();
    $öppen = $schema->openOccurrence()->firstOrFail();

    expect($schema->item_id)->toBe($mål->id)
        ->and($schema->title)->toBe('Ring leverantören')
        ->and($schema->recurrence_type)->toBe('none')
        ->and($schema->anchor_date)->toBeNull()
        ->and($schema->default_gtd_list)->toBe('someday')
        ->and($öppen->gtd_list)->toBe('someday')
        ->and($öppen->due_at)->toBeNull();
});
