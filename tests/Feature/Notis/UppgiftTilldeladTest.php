<?php

use App\Actions\Inbox\ProcessInboxTask;
use App\Actions\Inbox\ResolveInbox;
use App\Actions\Schedule\CreateSchedule;
use App\Actions\Schedule\ReleaseUnreachableAssignees;
use App\Actions\Schedule\UpdateSchedule;
use App\Models\Account;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\NotificationPreference;
use App\Models\Schedule;
use App\Models\User;
use App\Support\Notification\NotificationTarget;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Lang;

/*
 * ADR-0123 § 13 · Den som blir ansvarig för en uppgift får notisen
 * `task.assigned`, i appen och som mejl direkt. Se
 * App\Actions\Notification\NotifyTaskAssigned och [[Notiser]] § notification.
 *
 * kontoMedMedlem() och beviljaAccess() är globala testhjälpare i
 * tests/Support/Testhjalpare.php. Hjälparna här har prefixet
 * `uppgiftTilldelad` — Pest lägger alla testfiler i samma namnrymd.
 *
 * Klockan fryses: dedupe-nyckeln bär sekunden, och provet ska inte bero på
 * när sviten körs.
 */

beforeEach(function () {
    Carbon::setTestNow('2026-09-02 10:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Ett ägarkonto med en ägare, en container och ett item, plus en medlem som
 * når itemet på `write` genom en delegerad container_access-rad.
 *
 * @return array{0: Account, 1: User, 2: User, 3: Container, 4: Item}
 */
function uppgiftTilldeladBas(): array
{
    [$account, $ägare] = kontoMedMedlem();
    $container = Container::factory()->for($account, 'account')->create(['name' => 'Vindil']);
    $item = Item::factory()->for($container, 'container')->create([
        'name' => 'Motor',
        'created_by_user_id' => $ägare->id,
        'created_by_account_id' => $account->id,
    ]);

    [, $medlem] = kontoMedMedlem();
    beviljaAccess($container, $medlem, 'write', 'member');

    return [$account, $ägare, $medlem, $container, $item];
}

/**
 * Skapar en uppgift genom CreateSchedule — samma väg som webben, API:et och
 * agenten. `$assignee = null` ger en uppgift utan ansvarig.
 */
function uppgiftTilldeladSkapa(Item $item, User $actor, ?User $assignee, string $titel = 'Byt impeller'): Schedule
{
    return app(CreateSchedule::class)->handle(
        $item,
        $actor,
        new Schedule([
            'title' => $titel,
            'recurrence_type' => 'none',
            'anchor_date' => '2026-09-02',
        ]),
        null,
        $assignee?->ulid,
    );
}

it('ger den nya ansvarige en rad med in_app sänd och e-post väntande, utan digest', function () {
    [, $ägare, $medlem, , $item] = uppgiftTilldeladBas();

    uppgiftTilldeladSkapa($item, $ägare, $medlem);

    $notis = Notification::query()->sole();

    expect($notis->type)->toBe(Notification::TYPE_TASK_ASSIGNED)
        ->and((int) $notis->user_id)->toBe((int) $medlem->id)
        ->and((int) $notis->container_id)->toBe((int) $item->container_id);

    $leveranser = $notis->deliveries()->get()->keyBy('channel');

    expect($leveranser)->toHaveCount(2)
        ->and($leveranser[NotificationDelivery::CHANNEL_IN_APP]->status)
        ->toBe(NotificationDelivery::STATUS_SENT)
        ->and($leveranser[NotificationDelivery::CHANNEL_IN_APP]->read_at)->toBeNull()
        ->and($leveranser[NotificationDelivery::CHANNEL_EMAIL]->status)
        ->toBe(NotificationDelivery::STATUS_PENDING)
        ->and($leveranser[NotificationDelivery::CHANNEL_EMAIL]->digest)->toBeFalse();
});

it('bär titel, item, container och assigned_by i payloaden, aldrig en e-postadress', function () {
    [, $ägare, $medlem, , $item] = uppgiftTilldeladBas();

    uppgiftTilldeladSkapa($item, $ägare, $medlem);

    $notis = Notification::query()->sole();

    expect($notis->payload)->toBe([
        'title' => 'Byt impeller',
        'item' => 'Motor',
        'container' => 'Vindil',
        'assigned_by' => $ägare->name,
    ])
        ->and(json_encode($notis->payload))->not->toContain('@');
});

it('ger ingen rad när man tilldelar sig själv', function () {
    [, $ägare, , , $item] = uppgiftTilldeladBas();

    uppgiftTilldeladSkapa($item, $ägare, $ägare);

    expect(Notification::query()->count())->toBe(0);
});

it('ger en rad till den nya ansvarige och ingen till den gamla när ansvarig byts', function () {
    [, $ägare, $medlem, , $item] = uppgiftTilldeladBas();

    $schema = Schedule::factory()->for($item, 'item')->create([
        'title' => 'Byt impeller',
        'assignee_user_id' => $ägare->id,
    ]);

    app(UpdateSchedule::class)->handle($schema, $ägare, $medlem->ulid, assigneeGiven: true);

    expect(Notification::query()->count())->toBe(1)
        ->and(Notification::query()->where('user_id', $ägare->id)->count())->toBe(0);

    $notis = Notification::query()->sole();

    expect((int) $notis->user_id)->toBe((int) $medlem->id)
        ->and($notis->payload['assigned_by'])->toBe($ägare->name);
});

it('ger ingen rad när en PATCH lämnar den ansvarige orörd', function () {
    [, $ägare, $medlem, , $item] = uppgiftTilldeladBas();

    $schema = Schedule::factory()->for($item, 'item')->create([
        'title' => 'Byt impeller',
        'assignee_user_id' => $medlem->id,
    ]);

    $schema->title = 'Byt impeller igen';

    app(UpdateSchedule::class)->handle($schema, $ägare);

    expect($schema->fresh()->assignee_user_id)->toBe($medlem->id)
        ->and(Notification::query()->count())->toBe(0);
});

it('ger ingen rad när ansvaret tas bort', function () {
    [, $ägare, $medlem, , $item] = uppgiftTilldeladBas();

    $schema = Schedule::factory()->for($item, 'item')->create([
        'title' => 'Byt impeller',
        'assignee_user_id' => $medlem->id,
    ]);

    app(UpdateSchedule::class)->handle($schema, $ägare, null, assigneeGiven: true);

    expect($schema->fresh()->assignee_user_id)->toBeNull()
        ->and(Notification::query()->count())->toBe(0);
});

it('ger ingen rad när nollställningen tar bort en ansvarig som tappat write', function () {
    [, $ägare, $medlem, $container, $item] = uppgiftTilldeladBas();

    $schema = Schedule::factory()->for($item, 'item')->create([
        'title' => 'Byt impeller',
        'assignee_user_id' => $medlem->id,
    ]);

    // Åtkomsten är återkallad men kolumnen står kvar tills actionen prövar
    // henne mot itemets `write` (ADR-0123 § 8).
    ContainerAccess::query()
        ->where('grantee_type', 'user')
        ->where('grantee_id', $medlem->id)
        ->update(['revoked_at' => now()]);

    $nollställda = app(ReleaseUnreachableAssignees::class)->handle($container);

    expect($nollställda)->toBe(1)
        ->and($schema->fresh()->assignee_user_id)->toBeNull()
        ->and(Notification::query()->count())->toBe(0);
});

it('ger en rad när en uppgift bearbetas ur inboxen med en ansvarig', function () {
    [$account, $ägare, $medlem, $container] = uppgiftTilldeladBas();

    $mål = Item::factory()->for($container, 'container')->create([
        'name' => 'Motorn',
        'created_by_user_id' => $ägare->id,
        'created_by_account_id' => $account->id,
    ]);

    $inbox = app(ResolveInbox::class)->handle($ägare);

    $schema = Schedule::factory()->for($inbox, 'item')->create([
        'title' => 'Oljebyte',
        'recurrence_type' => 'none',
        'anchor_date' => '2026-09-02',
    ]);

    // Klockan fryst i beforeEach gör att två anrop inom samma transaktion får
    // samma dedupe-nyckel och dubbletten försvinner. Här går klockan framåt
    // när första raden skrivs, så en andra notis hade fått en egen sekund —
    // provet kräver därför att bearbetningen bara skapar EN rad.
    Notification::created(fn () => Carbon::setTestNow(now()->addSecond()));

    $bearbetad = app(ProcessInboxTask::class)->handle(
        $schema,
        $mål,
        $ägare,
        'next',
        null,
        [],
        $medlem->ulid,
        assigneeGiven: true,
    );

    expect((int) $bearbetad->assignee_user_id)->toBe((int) $medlem->id)
        ->and(Notification::query()->count())->toBe(1);

    $notis = Notification::query()->sole();

    expect((int) $notis->user_id)->toBe((int) $medlem->id)
        ->and($notis->payload['assigned_by'])->toBe($ägare->name);
});

it('ger en rad när en agent tilldelar någon annan, med agentens användare som assigned_by', function () {
    config(['mcp.enabled' => true]);
    mcpSakerstallNycklar();

    [$agent, $token, $agentensAnvändare] = mcpAgentMedToken();

    $container = mcpEgenContainer($agent);

    $item = Item::factory()->create([
        'container_id' => $container->id,
        'name' => 'Motorn',
    ]);

    $medlem = User::factory()->create(['name' => 'Medlem']);
    beviljaAccess($container, $medlem, 'write', 'member');

    $skapat = mcpResultat(mcpVerktyg($token, 'schedules_create', [
        'item' => $item->ulid,
        'title' => 'Oljebyte',
        'recurrence_type' => 'none',
        'anchor_date' => '2026-09-02',
        'assignee' => $medlem->ulid,
    ]));

    expect($skapat['assignee'])->toBe([
        'ulid' => $medlem->ulid,
        'name' => $medlem->name,
    ]);

    // `agent.connected` skrevs när agenten anslöts; här gäller bara
    // tilldelningen.
    $notis = Notification::query()->where('type', Notification::TYPE_TASK_ASSIGNED)->sole();

    expect((int) $notis->user_id)->toBe((int) $medlem->id)
        ->and($notis->payload['assigned_by'])->toBe($agentensAnvändare->name);
});

it('stoppar mejlet när e-postpreferensen är avslagen', function () {
    [, $ägare, $medlem, , $item] = uppgiftTilldeladBas();

    NotificationPreference::factory()->create([
        'user_id' => $medlem->id,
        'type' => Notification::TYPE_TASK_ASSIGNED,
        'channel' => NotificationDelivery::CHANNEL_EMAIL,
        'enabled' => false,
        'digest' => false,
    ]);

    uppgiftTilldeladSkapa($item, $ägare, $medlem);

    $notis = Notification::query()->sole();
    $leveranser = $notis->deliveries()->get();

    expect($leveranser)->toHaveCount(1)
        ->and($leveranser->first()->channel)->toBe(NotificationDelivery::CHANNEL_IN_APP);
});

it('länkar raden till itemets sida och ger ingen länk när schemat är raderat', function () {
    [, $ägare, $medlem, $container, $item] = uppgiftTilldeladBas();

    $schema = uppgiftTilldeladSkapa($item, $ägare, $medlem);

    $notis = Notification::query()->sole();

    expect(app(NotificationTarget::class)->for($notis))
        ->toBe(route('containers.items.show', [$container, $item], false));

    $schema->delete();

    expect(app(NotificationTarget::class)->for($notis->fresh()))->toBeNull();
});

it('har texterna i notiser.php och ui.php', function () {
    expect(Lang::get('notiser.task_assigned.subject', ['assigned_by' => 'Anna', 'title' => 'Byt impeller'], 'en'))
        ->toBe('Anna assigned you "Byt impeller"')
        ->and(Lang::get('notiser.task_assigned.line', [
            'assigned_by' => 'Anna',
            'title' => 'Byt impeller',
            'item' => 'Motor',
            'container' => 'Vindil',
        ], 'en'))
        ->toBe('Anna assigned you the task "Byt impeller" on "Motor" in the container "Vindil". Reminders for it now come to you.')
        ->and(Lang::get('notiser.unsubscribe.types.task_assigned', [], 'en'))
        ->toBe('task assignment notices')
        ->and(Lang::get('ui.inbox.task.assigned', [
            'assigned_by' => 'Anna',
            'title' => 'Byt impeller',
            'item' => 'Motor',
        ], 'en'))
        ->toBe('Anna assigned you Byt impeller on Motor')
        ->and(Lang::get('ui.notifications.list.type.task.assigned', [
            'assigned_by' => 'Anna',
            'title' => 'Byt impeller',
            'item' => 'Motor',
        ], 'en'))
        ->toBe('Anna assigned you Byt impeller on Motor')
        ->and(Lang::get('ui.notifications.type.task.assigned.label', [], 'en'))
        ->toBe('Task assigned to you')
        ->and(Lang::get('ui.notifications.type.task.assigned.description', [], 'en'))
        ->toBe('When someone makes you responsible for a task.');
});
