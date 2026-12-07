<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;

/*
 * M130 · #2124 · knapparnas väg, `GET /getting-started/go/{key}`, se
 * App\Http\Controllers\GettingStartedController och [[ADR-0118
 * Kom igång-centret]] § 5 och § 8.
 *
 * Varje `do`-steg har ett `target` — ett namn, inte en adress — och provet
 * prövar att kontrollern översätter det till rätt rutt. Saknas den egna
 * containern går målet till `containers.create`, och ett `not_applicable`-steg
 * går till planen. En okänd nyckel och ett `learn`-steg ger 404.
 *
 * Hjälparna har prefixet `knapp` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * @return array{0: Account, 1: User}
 */
function knappKonto(string $plan = 'free'): array
{
    $konto = Account::factory()->create();
    $person = User::factory()->create();
    $konto->users()->attach($person, ['role' => 'owner']);

    if ($plan !== 'free') {
        Subscription::factory()
            ->for($konto)
            ->for(Plan::query()->where('code', $plan)->firstOrFail())
            ->create();
    }

    return [$konto, $person];
}

function knappContainer(Account $konto): Container
{
    return Container::factory()->create(['account_id' => $konto->id]);
}

function knappItem(Container $container, User $person): Item
{
    return Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $person->id,
        'created_by_account_id' => $container->account_id,
        'billed_account_id' => $container->account_id,
    ]);
}

/**
 * Följer knappen och svarar med målet.
 */
function knappGa(User $person, string $nyckel): TestResponse
{
    return actingAs($person)->get("/getting-started/go/{$nyckel}");
}

it('kräver inloggning', function () {
    withoutVite();

    get('/getting-started/go/create_container')->assertRedirect('/login');
});

/*
 * Klart när: varje `do`-steg skickar till sitt mål.
 *
 * Utan egen container går de mål som kräver en till `containers.create`;
 * `upload_document` faller tillbaka på inboxen när inget räknat item finns.
 */
it('skickar varje do-steg till sitt mål utan egen container', function () {
    withoutVite();

    [, $person] = knappKonto();

    knappGa($person, 'create_container')->assertRedirect(route('containers.create'));
    knappGa($person, 'add_item')->assertRedirect(route('containers.create'));
    knappGa($person, 'upload_document')->assertRedirect(route('inbox'));
    knappGa($person, 'create_task')->assertRedirect(route('tasks.create'));
    knappGa($person, 'add_field')->assertRedirect(route('containers.create'));
    knappGa($person, 'secure_account')->assertRedirect(route('settings.security'));
    knappGa($person, 'share_container')->assertRedirect(route('containers.create'));

    // Free saknar MCP: `connect_agent` är en teaser och går till planen.
    knappGa($person, 'connect_agent')->assertRedirect(route('settings.plan'));
});

it('skickar de containerbundna stegen till den egna containern', function () {
    withoutVite();

    [$konto, $person] = knappKonto();
    $container = knappContainer($konto);

    knappGa($person, 'add_item')->assertRedirect(route('containers.items.create', $container));
    knappGa($person, 'add_field')->assertRedirect(route('containers.fields', $container));
    knappGa($person, 'share_container')->assertRedirect(route('containers.sharing', $container));
});

it('skickar upload_document till det räknade itemet', function () {
    withoutVite();

    [$konto, $person] = knappKonto();
    $container = knappContainer($konto);
    $item = knappItem($container, $person);

    knappGa($person, 'upload_document')
        ->assertRedirect(route('containers.items.show', [$container, $item, 'tab' => 'attachments']));
});

it('skickar connect_agent till agentinställningarna på Pro+', function () {
    withoutVite();

    [, $person] = knappKonto('pro');

    knappGa($person, 'connect_agent')->assertRedirect(route('settings.agents'));
});

/*
 * Klart när: den egna containern är den som skapades senast.
 */
it('väljer den container som skapades senast', function () {
    withoutVite();

    [$konto, $person] = knappKonto();

    Carbon::setTestNow(now());
    $aldre = knappContainer($konto);

    Carbon::setTestNow(now()->addMinute());
    $senare = knappContainer($konto);

    knappGa($person, 'add_item')->assertRedirect(route('containers.items.create', $senare));
});

/*
 * Klart när: upload_document går till det räknade item som skapades först.
 */
it('väljer det räknade item som skapades först', function () {
    withoutVite();

    [$konto, $person] = knappKonto();
    $container = knappContainer($konto);

    Carbon::setTestNow(now());
    $forsta = knappItem($container, $person);

    Carbon::setTestNow(now()->addMinute());
    knappItem($container, $person);

    knappGa($person, 'upload_document')
        ->assertRedirect(route('containers.items.show', [$container, $forsta, 'tab' => 'attachments']));
});

/*
 * Klart när: en okänd nyckel och ett `learn`-steg ger 404.
 */
it('svarar 404 för en okänd nyckel och för ett learn-steg', function () {
    withoutVite();

    [, $person] = knappKonto();

    knappGa($person, 'okand-nyckel')->assertNotFound();
    knappGa($person, 'containers_and_items')->assertNotFound();
    knappGa($person, 'structure')->assertNotFound();
});
