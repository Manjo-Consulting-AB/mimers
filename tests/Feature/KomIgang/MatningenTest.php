<?php

use App\Actions\GettingStarted\EvaluateProgress;
use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\GettingStarted\Steps;
use App\Support\Usage\Features;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

/*
 * M130 · #2125 · kom igång-centrets anonyma mätning, se
 * App\Support\Usage\Features, App\Http\Controllers\GettingStartedController,
 * App\Http\Controllers\DismissedTipController och
 * App\Actions\GettingStarted\EvaluateProgress — [[ADR-0118 Kom
 * igång-centret]] § 10 och [[ADR-0079 Övervakning]] § 4.
 *
 * Provet följer *Klart när*-listan i issuen punkt för punkt. Varje räknare är
 * en rad i `usage_event_daily` med källa `feature`; ingen rad bär person,
 * konto eller IP — det prövas i tests/Feature/Kvot/AnvandningsmatningTest.php.
 *
 * Hjälparna har prefixet `matning` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

/**
 * Ett konto med personen som enda medlem, och en plan om den inte är Free.
 *
 * @return array{0: Account, 1: User}
 */
function komIgangMatningKonto(string $plan = 'free'): array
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

/**
 * Räknarna i den anonyma mätningen, namn => antal.
 *
 * @return array<string, int>
 */
function komIgangMatningRaknare(): array
{
    return DB::table('usage_event_daily')
        ->where('source', 'feature')
        ->orderBy('name')
        ->pluck('count', 'name')
        ->map(fn ($count): int => (int) $count)
        ->all();
}

/*
 * Klart när: En visning av `/getting-started` räknar
 * `getting_started.progress.N` med antalet klara steg.
 */
it('räknar framsteget när sidan visas', function () {
    withoutVite();

    [$konto, $person] = komIgangMatningKonto();

    actingAs($person)->get('/getting-started')->assertOk();

    expect(komIgangMatningRaknare())->toBe(['getting_started.progress.0' => 1]);

    // En egen container och ett item i den gör `create_container` och
    // `add_item` klara — trappsteget blir 2 vid nästa visning.
    $container = Container::factory()->create(['account_id' => $konto->id]);
    Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $person->id,
        'created_by_account_id' => $konto->id,
        'billed_account_id' => $konto->id,
    ]);

    actingAs($person)->get('/getting-started')->assertOk();

    expect(komIgangMatningRaknare())->toBe([
        'getting_started.progress.0' => 1,
        'getting_started.progress.2' => 1,
    ]);
});

/*
 * Klart när: `/getting-started/go/{key}` räknar `getting_started.cta.{key}`,
 * också för en teaser.
 */
it('räknar knappen när ett do-steg används, också en teaser', function () {
    withoutVite();

    [, $person] = komIgangMatningKonto();

    actingAs($person)->get('/getting-started/go/create_container')
        ->assertRedirect(route('containers.create'));

    // Free saknar MCP: steget är en teaser och skickas till planen — men det
    // är fortfarande ett knapptryck.
    actingAs($person)->get('/getting-started/go/connect_agent')
        ->assertRedirect(route('settings.plan'));

    expect(komIgangMatningRaknare())->toBe([
        'getting_started.cta.connect_agent' => 1,
        'getting_started.cta.create_container' => 1,
    ]);

    // Ett `learn`-steg och en okänd nyckel ger 404 och räknas inte.
    actingAs($person)->get('/getting-started/go/containers_and_items')->assertNotFound();
    actingAs($person)->get('/getting-started/go/okand-nyckel')->assertNotFound();

    expect(komIgangMatningRaknare())->toBe([
        'getting_started.cta.connect_agent' => 1,
        'getting_started.cta.create_container' => 1,
    ]);
});

/*
 * Klart när: Att dölja och visa kortet räknar `getting_started.dismiss` och
 * `getting_started.reopen`. Andra nycklar räknar ingenting.
 */
it('räknar när kortet döljs och visas igen, men inga andra nycklar', function () {
    withoutVite();

    [, $person] = komIgangMatningKonto();

    actingAs($person)->post('/tips/getting_started/dismiss')->assertRedirect();
    actingAs($person)->delete('/tips/getting_started/dismiss')->assertRedirect();

    expect(komIgangMatningRaknare())->toBe([
        'getting_started.dismiss' => 1,
        'getting_started.reopen' => 1,
    ]);

    // `getting_started` är den enda kända nyckeln; en annan är en 404 och
    // lämnar mätningen orörd.
    actingAs($person)->post('/tips/annat/dismiss')->assertNotFound();
    actingAs($person)->delete('/tips/annat/dismiss')->assertNotFound();

    expect(komIgangMatningRaknare())->toBe([
        'getting_started.dismiss' => 1,
        'getting_started.reopen' => 1,
    ]);
});

/*
 * Klart när: Ett steg som kastar räknar `getting_started.verify_failed`.
 *
 * Räknaren skrivs en gång per steg som kastar, bredvid `report()` — de andra
 * stegen prövas ändå.
 */
it('räknar ett steg som kastar en gång per steg', function () {
    [, $person] = komIgangMatningKonto();

    Exceptions::fake();

    $steps = new Steps([
        ['key' => 'okant_ett', 'section' => 'basics', 'type' => 'do', 'articles' => [], 'target' => 'okant'],
        ['key' => 'okant_tva', 'section' => 'basics', 'type' => 'do', 'articles' => [], 'target' => 'okant'],
        ['key' => 'create_container', 'section' => 'basics', 'type' => 'do', 'articles' => [], 'target' => 'container_create'],
    ]);

    $resultat = (new EvaluateProgress($steps))->handle($person);

    expect($resultat['steps'])->toBe([
        'okant_ett' => 'unverified',
        'okant_tva' => 'unverified',
        'create_container' => 'incomplete',
    ])->and(komIgangMatningRaknare())->toBe(['getting_started.verify_failed' => 2]);

    Exceptions::assertReportedCount(2);
});

/*
 * Klart när: Alla nya namn finns i `Features::all()` och är högst 60 tecken.
 */
it('har alla nya namn i Features::all och högst 60 tecken', function () {
    $nya = [];

    foreach (range(0, 8) as $klara) {
        $nya[] = Features::forProgress($klara);
    }

    foreach (['create_container', 'add_item', 'upload_document', 'create_task', 'add_field', 'secure_account', 'share_container', 'connect_agent'] as $nyckel) {
        $nya[] = Features::forCta($nyckel);
    }

    $nya[] = Features::GETTING_STARTED_DISMISS;
    $nya[] = Features::GETTING_STARTED_REOPEN;
    $nya[] = Features::GETTING_STARTED_VERIFY_FAILED;

    expect($nya)->toHaveCount(20)
        ->and(array_unique($nya))->toHaveCount(20);

    foreach ($nya as $namn) {
        expect(Features::all())->toContain($namn)
            ->and(mb_strlen($namn))->toBeLessThanOrEqual(60);
    }

    // Hela listan, inte bara de nya: kolumnen `name` är VARCHAR(60).
    foreach (Features::all() as $namn) {
        expect(mb_strlen($namn))->toBeLessThanOrEqual(60);
    }
});

/*
 * Grinden i `forProgress()` och `forCta()` är samma sorts programmeringsfel
 * som ett okänt namn i `CountFeatureUse::handle()`.
 */
it('kastar för en siffra utanför trappan och en nyckel som inte är ett do-steg', function () {
    expect(fn () => Features::forProgress(9))->toThrow(InvalidArgumentException::class);
    expect(fn () => Features::forProgress(-1))->toThrow(InvalidArgumentException::class);
    expect(fn () => Features::forCta('containers_and_items'))->toThrow(InvalidArgumentException::class);
    expect(fn () => Features::forCta('okand'))->toThrow(InvalidArgumentException::class);
});
