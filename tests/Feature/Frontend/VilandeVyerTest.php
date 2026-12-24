<?php

use App\Actions\Container\ListShellContainers;
use App\Actions\Item\ListCreatableItems;
use App\Models\Container;
use App\Models\Item;
use App\Models\User;
use App\Support\Plan\DormantContainers;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/*
 * Issue 2799 · M191 · [[ADR-0138 Vilande containrar]] § 3 och 5. Free-konto
 * med en aktiv (äldst) och en vilande container. Proppen `dormant` står i
 * alla svar, `locked` är oförändrad, och märket, rutan, de tomma flikarna
 * och sökraden ritas ur texterna i lang/. Hjälparna har prefixet `vilvy`.
 */

beforeEach(fn () => DormantContainers::flush());
afterEach(fn () => DormantContainers::flush());

/** @return array{user: User, aktiv: Container, vilande: Container} */
function vilvyMiljo(): array
{
    [$konto, $user] = kontoMedMedlem();

    $aktiv = Container::factory()->for($konto, 'account')->create(['name' => 'Aktivboxen', 'created_at' => now()->subDays(2)]);
    $vilande = Container::factory()->for($konto, 'account')->create(['name' => 'Vilolådan', 'created_at' => now()->subDay()]);

    DormantContainers::flush();

    return compact('user', 'aktiv', 'vilande');
}

function vilvyKalla(string $fil): string
{
    return file_get_contents(base_path($fil));
}

it('bär dormant i alla fem svaren och låter locked vara tvåfaktor', function () {
    ['user' => $user, 'aktiv' => $aktiv, 'vilande' => $vilande] = vilvyMiljo();
    $item = Item::factory()->for($vilande, 'container')->create(['created_by_user_id' => $user->id, 'created_by_account_id' => $vilande->account_id]);

    actingAs($user);

    // Containerlistan.
    $lista = collect(get('/containers')->inertiaProps('containers'))->keyBy('ulid');
    expect($lista[$aktiv->ulid]['dormant'])->toBeFalse()->and($lista[$vilande->ulid]['dormant'])->toBeTrue();

    // Skalets sidopanel.
    $panel = collect(app(ListShellContainers::class)->handle($user))->flatMap(fn ($g) => $g['containers'])->keyBy('ulid');
    expect($panel[$vilande->ulid]['dormant'])->toBeTrue()
        ->and($panel[$vilande->ulid]['locked'])->toBeFalse()
        ->and($panel[$aktiv->ulid]['dormant'])->toBeFalse();

    // Dashboardens kort.
    $kort = collect(get('/dashboard')->inertiaProps('containerGroups'))->flatMap(fn ($g) => $g['containers'])->keyBy('ulid');
    expect($kort[$vilande->ulid]['dormant'])->toBeTrue()
        ->and($kort[$aktiv->ulid]['dormant'])->toBeFalse()
        ->and($kort[$vilande->ulid]['locked'])->toBeFalse();

    // Containerns och objektens sidor.
    get("/containers/{$vilande->ulid}")->assertInertia(fn (Assert $page) => $page->where('container.dormant', true));
    get("/containers/{$aktiv->ulid}")->assertInertia(fn (Assert $page) => $page->where('container.dormant', false));
    get("/containers/{$vilande->ulid}/items/{$item->ulid}")->assertInertia(fn (Assert $page) => $page->where('container.dormant', true));
});

it('har texterna ordagrant på båda språken', function () {
    $en = require base_path('lang/en/ui.php');
    $sv = require base_path('lang/sv/ui/container.php');

    expect($en['container']['dormant'])->toBe([
        'badge' => 'Paused',
        'title' => 'This container is paused',
        'owner' => 'Your plan includes one container. You can read, export and delete what is here, but not change it. Reminders are off.',
        'shared' => "The owner's plan includes fewer containers. You can read what is here, but not change it. Reminders are off.",
        'link' => 'View your plan',
        'tab_empty' => 'Tasks and costs are not listed while the container is paused. Open an item to see what belongs to it.',
        'search_note_one' => 'One paused container is not included in the search.',
        'search_note' => ':count paused containers are not included in the search.',
    ]);

    expect($sv['dormant'])->toBe([
        'badge' => 'Vilande',
        'title' => 'Den här containern vilar',
        'owner' => 'Din plan har en container. Du kan läsa, exportera och radera det som finns här, men inte ändra det. Påminnelserna är avstängda.',
        'shared' => 'Ägarens plan har färre containrar. Du kan läsa det som finns här, men inte ändra det. Påminnelserna är avstängda.',
        'link' => 'Visa din plan',
        'tab_empty' => 'Uppgifter och kostnader listas inte medan containern vilar. Öppna ett objekt för att se det som hör till det.',
        'search_note_one' => 'En vilande container är inte med i sökningen.',
        'search_note' => ':count vilande containrar är inte med i sökningen.',
    ]);
});

it('ritar märket i de tre listorna', function () {
    foreach (['resources/js/components/ContainerCard.vue', 'resources/js/components/ShellContainerList.vue', 'resources/js/pages/Containers/Index.vue'] as $fil) {
        $kalla = vilvyKalla($fil);
        expect($kalla)->toContain('container.dormant')->toContain("t('container.dormant.badge')");
    }

    // Kortet visar inga tal medan containern vilar.
    expect(vilvyKalla('resources/js/components/ContainerCard.vue'))->toContain('v-else class="flex flex-wrap gap-x-4');
});

it('ritar rutan överst i layouten, med länk bara för ägaren', function () {
    $layout = vilvyKalla('resources/js/layouts/ContainerLayout.vue');

    expect($layout)
        ->toContain("t('container.dormant.title')")
        ->toContain("isOwner ? t('container.dormant.owner') : t('container.dormant.shared')")
        ->toContain('v-if="isOwner"')
        ->toContain('href="/settings/plan"')
        ->toContain("t('container.dormant.link')");

    // Länken ligger bakom ägarspärren och ingen annanstans i rutan.
    expect(substr_count($layout, '/settings/plan'))->toBe(1);
});

it('ger ägaren och mottagaren olika vyer av samma vilande container', function () {
    ['user' => $agare, 'vilande' => $vilande] = vilvyMiljo();
    $mottagare = User::factory()->create();
    beviljaAccess($vilande, $mottagare, 'read', 'member');
    DormantContainers::flush();

    foreach ([$agare, $mottagare] as $anvandare) {
        actingAs($anvandare);
        get("/containers/{$vilande->ulid}")->assertInertia(fn (Assert $page) => $page
            ->where('container.dormant', true)
            ->where('container.account', $vilande->account->ulid));
    }

    $kontoUlider = fn (User $u) => $u->accounts()->pluck('account.ulid')->all();
    expect($kontoUlider($agare))->toContain($vilande->account->ulid)
        ->and($kontoUlider($mottagare))->not->toContain($vilande->account->ulid);
});

it('döljer knapparna för att skapa och ändra men behåller radering och export', function () {
    ['user' => $user, 'aktiv' => $aktiv, 'vilande' => $vilande] = vilvyMiljo();

    actingAs($user);

    get("/containers/{$vilande->ulid}/tasks")->assertInertia(fn (Assert $page) => $page->where('can.update', false));
    get("/containers/{$aktiv->ulid}/tasks")->assertInertia(fn (Assert $page) => $page->where('can.update', true));

    get('/containers')->assertInertia(function (Assert $page) use ($vilande) {
        $rad = collect($page->toArray()['props']['containers'])->firstWhere('ulid', $vilande->ulid);
        expect($rad['can']['update'])->toBeFalse();
    });

    // Raderingsflaggan bor på inställningssidan, inte i listraden.
    get("/containers/{$vilande->ulid}/edit")->assertInertia(fn (Assert $page) => $page
        ->where('can.update', false)
        ->where('can.delete', true));

    get("/containers/{$vilande->ulid}/export")->assertOk();
});

it('väljer inte en vilande container i Create', function () {
    ['user' => $user, 'aktiv' => $aktiv, 'vilande' => $vilande] = vilvyMiljo();

    // Create listar bara containrar med objekt.
    Item::factory()->for($aktiv, 'container')->create();
    Item::factory()->for($vilande, 'container')->create();

    $mal = collect(app(ListCreatableItems::class)->handle($user))->pluck('container.ulid')->all();

    expect($mal)->toContain($aktiv->ulid)
        ->and($mal)->not->toContain($vilande->ulid);
});

it('visar tab_empty i flikarna Tasks och Finances', function () {
    expect(vilvyKalla('resources/js/pages/Containers/Tasks.vue'))->toContain("t('container.dormant.tab_empty')");
    expect(vilvyKalla('resources/js/pages/Containers/Costs.vue'))->toContain("t('container.dormant.tab_empty')");
});

it('skickar antalet vilande containrar till sökningen, också utan träff', function () {
    ['user' => $user] = vilvyMiljo();

    actingAs($user);

    get('/search?q=finnsinte')->assertInertia(fn (Assert $page) => $page
        ->where('dormantCount', 1)
        ->where('results', []));

    $sok = vilvyKalla('resources/js/pages/Search.vue');
    expect($sok)
        ->toContain("t('container.dormant.search_note_one')")
        ->toContain("t('container.dormant.search_note', { count: dormantCount })")
        ->toContain('v-if="dormantCount > 0"');
});

it('skickar dormantCount noll när inget vilar', function () {
    [$konto, $user] = kontoMedMedlem();
    Container::factory()->for($konto, 'account')->create();
    DormantContainers::flush();

    actingAs($user);

    get('/search?q=x')->assertInertia(fn (Assert $page) => $page->where('dormantCount', 0));
});
