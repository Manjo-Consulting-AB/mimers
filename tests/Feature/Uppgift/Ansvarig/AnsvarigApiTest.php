<?php

use App\Actions\Schedule\ListTodo;
use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withoutVite;

/*
 * M149 · issue 2310 · Den ansvarige syns och sätts genom REST-API:et, och
 * todo-listan kan filtreras på ansvarig — [[ADR-0123 Ansvarig för en uppgift]]
 * § 3–5 och § 10–12. Prövningen av VEM som får vara ansvarig bor i
 * App\Actions\Schedule\ListAssignableUsers (issue 690) och prövas här genom
 * sin yta.
 *
 * Varje "Klart när"-punkt om API:et motsvaras av ett namngivet test här.
 * kontoMedMedlem() och beviljaAccess() är delade hjälpare i
 * tests/Support/Testhjalpare.php; de tre ansvarig*() nedan är filens egna.
 *
 * Klockan fryses: todo-listan jämför förfallodatum med användarens dag.
 */

beforeEach(function (): void {
    Carbon::setTestNow('2026-09-02 10:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * Ett ägarkonto med en medlem (som är inloggad), en container och ett item.
 *
 * @return array{0: Account, 1: User, 2: array<string, string>, 3: Container, 4: Item}
 */
function ansvarigMiljo(): array
{
    [$account, $owner, $headers] = kontoMedMedlem();

    $container = Container::factory()->for($account, 'account')->create();

    $item = Item::factory()->for($container, 'container')->create([
        'name' => 'Motorn',
        'created_by_user_id' => $owner->id,
        'created_by_account_id' => $account->id,
    ]);

    return [$account, $owner, $headers, $container, $item];
}

/**
 * En person med en container_access-rad på angiven nivå, och en token för
 * henne — så att hon kan anropa rutten som sig själv.
 *
 * @return array{0: User, 1: array<string, string>}
 */
function ansvarigPerson(Container $container, string $level): array
{
    $person = User::factory()->create(['name' => 'Person '.$level]);
    beviljaAccess($container, $person, $level, 'member');

    $token = $person->createToken('api');

    return [$person, ['Authorization' => "Bearer {$token->plainTextToken}"]];
}

/**
 * URL:erna för ett item.
 *
 * @return array{schedules: string, assignees: string}
 */
function ansvarigUrl(Container $container, Item $item): array
{
    $bas = "/api/containers/{$container->ulid}/items/{$item->ulid}";

    return ['schedules' => $bas.'/schedules', 'assignees' => $bas.'/assignees'];
}

function ansvarigKropp(array $overrides = []): array
{
    return array_merge([
        'title' => 'Byt impeller',
        'recurrence_type' => 'none',
        'anchor_date' => '2026-09-02',
    ], $overrides);
}

it('POST med en möjlig ansvarig sparar och svarar assignee som ulid och namn', function () {
    [, , $headers, $container, $item] = ansvarigMiljo();
    [$ansvarig] = ansvarigPerson($container, 'write');

    $svar = postJson(ansvarigUrl($container, $item)['schedules'], ansvarigKropp([
        'assignee' => $ansvarig->ulid,
    ]), $headers)->assertCreated();

    expect($svar->json('data.assignee'))->toBe([
        'ulid' => $ansvarig->ulid,
        'name' => $ansvarig->name,
    ]);

    expect(ansvarigEndaSchema($item)->assignee_user_id)->toBe($ansvarig->id);
});

it('PATCH sätter, behåller och tar bort ansvarig', function () {
    [, $ägare, $headers, $container, $item] = ansvarigMiljo();
    [$ansvarig] = ansvarigPerson($container, 'write');

    $schema = Schedule::factory()->for($item, 'item')->create(['assignee_user_id' => $ägare->id]);

    // PATCH med en möjlig ansvarig byter person och svarar henne.
    $svar = patchJson(ansvarigUrl($container, $item)['schedules'].'/'.$schema->ulid, [
        'assignee' => $ansvarig->ulid,
    ], $headers)->assertOk();

    expect($svar->json('data.assignee'))->toBe([
        'ulid' => $ansvarig->ulid,
        'name' => $ansvarig->name,
    ])->and($schema->fresh()->assignee_user_id)->toBe($ansvarig->id);

    // PATCH UTAN nyckeln lämnar henne orörd.
    patchJson(ansvarigUrl($container, $item)['schedules'].'/'.$schema->ulid, [
        'title' => 'Byt impeller igen',
    ], $headers)->assertOk();

    expect($schema->fresh()->assignee_user_id)->toBe($ansvarig->id);

    // `null` tar bort henne.
    $svar = patchJson(ansvarigUrl($container, $item)['schedules'].'/'.$schema->ulid, [
        'assignee' => null,
    ], $headers)->assertOk();

    expect($svar->json('data.assignee'))->toBeNull()
        ->and($schema->fresh()->assignee_user_id)->toBeNull();
});

it('en medlem med read och en okänd ULID ger båda 422 med tom data', function () {
    [, $ägare, $headers, $container, $item] = ansvarigMiljo();
    [$läser] = ansvarigPerson($container, 'read');

    $schema = Schedule::factory()->for($item, 'item')->create(['assignee_user_id' => $ägare->id]);

    // En person som bara får läsa kan inte väljas.
    $svar = postJson(ansvarigUrl($container, $item)['schedules'], ansvarigKropp([
        'assignee' => $läser->ulid,
    ]), $headers)->assertStatus(422);

    $svar->assertJsonPath('error.code', 'schedule.assignee_not_eligible')
        ->assertJsonPath('error.data', []);

    // En ULID som inte finns ger exakt samma svar — inte ett annat som röjer
    // att adressen är ledig.
    $svar = patchJson(ansvarigUrl($container, $item)['schedules'].'/'.$schema->ulid, [
        'assignee' => (string) Str::ulid(),
    ], $headers)->assertStatus(422);

    $svar->assertJsonPath('error.code', 'schedule.assignee_not_eligible')
        ->assertJsonPath('error.data', []);

    expect($schema->fresh()->assignee_user_id)->toBe($ägare->id);
});

it('den som bara har read får 403 på assignees-rutten', function () {
    [, , , $container, $item] = ansvarigMiljo();
    [, $läserHeaders] = ansvarigPerson($container, 'read');

    getJson(ansvarigUrl($container, $item)['assignees'], $läserHeaders)->assertForbidden();
});

it('assignees-listan bär ägaren och en medlem med write men inte en med read', function () {
    [, $ägare, $headers, $container, $item] = ansvarigMiljo();
    [$skrivare] = ansvarigPerson($container, 'write');
    [$läser] = ansvarigPerson($container, 'read');
    [$skapare] = ansvarigPerson($container, 'create');

    $svar = getJson(ansvarigUrl($container, $item)['assignees'], $headers)->assertOk();

    $rader = collect($svar->json('data'));

    $ulider = $rader->pluck('ulid')->all();

    expect($ulider)->toContain($ägare->ulid, $skrivare->ulid);
    expect($ulider)->not->toContain($läser->ulid, $skapare->ulid);

    // Formen är `{ulid, name}` — ingen e-postadress (§ 10).
    expect($rader->firstWhere('ulid', $skrivare->ulid))
        ->toBe(['ulid' => $skrivare->ulid, 'name' => $skrivare->name]);
});

it('todo-raden bär assignee', function () {
    [, $ägare, $headers, $container, $item] = ansvarigMiljo();

    oppnaForekomst($item, [
        'title' => 'Byt impeller',
        'anchor_date' => '2026-09-02',
        'assignee_user_id' => $ägare->id,
    ]);

    $svar = getJson('/api/todo', $headers)->assertOk();

    expect($svar->json('data'))->toHaveCount(1)
        ->and($svar->json('data.0.assignee'))->toBe([
            'ulid' => $ägare->ulid,
            'name' => $ägare->name,
        ]);
});

it('todo-listan filtrerar på assignee=me och assignee=none, och ignorerar ett okänt värde', function () {
    [, $ägare, $headers, $container] = ansvarigMiljo();
    [$annan] = ansvarigPerson($container, 'write');

    // Tre uppgifter i dag: en där jag är ansvarig, en med någon annan och en
    // utan ansvarig.
    $min = ansvarigUppgift($container, $ägare, 'Min', $ägare->id);
    $annans = ansvarigUppgift($container, $ägare, 'Annans', $annan->id);
    $utan = ansvarigUppgift($container, $ägare, 'Utan', null);

    $baraMig = getJson('/api/todo?'.ListTodo::FILTER_ASSIGNEE.'=me', $headers)->assertOk();
    expect(plockaUlid($baraMig))->toBe([$min->ulid]);

    $utanAnsvarig = getJson('/api/todo?'.ListTodo::FILTER_ASSIGNEE.'=none', $headers)->assertOk();
    expect(plockaUlid($utanAnsvarig))->toBe([$utan->ulid]);

    // Ett okänt värde normaliseras till null och filtrerar inte: alla tre.
    $okänt = getJson('/api/todo?'.ListTodo::FILTER_ASSIGNEE.'=x', $headers)->assertOk();
    expect(plockaUlid($okänt))->toHaveCount(3);

    // `annans` pekas ut så den inte är oanvänd och testet är läsbart.
    expect($annans->schedule->assignee_user_id)->toBe($annan->id);
});

it('webbens /tasks filtrerar på assignee och bär det i filters', function () {
    withoutVite();

    [, $ägare, , $container] = ansvarigMiljo();
    [$annan] = ansvarigPerson($container, 'write');

    ansvarigUppgift($container, $ägare, 'Min', $ägare->id);
    ansvarigUppgift($container, $ägare, 'Annans', $annan->id);
    ansvarigUppgift($container, $ägare, 'Utan', null);

    $min = actingAs($ägare)->get('/tasks?'.ListTodo::FILTER_ASSIGNEE.'=me')->assertOk();
    expect($min->inertiaProps()['filters'][ListTodo::FILTER_ASSIGNEE])->toBe(ListTodo::ASSIGNEE_ME);

    $utan = actingAs($ägare)->get('/tasks?'.ListTodo::FILTER_ASSIGNEE.'=none')->assertOk();
    expect($utan->inertiaProps()['filters'][ListTodo::FILTER_ASSIGNEE])->toBe(ListTodo::ASSIGNEE_NONE);

    // Raden bär ansvarig genom resursen, och bara rätt rad är med.
    $rader = collect($min->inertiaProps()['groups'])->flatten(1);
    expect($rader)->toHaveCount(1)
        ->and($rader->pluck('schedule.title')->all())->toBe(['Min'])
        ->and($rader->first()['assignee'])->toBe([
            'ulid' => $ägare->ulid,
            'name' => $ägare->name,
        ]);
});

it('webbens /tasks?list=done tillämpar ansvarigfiltret', function () {
    withoutVite();

    [, $ägare, , $container] = ansvarigMiljo();
    [$annan] = ansvarigPerson($container, 'write');

    $min = ansvarigUppgift($container, $ägare, 'Min', $ägare->id);
    $annans = ansvarigUppgift($container, $ägare, 'Annans', $annan->id);
    $utan = ansvarigUppgift($container, $ägare, 'Utan', null);

    foreach ([$min, $annans, $utan] as $förekomst) {
        $förekomst->forceFill([
            'status' => ScheduleOccurrence::STATUS_COMPLETED,
            'completed_at' => now(),
        ])->save();
    }

    $svar = actingAs($ägare)->get('/tasks?list=done&'.ListTodo::FILTER_ASSIGNEE.'=me')->assertOk();

    $rader = collect($svar->inertiaProps()['completed']);

    expect($rader)->toHaveCount(1)
        ->and($rader->pluck('schedule.title')->all())->toBe(['Min'])
        ->and($svar->inertiaProps()['filters'][ListTodo::FILTER_ASSIGNEE])->toBe(ListTodo::ASSIGNEE_ME);
});

it('flytten svarar inte med en ansvarig som inte når det nya itemet', function () {
    [$account, $ägare, $headers, $container, $item] = ansvarigMiljo();
    [$ansvarig] = ansvarigPerson($container, 'write');

    $schema = Schedule::factory()->for($item, 'item')->create([
        'assignee_user_id' => $ansvarig->id,
    ]);

    // Målet ligger i en annan container, som den ansvarige inte når. Flytten
    // nollställer henne genom ReleaseUnreachableAssignees; svaret ska visa
    // databasens läge och inte den instans actionen räckte över.
    viloGePro($account);
    $målContainer = Container::factory()->for($account, 'account')->create();
    $mål = Item::factory()->for($målContainer, 'container')->create([
        'name' => 'Nya motorn',
        'created_by_user_id' => $ägare->id,
        'created_by_account_id' => $account->id,
    ]);

    $svar = postJson(ansvarigUrl($container, $item)['schedules'].'/'.$schema->ulid.'/move', [
        'target' => $mål->ulid,
    ], $headers)->assertOk();

    expect($svar->json('data.assignee'))->toBeNull()
        ->and($schema->fresh()->assignee_user_id)->toBeNull()
        ->and($schema->fresh()->item_id)->toBe($mål->id);
});

/**
 * En öppen förekomst i dag, med en valfri ansvarig.
 */
function ansvarigUppgift(Container $container, User $skapare, string $titel, ?int $assigneeId): ScheduleOccurrence
{
    $item = Item::factory()->for($container, 'container')->create([
        'name' => $titel,
        'created_by_user_id' => $skapare->id,
        'created_by_account_id' => $container->account_id,
    ]);

    [, $förekomst] = oppnaForekomst($item, [
        'title' => $titel,
        'recurrence_type' => 'none',
        'anchor_date' => '2026-09-02',
        'assignee_user_id' => $assigneeId,
    ]);

    return $förekomst;
}

/**
 * @return list<string>
 */
function plockaUlid($svar): array
{
    return collect($svar->json('data'))->pluck('ulid')->values()->all();
}

/**
 * Schemat som hör till itemet — filen skapar högst ett per test.
 */
function ansvarigEndaSchema(Item $item): Schedule
{
    return Schedule::query()->where('item_id', $item->id)->sole();
}
