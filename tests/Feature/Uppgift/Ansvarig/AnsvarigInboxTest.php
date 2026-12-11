<?php

use App\Actions\Inbox\ResolveInbox;
use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Support\Carbon;

use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
 * M149 · issue 2310 · Den ansvarige i inboxen — [[ADR-0123 Ansvarig för en
 * uppgift]] § 12. Inboxen har ingen ansvarig, men när uppgiften bearbetas
 * prövas fältet mot MÅLITEMET, som när uppgiften skapas där.
 *
 * kontoMedMedlem() är den delade hjälparen i tests/Support/Testhjalpare.php.
 */

beforeEach(function (): void {
    Carbon::setTestNow('2026-09-02 10:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * Ett konto med en medlem, en container med ett item, och användarens inbox.
 *
 * @return array{0: Account, 1: User, 2: array<string, string>, 3: Container, 4: Item, 5: Item}
 */
function ansvarigInboxMiljo(): array
{
    [$account, $user, $headers] = kontoMedMedlem();

    $container = Container::factory()->for($account, 'account')->create();

    $mål = Item::factory()->for($container, 'container')->create([
        'name' => 'Motorn',
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);

    $inbox = app(ResolveInbox::class)->handle($user);

    return [$account, $user, $headers, $container, $mål, $inbox];
}

it('bearbetning ur inboxen med assignee sätter den ansvarige på det nya itemet', function () {
    [, $user, $headers, , $mål, $inbox] = ansvarigInboxMiljo();

    $schema = Schedule::factory()->for($inbox, 'item')->create([
        'title' => 'Oljebyte',
        'recurrence_type' => 'none',
        'anchor_date' => '2026-09-02',
    ]);

    $svar = postJson("/api/inbox/tasks/{$schema->ulid}/process", [
        'target' => $mål->ulid,
        'gtd_list' => 'next',
        'assignee' => $user->ulid,
    ], $headers)->assertOk();

    expect($svar->json('data.assignee'))->toBe([
        'ulid' => $user->ulid,
        'name' => $user->name,
    ]);

    $schema->refresh();

    expect((int) $schema->item_id)->toBe((int) $mål->id)
        ->and($schema->assignee_user_id)->toBe($user->id);
});

it('ett schema som ligger kvar i inboxen tar inte emot en ansvarig', function () {
    [, $user, $headers, , , $inbox] = ansvarigInboxMiljo();

    $schema = Schedule::factory()->for($inbox, 'item')->create([
        'title' => 'Oljebyte',
        'recurrence_type' => 'none',
        'anchor_date' => '2026-09-02',
    ]);

    // Även om användaren når sitt eget inbox-item ger `ListAssignableUsers`
    // `false` för en inbox, så felet är samma som för ett omöjligt val.
    $url = "/api/containers/{$inbox->container->ulid}/items/{$inbox->ulid}/schedules/{$schema->ulid}";

    $svar = patchJson($url, ['assignee' => $user->ulid], $headers)->assertStatus(422);

    $svar->assertJsonPath('error.code', 'schedule.assignee_not_eligible')
        ->assertJsonPath('error.data', []);

    expect($schema->fresh()->assignee_user_id)->toBeNull();
});
