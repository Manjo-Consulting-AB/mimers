<?php

use App\Actions\Inbox\ResolveInbox;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\Item;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

/*
 * M128 · Bearbeta hela uppgiften — issue 2116. Se
 * App\Actions\Inbox\ProcessInboxTask, App\Http\Requests\Inbox\ProcessInboxTaskRequest,
 * App\Http\Requests\Schedule\ScheduleFieldRules och
 * App\Http\Requests\Schedule\UpdateScheduleRequest, samt
 * [[ADR-0054 Inboxen]] § 6 och tillägget 2026-12-06.
 *
 * Varje "Klart när"-punkt i issuen motsvarar ett namngivet prov här, och
 * proven som rör en yta går mot BÅDE `/inbox/tasks/{schedule}/process` och
 * `/api/v1/inbox/tasks/{schedule}/process` — samma request, samma action.
 *
 * Filens egna hjälpare har prefixet `bearbetaHela` — Pest lägger alla
 * testfiler i samma namnrymd när hela sviten körs. Klockan pinnas: förfallet
 * räknas mot användarens dag.
 */

beforeEach(function () {
    Carbon::setTestNow('2026-12-07 10:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Ett personkonto med sin ägare och ett Sanctum-headerpar, en vanlig container
 * med ett item, och personens inbox — grunden varje prov bygger på.
 *
 * @return array{0: User, 1: array<string, string>, 2: Item, 3: Item}
 */
function bearbetaHelaKontext(): array
{
    [$konto, $person, $headers] = kontoMedMedlem();

    $container = Container::factory()->for($konto, 'account')->create(['name' => 'Varvet']);

    $item = Item::factory()->for($container, 'container')->create([
        'name' => 'Motorn',
        'created_by_user_id' => $person->id,
        'created_by_account_id' => $konto->id,
    ]);

    $inbox = app(ResolveInbox::class)->handle($person);

    return [$person, $headers, $item, $inbox];
}

/**
 * En obearbetad uppgift i inboxen — `none` utan datum, den vanligaste vägen
 * in, så att provet kan sätta typen vid bearbetningen.
 *
 * @return array{0: Schedule, 1: ScheduleOccurrence}
 */
function bearbetaHelaUppgift(Item $inbox): array
{
    return oppnaForekomst($inbox, [
        'title' => 'Fångst',
        'recurrence_type' => 'none',
        'interval_unit' => null,
        'interval_count' => null,
        'anchor_date' => null,
    ]);
}

/**
 * Skickar bearbetningen till den yta provet kör mot.
 *
 * @param  array<string, mixed>  $kropp
 */
function bearbetaHelaSkicka(string $yta, User $person, array $headers, string $ulid, array $kropp): TestResponse
{
    return $yta === 'api'
        ? postJson("/api/inbox/tasks/{$ulid}/process", $kropp, $headers)
        : actingAs($person)->post("/inbox/tasks/{$ulid}/process", $kropp);
}

/**
 * Händelseloggsraderna för ett item och en handling.
 *
 * @return Collection<int, stdClass>
 */
function bearbetaHelaRader(Item $item, string $action): Collection
{
    return DB::table('audit_log')
        ->where('item_id', $item->id)
        ->where('action', $action)
        ->get();
}

// --- schemats fält skrivs vid bearbetningen ---------------------------------

/*
 * Klart när: `En bearbetning med recurrence_type=interval, interval_unit=month,
 * interval_count=6 och anchor_date ger ett schema på målitemet med de
 * värdena, och den öppna förekomstens due_at är räknad ur dem.` Titel,
 * anteckning och påminnelsedagar följer med samma väg — det är samma
 * beslut (ADR-0054 tillägget: bearbetningen bär schemats alla fält).
 */
it('bearbetningen sätter typ, intervall, datum, påminnelsedagar, titel och anteckning', function (string $yta) {
    [$person, $headers, $item, $inbox] = bearbetaHelaKontext();
    [$schema] = bearbetaHelaUppgift($inbox);

    $svar = bearbetaHelaSkicka($yta, $person, $headers, $schema->ulid, [
        'target' => $item->ulid,
        'gtd_list' => 'next',
        'title' => 'Byt impeller',
        'notes' => 'efter säsongen',
        'recurrence_type' => 'interval',
        'interval_unit' => 'month',
        'interval_count' => 6,
        'anchor_date' => '2027-01-15',
        'lead_days' => 5,
    ]);

    $yta === 'api' ? $svar->assertOk() : $svar->assertRedirect();

    $schema->refresh();
    $oppen = $schema->openOccurrence()->firstOrFail();

    expect($schema->item_id)->toBe($item->id)
        ->and($schema->title)->toBe('Byt impeller')
        ->and($schema->notes)->toBe('efter säsongen')
        ->and($schema->recurrence_type)->toBe('interval')
        ->and($schema->interval_unit)->toBe('month')
        ->and($schema->interval_count)->toBe(6)
        ->and($schema->anchor_date->toDateString())->toBe('2027-01-15')
        ->and($schema->lead_days)->toBe(5)
        ->and($schema->default_gtd_list)->toBe('next')
        ->and($oppen->gtd_list)->toBe('next')
        ->and($oppen->due_at->toDateString())->toBe('2027-01-15')
        ->and($oppen->visible_from->toDateString())->toBe('2027-01-10');
})->with(['webb', 'api']);

/*
 * Beslut 1: `none` nollar intervallet. Ett återkommande schema som skickats
 * tillbaka till inboxen och bearbetas som `none` ska inte behålla värden i
 * intervallkolumnerna — samma nollning som ändringsformuläret gör.
 */
it('bearbetning till none nollar intervallet', function (string $yta) {
    [$person, $headers, $item, $inbox] = bearbetaHelaKontext();
    [$schema] = oppnaForekomst($inbox);

    $svar = bearbetaHelaSkicka($yta, $person, $headers, $schema->ulid, [
        'target' => $item->ulid,
        'gtd_list' => 'next',
        'recurrence_type' => 'none',
    ]);

    $yta === 'api' ? $svar->assertOk() : $svar->assertRedirect();

    $schema->refresh();

    expect($schema->recurrence_type)->toBe('none')
        ->and($schema->interval_unit)->toBeNull()
        ->and($schema->interval_count)->toBeNull();
})->with(['webb', 'api']);

// --- otillåtna kombinationer landar på fältet -------------------------------

/*
 * Klart när: `fixed eller interval utan intervall ger 422 på fältet, och
 * ingenting flyttas.` Reglerna är ändringsformulärets, så felet bär fältets
 * namn — inte en generell 422 på `schedule`.
 */
it('fixed eller interval utan intervall ger 422 på fältet och flyttar ingenting', function (string $yta, string $typ) {
    [$person, $headers, $item, $inbox] = bearbetaHelaKontext();
    [$schema] = bearbetaHelaUppgift($inbox);

    $svar = bearbetaHelaSkicka($yta, $person, $headers, $schema->ulid, [
        'target' => $item->ulid,
        'gtd_list' => 'next',
        'recurrence_type' => $typ,
    ]);

    if ($yta === 'api') {
        $svar->assertStatus(422);

        expect($svar->json('error.data.fields.interval_unit.0.code'))->toBe('validation.required_if')
            ->and($svar->json('error.data.fields.interval_count.0.code'))->toBe('validation.required_if');
    } else {
        $svar->assertSessionHasErrors(['interval_unit', 'interval_count']);
    }

    // Ingenting flyttades och ingen ändring loggades.
    expect($schema->fresh()->item_id)->toBe($inbox->id)
        ->and($schema->fresh()->recurrence_type)->toBe('none')
        ->and(bearbetaHelaRader($item, AuditLog::ACTION_SCHEDULE_UPDATED))->toHaveCount(0);
})->with(['webb', 'api'])->with(['fixed', 'interval']);

/*
 * Klart när: `due_at tillsammans med anchor_date ger 422.` De beskriver samma
 * datum på två sätt, och spärren läser klientens egna nycklar — inte den
 * sammanslagna datan, där anchor_date alltid finns ur en återkommande rad.
 */
it('due_at tillsammans med anchor_date ger 422 på due_at', function (string $yta) {
    [$person, $headers, $item, $inbox] = bearbetaHelaKontext();
    [$schema] = bearbetaHelaUppgift($inbox);

    $svar = bearbetaHelaSkicka($yta, $person, $headers, $schema->ulid, [
        'target' => $item->ulid,
        'gtd_list' => 'next',
        'due_at' => '2027-01-15',
        'anchor_date' => '2027-01-15',
    ]);

    if ($yta === 'api') {
        $svar->assertStatus(422);

        expect($svar->json('error.data.fields.due_at.0.code'))->toBe('validation.prohibited');
    } else {
        $svar->assertSessionHasErrors('due_at');
    }

    expect($schema->fresh()->item_id)->toBe($inbox->id);
})->with(['webb', 'api']);

// --- den gamla vägen är oförändrad ------------------------------------------

/*
 * Klart när: `En bearbetning med bara target, gtd_list och due_at beter sig
 * exakt som i dag`. `due_at` behåller sin betydelse: för ett `none`-schema
 * blir det `anchor_date`, och ingen av schemats andra fält rörs. De befintliga
 * proven i tests/Feature/Inbox/ prövar samma sak mot var sin yta.
 */
it('bearbetning med bara target, gtd_list och due_at beter sig som förut', function (string $yta) {
    [$person, $headers, $item, $inbox] = bearbetaHelaKontext();
    [$schema] = bearbetaHelaUppgift($inbox);

    $svar = bearbetaHelaSkicka($yta, $person, $headers, $schema->ulid, [
        'target' => $item->ulid,
        'gtd_list' => 'next',
        'due_at' => '2026-12-01',
    ]);

    $yta === 'api' ? $svar->assertOk() : $svar->assertRedirect();

    $schema->refresh();
    $oppen = $schema->openOccurrence()->firstOrFail();

    expect($schema->item_id)->toBe($item->id)
        ->and($schema->title)->toBe('Fångst')
        ->and($schema->recurrence_type)->toBe('none')
        ->and($schema->anchor_date->toDateString())->toBe('2026-12-01')
        ->and($schema->default_gtd_list)->toBe('next')
        ->and($oppen->gtd_list)->toBe('next')
        ->and($oppen->due_at->toDateString())->toBe('2026-12-01');
})->with(['webb', 'api']);

// --- händelseloggen ----------------------------------------------------------

/*
 * Klart när: `Ändrade fält ger en rad schedule.updated i händelseloggen; en
 * bearbetning utan nya fält ger ingen.` Ändringen skrivs genom
 * UpdateSchedule, så bearbetningen ärver dess logg — ingen egen rad skrivs.
 */
it('ändrade fält ger en rad schedule.updated och en bearbetning utan nya fält ger ingen', function (string $yta) {
    [$person, $headers, $item, $inbox] = bearbetaHelaKontext();

    // Med nya fält: exakt en rad, med fältens namn i meta.changed.
    [$medFalt] = bearbetaHelaUppgift($inbox);

    bearbetaHelaSkicka($yta, $person, $headers, $medFalt->ulid, [
        'target' => $item->ulid,
        'gtd_list' => 'next',
        'recurrence_type' => 'fixed',
        'interval_unit' => 'month',
        'interval_count' => 2,
        'anchor_date' => '2027-02-01',
    ])->assertStatus($yta === 'api' ? 200 : 302);

    $rader = bearbetaHelaRader($item, AuditLog::ACTION_SCHEDULE_UPDATED);

    expect($rader)->toHaveCount(1);

    $meta = json_decode($rader->first()->meta, true);

    expect($meta['changed'])->toEqualCanonicalizing([
        'recurrence_type',
        'interval_unit',
        'interval_count',
        'anchor_date',
    ]);

    // Utan nya fält: ingen ny rad alls.
    [$utanFalt] = bearbetaHelaUppgift($inbox);

    bearbetaHelaSkicka($yta, $person, $headers, $utanFalt->ulid, [
        'target' => $item->ulid,
        'gtd_list' => 'next',
    ])->assertStatus($yta === 'api' ? 200 : 302);

    expect(bearbetaHelaRader($item, AuditLog::ACTION_SCHEDULE_UPDATED))->toHaveCount(1);
})->with(['webb', 'api']);
