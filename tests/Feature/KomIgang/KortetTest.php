<?php

use App\Models\Account;
use App\Models\Attachment;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\ItemField;
use App\Models\Plan;
use App\Models\Schedule;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\flushSession;
use function Pest\Laravel\withoutVite;

/*
 * M130 · #2124 · kom igång-brickan på dashboarden, se
 * App\Http\Controllers\DashboardController,
 * resources/js/components/HeroGettingStarted.vue och [[ADR-0118
 * Kom igång-centret]] § 8 och § 9 samt § Tillägg 2026-12-08.
 *
 * Brickan ersatte informationsytan och sedan kortet i högerkolumnen (issue
 * #2209): den visar rekommenderat steg och räknarna, och hela ytan är en länk
 * till `/getting-started`. Döljningen och *Show on the dashboard* skrivs av
 * sidan och prövas fortfarande här — krysset sitter inte längre på
 * dashboarden. Utan en rekommendation — allt är klart — ritas ingen bricka.
 * Här prövas också att tipsytan och `POST /tips/dismiss` är borta.
 *
 * Hjälparna har prefixet `kort` — Pest lägger alla testfiler i samma namnrymd
 * när hela sviten körs.
 */

/**
 * @return array{0: Account, 1: User}
 */
function kortKonto(string $plan = 'free'): array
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

function kortContainer(Account $konto): Container
{
    return Container::factory()->create(['account_id' => $konto->id]);
}

function kortItem(Container $container, User $person): Item
{
    return Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $person->id,
        'created_by_account_id' => $container->account_id,
        'billed_account_id' => $container->account_id,
    ]);
}

/**
 * En agentrad, som `EvaluateProgress::evaluateAgent()` frågar efter.
 */
function kortAgent(User $person, Account $konto): void
{
    DB::table('agent')->insert([
        'ulid' => (string) Str::ulid(),
        'user_id' => $person->id,
        'account_id' => $konto->id,
        'oauth_client_id' => (string) Str::uuid(),
        'name' => 'Claude',
        'paused_at' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * Allt som gör alla åtta `do`-steg klara.
 */
function kortAlltKlart(): User
{
    [$konto, $person] = kortKonto('pro');

    $container = kortContainer($konto);
    $item = kortItem($container, $person);

    Attachment::factory()->for($item, 'item')->create([
        'kind' => 'document',
        'billed_account_id' => $konto->id,
    ]);

    Schedule::factory()->for($item, 'item')->create();
    ItemField::factory()->create(['container_id' => $container->id]);
    $person->forceFill(['totp_confirmed_at' => now()])->save();

    ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'grantee_type' => 'user',
        'grantee_id' => $person->id,
        'granted_by_user_id' => $person->id,
    ]);

    kortAgent($person, $konto);

    return $person;
}

/**
 * `gettingStarted` ur dashboardsvaret.
 *
 * @return array{recommended: string, completed: int, total: int}|null
 */
function kortPropp(User $person): ?array
{
    return actingAs($person)->get('/dashboard')->assertOk()->inertiaProps()['gettingStarted'];
}

/*
 * Klart när: dashboarden visar brickan med rekommendationen.
 */
it('skickar rekommenderat steg och räknarna till dashboarden', function () {
    withoutVite();

    [, $person] = kortKonto();

    expect(kortPropp($person))->toBe([
        'recommended' => 'create_container',
        'completed' => 0,
        'total' => 7,
    ]);

    // Brickan ritas bara när proppen finns. Hela ytan är en länk till sidan
    // och bär steg och förlopp; den har varken stegets `go`-adress eller
    // krysset, som båda bor på `/getting-started`.
    $kort = File::get(resource_path('js/components/HeroGettingStarted.vue'));

    expect($kort)->toContain("t('getting_started.progress'")
        ->toContain('href="/getting-started"');

    expect($kort)->not->toContain('/getting-started/go/');
    expect($kort)->not->toContain('/tips/getting_started/dismiss');

    expect(File::get(resource_path('js/pages/Dashboard.vue')))
        ->toContain('v-if="props.gettingStarted"')
        ->toContain('<HeroGettingStarted');
});

/*
 * Klart när: döljningen stänger av brickan, också i en annan session för
 * samma person. Krysset sitter på `/getting-started`; raden den skriver är
 * oförändrad.
 */
it('döljer brickan med knappen på sidan också i en ny session', function () {
    withoutVite();

    [$konto, $person] = kortKonto();

    actingAs($person)->from('/dashboard')->post('/tips/getting_started/dismiss')
        ->assertRedirect('/dashboard');

    flushSession();

    expect(kortPropp($person))->toBeNull();

    // En kollega på samma konto har kvar sitt kort.
    $kollega = User::factory()->create();
    $konto->users()->attach($kollega, ['role' => 'member']);

    expect(kortPropp($kollega))->not->toBeNull();
});

/*
 * Klart när: *Show on the dashboard* visar brickan igen.
 */
it('visar brickan igen när raden tas bort', function () {
    withoutVite();

    [, $person] = kortKonto();

    actingAs($person)->post('/tips/getting_started/dismiss');
    expect(kortPropp($person))->toBeNull();

    actingAs($person)->from('/getting-started')->delete('/tips/getting_started/dismiss')
        ->assertRedirect('/getting-started');

    expect(kortPropp($person))->toBe([
        'recommended' => 'create_container',
        'completed' => 0,
        'total' => 7,
    ]);
});

/*
 * Klart när: brickan ritas inte när allt är klart.
 *
 * Utan rekommendation skickar kontrollern `null`, och sidan ritar ingen
 * bricka.
 */
it('ritar ingen bricka när allt är klart', function () {
    withoutVite();

    $person = kortAlltKlart();

    expect(kortPropp($person))->toBeNull();

    expect(File::get(resource_path('js/pages/Dashboard.vue')))
        ->toContain('v-if="props.gettingStarted"');
});

/*
 * Klart när: varken dashboarden eller containerns översikt har kvar tipsytan,
 * och `POST /tips/dismiss` finns inte.
 */
it('har tagit bort tipsytan och stängningen av alla tips', function () {
    withoutVite();

    expect(File::exists(resource_path('js/components/InfoPanel.vue')))->toBeFalse()
        ->and(Route::has('tips.dismiss.all'))->toBeFalse();

    foreach (['js/pages/Dashboard.vue', 'js/pages/Containers/Overview.vue'] as $fil) {
        $vy = File::get(resource_path($fil));

        expect($vy)->not->toContain('InfoPanel')
            ->and($vy)->not->toContain(':tips=');
    }

    // Rutten är borta. Routern svarar 405 — ingen POST finns på adressen —
    // eftersom den GET-only fallback-rutten matchar vägen. Det är samma
    // besked som "rutten finns inte"; en POST hade varit något annat.
    [, $person] = kortKonto();

    actingAs($person)->post('/tips/dismiss')->assertStatus(405);
});
