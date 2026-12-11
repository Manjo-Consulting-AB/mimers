<?php

use App\Actions\Inbox\ResolveInbox;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;
use function Pest\Laravel\withoutVite;

/*
 * M149 · issue 693 · Listan över möjliga ansvariga på webbens ytor — se
 * [[ADR-0123 Ansvarig för en uppgift]] § 4, § 5, § 10–12,
 * app/Http/Controllers/ScheduleController.php,
 * app/Http/Controllers/TaskCreateController.php och
 * app/Http/Controllers/InboxController.php.
 *
 * **Proppen är `assignableUsers`** (`[{ulid, name}]`) och kommer ur
 * App\Actions\Schedule\ListAssignableUsers, som är prövad för sig. Här prövas
 * ytorna: att Create och Edit för schemat bär den, att `/tasks/create` och
 * inboxens bearbetning hämtar den med en partiell omladdning för det valda
 * itemet, och att webbens POST och PATCH sparar, byter och tar bort ansvarig.
 *
 * Ett partiellt svar är JSON och ingen sida, så det läses med
 * `->json('props.assignableUsers')` — samma form som
 * tests/Feature/Frontend/MalitemValjareTest.php.
 *
 * Hjälparna har prefixet `ansvarigprop` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

/**
 * Ett ägarkonto med ägaren *Anna Ägare* och medlemmen *Bert Medlem* — namnen
 * ger listans ordning (sorterad på `name`) — en container och ett item.
 *
 * @return array{0: Account, 1: User, 2: User, 3: Container, 4: Item}
 */
function ansvarigpropMiljo(): array
{
    [$account, $owner] = kontoMedMedlem();
    $owner->update(['name' => 'Anna Ägare']);

    $medlem = User::factory()->create(['name' => 'Bert Medlem']);
    $account->users()->attach($medlem, ['role' => 'member']);

    $container = Container::factory()->for($account, 'account')->create();

    $item = Item::factory()->for($container, 'container')->create([
        'name' => 'Motorn',
        'created_by_user_id' => $owner->id,
        'created_by_account_id' => $account->id,
    ]);

    return [$account, $owner, $medlem, $container, $item];
}

/**
 * En partiell omladdning, som klienten gör den.
 *
 * Versionsheadern är den samma middleware skulle svara med — ett anrop med
 * fel version är 409, och det är inte det här provet handlar om.
 *
 * `$komponent` är null när förfrågan saknar `X-Inertia-Partial-Component`, och
 * `$data` är den kommaseparerade listan klienten ber om — Inertia filtrerar
 * bara proppar när komponentheadern matchar sidan som renderas.
 */
function ansvarigpropSvar(User $anvandare, string $url, ?string $komponent, string $data = 'assignableUsers'): TestResponse
{
    app()->forgetScopedInstances();

    $headers = [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(Request::create('/')),
        'X-Inertia-Partial-Data' => $data,
    ];

    if ($komponent !== null) {
        $headers['X-Inertia-Partial-Component'] = $komponent;
    }

    return actingAs($anvandare)->get($url, $headers)->assertOk();
}

/**
 * De möjliga, i propform, med namnen i serverns ordning.
 *
 * @return list<array{ulid: string, name: string}>
 */
function ansvarigpropLista(User $agare, User $medlem): array
{
    return [
        ['ulid' => $agare->ulid, 'name' => 'Anna Ägare'],
        ['ulid' => $medlem->ulid, 'name' => 'Bert Medlem'],
    ];
}

// --- Create och Edit för schemat ------------------------------------------

/*
 * Klart när: Create och Edit för schemat bär `assignableUsers` med de
 * möjliga.
 *
 * Sidorna har itemet och behöver ingen omladdning; listan kommer med sidan.
 */
it('Create för schemat bär de möjliga ansvariga', function () {
    withoutVite();

    [, $owner, $medlem, $container, $item] = ansvarigpropMiljo();

    actingAs($owner)
        ->get("/containers/{$container->ulid}/items/{$item->ulid}/schedules/create")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Containers/Items/Schedules/Create')
            ->where('assignableUsers', ansvarigpropLista($owner, $medlem)));
});

it('Edit för schemat bär de möjliga ansvariga', function () {
    withoutVite();

    [, $owner, $medlem, $container, $item] = ansvarigpropMiljo();

    $schema = Schedule::factory()->for($item, 'item')->create([
        'assignee_user_id' => $owner->id,
    ]);

    actingAs($owner)
        ->get("/containers/{$container->ulid}/items/{$item->ulid}/schedules/{$schema->ulid}/edit")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Containers/Items/Schedules/Edit')
            ->where('assignableUsers', ansvarigpropLista($owner, $medlem))
            ->where('schedule.assignee.ulid', $owner->ulid));
});

// --- den partiella omladdningen -------------------------------------------

/*
 * Klart när: på `/tasks/create` följer listan det valda itemet.
 *
 * Formuläret byter item med målväljaren och hämtar `assignableUsers` på nytt.
 * En användare som bara når itemet på `read` får en TOM lista — inte en 403,
 * som en vanlig sidladdning hade gett — och därmed ritas fältet inte (§ 1).
 */
it('den partiella omladdningen på /tasks/create följer itemet och nekar en read-mottagare', function () {
    [, $owner, $medlem, $container, $item] = ansvarigpropMiljo();

    $svar = ansvarigpropSvar($owner, "/tasks/create?item={$item->ulid}", 'Tasks/Create');

    expect($svar->json('props.assignableUsers'))->toBe(ansvarigpropLista($owner, $medlem));

    $lasare = User::factory()->create();
    beviljaAccess($container, $lasare, 'read', 'member');

    $tom = ansvarigpropSvar($lasare, "/tasks/create?item={$item->ulid}", 'Tasks/Create');

    expect($tom->json('props.assignableUsers'))->toBe([]);
});

/*
 * Klart när: vid bearbetning ur inboxen följer listan det valda itemet, och
 * inboxen själv har ingen ansvarig (§ 12).
 */
it('bearbetningen ur inboxen följer det valda itemet och lämnar inboxen tom', function () {
    [, $owner, $medlem, $container, $item] = ansvarigpropMiljo();

    $svar = ansvarigpropSvar($owner, "/inbox?item={$item->ulid}", 'Inbox/Index');

    expect($svar->json('props.assignableUsers'))->toBe(ansvarigpropLista($owner, $medlem));

    $inbox = app(ResolveInbox::class)->handle($owner);

    $tom = ansvarigpropSvar($owner, "/inbox?item={$inbox->ulid}", 'Inbox/Index');

    expect($tom->json('props.assignableUsers'))->toBe([]);
});

/*
 * Proppen `item` öppnas aldrig av en header.
 *
 * En klient kan be om `assignableUsers,item`, och Inertia filtrerar bara
 * proppar när `X-Inertia-Partial-Component` matchar sidan som renderas. Utan
 * samma villkor som sidladdningen ställer — itemet och containern finns, inte
 * inbox, och `create` på itemet — hade en utomstående fått itemets och
 * containerns namn, och ett item vars container är mjukraderad hade gett 500.
 */
it('en läsare får ett tomt item och en tom lista, inte namnen', function () {
    [, , , $container, $item] = ansvarigpropMiljo();

    $lasare = User::factory()->create();
    beviljaAccess($container, $lasare, 'read', 'member');

    $svar = ansvarigpropSvar($lasare, "/tasks/create?item={$item->ulid}", 'Tasks/Create', 'assignableUsers,item');

    expect($svar->json('props.item'))->toBeNull()
        ->and($svar->json('props.assignableUsers'))->toBe([]);

    $kropp = $svar->getContent();

    expect(str_contains($kropp, 'Motorn'))->toBeFalse()
        ->and(str_contains($kropp, $container->name))->toBeFalse();
});

it('en utomstående utan Partial-Component-header får varken item eller lista', function () {
    [, , , $container, $item] = ansvarigpropMiljo();

    $utomstaende = User::factory()->create();

    $svar = ansvarigpropSvar($utomstaende, "/tasks/create?item={$item->ulid}", null, 'assignableUsers');

    expect($svar->json('props.item'))->toBeNull()
        ->and($svar->json('props.assignableUsers'))->toBe([]);

    $kropp = $svar->getContent();

    expect(str_contains($kropp, 'Motorn'))->toBeFalse()
        ->and(str_contains($kropp, $container->name))->toBeFalse();
});

// --- skrivningarna --------------------------------------------------------

/*
 * Klart när: att skapa en uppgift genom webben med en möjlig ansvarig sparar
 * henne.
 */
it('en POST med en möjlig ansvarig sparar henne', function () {
    [, $owner, $medlem, $container, $item] = ansvarigpropMiljo();

    actingAs($owner)
        ->post(
            "/containers/{$container->ulid}/items/{$item->ulid}/schedules",
            forekomstSchemaKropp(['assignee' => $medlem->ulid]),
        )
        ->assertRedirect();

    $schema = Schedule::query()->latest('id')->first();

    expect($schema)->not->toBeNull()
        ->and($schema->assignee_user_id)->toBe($medlem->id);
});

/*
 * Klart när: ett omöjligt val ger ett fältfel på `assignee`.
 *
 * Felkoden är `schedule.assignee_not_eligible`, och webbens lager översätter
 * den till en mening på fältet (App\Support\Frontend\ApiErrorTranslator).
 */
it('en omöjlig ansvarig ger ett fältfel på assignee', function () {
    [, $owner, , $container, $item] = ansvarigpropMiljo();

    $utomstaende = User::factory()->create();

    actingAs($owner)
        ->from("/containers/{$container->ulid}/items/{$item->ulid}/schedules/create")
        ->post(
            "/containers/{$container->ulid}/items/{$item->ulid}/schedules",
            forekomstSchemaKropp(['assignee' => $utomstaende->ulid]),
        )
        ->assertSessionHasErrors('assignee');

    expect(session('errors')->get('assignee')[0])
        ->toBe("That person can't be assigned. They need edit access to the item.");

    expect(Schedule::query()->count())->toBe(0);
});

/*
 * Klart när: att ändra en uppgift genom webben byter och tar bort ansvarig.
 */
it('en PATCH byter och tar bort ansvarig', function () {
    [, $owner, $medlem, $container, $item] = ansvarigpropMiljo();

    $schema = Schedule::factory()->for($item, 'item')->create([
        'assignee_user_id' => $owner->id,
    ]);

    $url = "/containers/{$container->ulid}/items/{$item->ulid}/schedules/{$schema->ulid}";

    actingAs($owner)->patch($url, ['assignee' => $medlem->ulid])->assertRedirect();

    expect($schema->fresh()->assignee_user_id)->toBe($medlem->id);

    actingAs($owner)->patch($url, ['assignee' => null])->assertRedirect();

    expect($schema->fresh()->assignee_user_id)->toBeNull();
});
