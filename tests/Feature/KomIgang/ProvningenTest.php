<?php

use App\Actions\GettingStarted\EvaluateProgress;
use App\Models\Account;
use App\Models\Attachment;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Invitation;
use App\Models\Item;
use App\Models\ItemField;
use App\Models\Passkey;
use App\Models\Plan;
use App\Models\Schedule;
use App\Models\Subscription;
use App\Models\User;
use App\Support\GettingStarted\Steps;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;

/*
 * M130 · #2122 · `App\Actions\GettingStarted\EvaluateProgress`.
 *
 * Varje `do`-steg prövas mot databasen med en `exists()`-fråga
 * ([[ADR-0118 Kom igång-centret]] § 1, § 3 och § 4). Provet följer
 * *Klart när*-listan i issuen punkt för punkt.
 *
 * Klockan frys i frågeräkningen (sista provet), som
 * tests/Feature/Testinfrastruktur/FragerakningTest.php kräver av varje fil
 * som använder `DB::listen`.
 */

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * Ett konto med personen som enda medlem, och en plan om den inte är Free.
 *
 * @return array{0: Account, 1: User}
 */
function provKonto(string $plan = 'free'): array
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

function provContainer(Account $konto, array $attribut = []): Container
{
    return Container::factory()->create(array_merge(['account_id' => $konto->id], $attribut));
}

function provItem(Container $container, User $person): Item
{
    return Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $person->id,
        'created_by_account_id' => $container->account_id,
        'billed_account_id' => $container->account_id,
    ]);
}

function provBilaga(Item $item, array $attribut = []): Attachment
{
    return Attachment::factory()->for($item, 'item')->create(array_merge([
        'kind' => 'document',
        'billed_account_id' => $item->container->account_id,
    ], $attribut));
}

function provUppgift(Item $item, array $attribut = []): Schedule
{
    return Schedule::factory()->for($item, 'item')->create($attribut);
}

function provAgent(User $person, Account $konto, bool $paused = false): void
{
    DB::table('agent')->insert([
        'ulid' => (string) Str::ulid(),
        'user_id' => $person->id,
        'account_id' => $konto->id,
        'oauth_client_id' => (string) Str::uuid(),
        'name' => 'Claude',
        'paused_at' => $paused ? now() : null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * @return array{steps: array<string, string>, recommended: string|null, completed: int, total: int}
 */
function provLagen(User $person): array
{
    return (new EvaluateProgress)->handle($person);
}

/**
 * Antalet frågor anropet ställer, efter en identisk värmande omgång.
 */
function provFragor(Closure $anrop): int
{
    if (! Carbon::hasTestNow()) {
        Carbon::setTestNow(Carbon::now());
    }

    app()->forgetScopedInstances();

    $anrop();

    $antal = 0;

    DB::listen(function () use (&$antal): void {
        $antal++;
    });

    $anrop();

    return $antal;
}

it('ger varje do-steg incomplete för en ny person', function () {
    [$konto, $person] = provKonto('pro');

    $resultat = provLagen($person);

    expect($resultat['steps'])->toHaveCount(8)
        ->and(array_values(array_unique($resultat['steps'])))->toBe(['incomplete'])
        ->and($resultat['completed'])->toBe(0)
        ->and($resultat['total'])->toBe(8)
        ->and($resultat['recommended'])->toBe('create_container');
});

it('blir create_container complete när en egen container finns', function () {
    [$konto, $person] = provKonto();
    provContainer($konto);

    expect(provLagen($person)['steps']['create_container'])->toBe('complete');
});

it('blir add_item complete när ett räknat item finns', function () {
    [$konto, $person] = provKonto();
    $container = provContainer($konto);
    provItem($container, $person);

    expect(provLagen($person)['steps']['add_item'])->toBe('complete');
});

it('blir upload_document complete av en bilaga på ett räknat item', function () {
    [$konto, $person] = provKonto();
    $item = provItem(provContainer($konto), $person);
    provBilaga($item);

    expect(provLagen($person)['steps']['upload_document'])->toBe('complete');
});

it('blir create_task complete av ett schema på ett räknat item', function () {
    [$konto, $person] = provKonto();
    $item = provItem(provContainer($konto), $person);
    provUppgift($item);

    expect(provLagen($person)['steps']['create_task'])->toBe('complete');
});

it('räknar ett pausat schema', function () {
    [$konto, $person] = provKonto();
    $item = provItem(provContainer($konto), $person);
    provUppgift($item, ['is_active' => false]);

    expect(provLagen($person)['steps']['create_task'])->toBe('complete');
});

it('blir add_field complete av ett fält i en egen container, också ett containerfält ur en mall', function () {
    [$konto, $person] = provKonto();
    $container = provContainer($konto);
    ItemField::factory()->create(['container_id' => $container->id, 'item_id' => null]);

    expect(provLagen($person)['steps']['add_field'])->toBe('complete');
});

it('blir secure_account complete av bekräftad tvåfaktor eller en passkey', function () {
    [$konto, $person] = provKonto();

    expect(provLagen($person)['steps']['secure_account'])->toBe('incomplete');

    $person->forceFill(['totp_confirmed_at' => now()])->save();
    expect(provLagen($person)['steps']['secure_account'])->toBe('complete');

    $person->forceFill(['totp_confirmed_at' => null])->save();
    Passkey::factory()->create(['user_id' => $person->id]);
    expect(provLagen($person)['steps']['secure_account'])->toBe('complete');
});

it('räknar en aktiv åtkomst och en väntande inbjudan som inte gått ut för share_container', function () {
    [$konto, $person] = provKonto();
    $container = provContainer($konto);

    ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'grantee_type' => 'user',
        'grantee_id' => $person->id,
        'granted_by_user_id' => $person->id,
    ]);

    expect(provLagen($person)['steps']['share_container'])->toBe('complete');

    $container->accesses()->delete();

    Invitation::factory()->for($container, 'container')->create([
        'status' => 'pending',
        'expires_at' => now()->addDay(),
    ]);

    expect(provLagen($person)['steps']['share_container'])->toBe('complete');
});

it('räknar inte återkallad eller utgången åtkomst för share_container', function () {
    [$konto, $person] = provKonto();
    $container = provContainer($konto);

    ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'grantee_type' => 'user',
        'grantee_id' => $person->id,
        'granted_by_user_id' => $person->id,
        'revoked_at' => now(),
    ]);

    expect(provLagen($person)['steps']['share_container'])->toBe('incomplete');

    $container->accesses()->delete();

    ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'grantee_type' => 'user',
        'grantee_id' => $person->id,
        'granted_by_user_id' => $person->id,
        'expires_at' => now()->subDay(),
    ]);

    expect(provLagen($person)['steps']['share_container'])->toBe('incomplete');
});

it('räknar inte inbjudningar som inte är väntande eller som gått ut', function () {
    [$konto, $person] = provKonto();
    $container = provContainer($konto);

    foreach (['revoked', 'rejected', 'expired', 'accepted'] as $status) {
        Invitation::factory()->for($container, 'container')->create([
            'status' => $status,
            'expires_at' => now()->addDay(),
        ]);
    }

    Invitation::factory()->for($container, 'container')->create([
        'status' => 'pending',
        'expires_at' => now()->subDay(),
    ]);

    expect(provLagen($person)['steps']['share_container'])->toBe('incomplete');
});

it('är connect_agent not_applicable på Free och räknas inte i total', function () {
    [$konto, $person] = provKonto('free');

    $resultat = provLagen($person);

    expect($resultat['steps']['connect_agent'])->toBe('not_applicable')
        ->and($resultat['total'])->toBe(7)
        ->and($resultat['completed'])->toBe(0);
});

it('blir connect_agent complete på Pro med en pausad agent', function () {
    [$konto, $person] = provKonto('pro');

    expect(provLagen($person)['steps']['connect_agent'])->toBe('incomplete');

    provAgent($person, $konto, paused: true);

    expect(provLagen($person)['steps']['connect_agent'])->toBe('complete')
        ->and(provLagen($person)['total'])->toBe(8);
});

it('räknar inte en raderad rad och räknar den igen när den återställs', function () {
    [$konto, $person] = provKonto();
    $container = provContainer($konto);
    $item = provItem($container, $person);

    expect(provLagen($person)['steps']['add_item'])->toBe('complete');

    $item->delete();
    expect(provLagen($person)['steps']['add_item'])->toBe('incomplete');

    $item->restore();
    expect(provLagen($person)['steps']['add_item'])->toBe('complete');

    $container->delete();
    expect(provLagen($person)['steps']['create_container'])->toBe('incomplete');

    $container->restore();
    expect(provLagen($person)['steps']['create_container'])->toBe('complete');

    $bilaga = provBilaga($item);
    expect(provLagen($person)['steps']['upload_document'])->toBe('complete');

    $bilaga->delete();
    expect(provLagen($person)['steps']['upload_document'])->toBe('incomplete');

    $bilaga->restore();
    expect(provLagen($person)['steps']['upload_document'])->toBe('complete');

    $uppgift = provUppgift($item);
    expect(provLagen($person)['steps']['create_task'])->toBe('complete');

    $uppgift->delete();
    expect(provLagen($person)['steps']['create_task'])->toBe('incomplete');

    $uppgift->restore();
    expect(provLagen($person)['steps']['create_task'])->toBe('complete');

    $falt = ItemField::factory()->create(['container_id' => $container->id]);
    expect(provLagen($person)['steps']['add_field'])->toBe('complete');

    $falt->delete();
    expect(provLagen($person)['steps']['add_field'])->toBe('incomplete');

    $falt->restore();
    expect(provLagen($person)['steps']['add_field'])->toBe('complete');
});

it('räknar inte inboxens container och item för create_container och add_item', function () {
    [$konto, $person] = provKonto();
    $inbox = provContainer($konto, ['inbox_user_id' => $person->id]);
    provItem($inbox, $person);

    $steg = provLagen($person)['steps'];

    expect($steg['create_container'])->toBe('incomplete')
        ->and($steg['add_item'])->toBe('incomplete');
});

it('räknar bilaga och uppgift på inbox-itemet', function () {
    [$konto, $person] = provKonto();
    $inbox = provContainer($konto, ['inbox_user_id' => $person->id]);
    $item = provItem($inbox, $person);
    provBilaga($item, ['uploaded_by_user_id' => $person->id]);
    provUppgift($item);

    $steg = provLagen($person)['steps'];

    expect($steg['upload_document'])->toBe('complete')
        ->and($steg['create_task'])->toBe('complete');
});

it('räknar inte profilbild, hjältebild och containerbild som bilaga', function () {
    [$konto, $person] = provKonto();
    $container = provContainer($konto);
    provItem($container, $person);

    // Profilbild och hjältebild hänger på personen, containerbilden på
    // containern. Ingen av dem har `item_id`, och det är villkoret.
    Attachment::factory()->create([
        'item_id' => null,
        'user_id' => $person->id,
        'kind' => 'image',
        'billed_account_id' => $konto->id,
    ]);
    Attachment::factory()->create([
        'item_id' => null,
        'user_id' => $person->id,
        'kind' => 'image',
        'billed_account_id' => $konto->id,
    ]);
    Attachment::factory()->create([
        'item_id' => null,
        'container_id' => $container->id,
        'kind' => 'image',
        'billed_account_id' => $konto->id,
    ]);

    expect(provLagen($person)['steps']['upload_document'])->toBe('incomplete');
});

it('räknar inte en delad container som egen för create_container', function () {
    [$konto, $person] = provKonto();
    [$annansKonto, $agare] = provKonto();
    $delad = provContainer($annansKonto);

    ContainerAccess::factory()->create([
        'container_id' => $delad->id,
        'grantee_type' => 'user',
        'grantee_id' => $person->id,
        'granted_by_user_id' => $agare->id,
    ]);

    expect(provLagen($person)['steps']['create_container'])->toBe('incomplete');
});

it('räknar item, bilaga och uppgift som personen skapat i en delad container hon når', function () {
    [$konto, $person] = provKonto();
    [$annansKonto, $agare] = provKonto();
    $delad = provContainer($annansKonto);

    ContainerAccess::factory()->create([
        'container_id' => $delad->id,
        'grantee_type' => 'user',
        'grantee_id' => $person->id,
        'granted_by_user_id' => $agare->id,
    ]);

    $item = provItem($delad, $person);
    provBilaga($item, ['uploaded_by_user_id' => $person->id]);
    provUppgift($item);

    $steg = provLagen($person)['steps'];

    expect($steg['add_item'])->toBe('complete')
        ->and($steg['upload_document'])->toBe('complete')
        ->and($steg['create_task'])->toBe('complete');
});

it('räknar inte ett item som någon annan skapat i den delade containern', function () {
    [$konto, $person] = provKonto();
    [$annansKonto, $agare] = provKonto();
    $delad = provContainer($annansKonto);

    ContainerAccess::factory()->create([
        'container_id' => $delad->id,
        'grantee_type' => 'user',
        'grantee_id' => $person->id,
        'granted_by_user_id' => $agare->id,
    ]);

    $agarensItem = provItem($delad, $agare);
    provBilaga($agarensItem);
    provUppgift($agarensItem);

    $steg = provLagen($person)['steps'];

    expect($steg['add_item'])->toBe('incomplete')
        ->and($steg['upload_document'])->toBe('incomplete')
        ->and($steg['create_task'])->toBe('incomplete');
});

it('räknar inte en annan persons inbox-item med bilaga och schema', function () {
    [$konto, $person] = provKonto();
    [$annansKonto, $agare] = provKonto();
    $inbox = provContainer($annansKonto, ['inbox_user_id' => $agare->id]);
    $item = provItem($inbox, $agare);
    provBilaga($item, ['uploaded_by_user_id' => $agare->id]);
    provUppgift($item);

    $steg = provLagen($person)['steps'];

    expect($steg['upload_document'])->toBe('incomplete')
        ->and($steg['create_task'])->toBe('incomplete');
});

it('räknar inte en container hon inte längre når', function () {
    [$konto, $person] = provKonto();
    [$annansKonto, $agare] = provKonto();
    $delad = provContainer($annansKonto);

    $atkomst = ContainerAccess::factory()->create([
        'container_id' => $delad->id,
        'grantee_type' => 'user',
        'grantee_id' => $person->id,
        'granted_by_user_id' => $agare->id,
    ]);

    provItem($delad, $person);
    expect(provLagen($person)['steps']['add_item'])->toBe('complete');

    $atkomst->forceFill(['revoked_at' => now()])->save();
    expect(provLagen($person)['steps']['add_item'])->toBe('incomplete');

    $atkomst->forceFill(['revoked_at' => null, 'expires_at' => now()->subDay()])->save();
    expect(provLagen($person)['steps']['add_item'])->toBe('incomplete');

    $atkomst->forceFill(['expires_at' => null])->save();
    $delad->forceFill(['require_two_factor' => true])->save();
    expect(provLagen($person)['steps']['add_item'])->toBe('incomplete');
});

it('rekommenderar det första incomplete steget i listans ordning', function () {
    [$konto, $person] = provKonto();
    $container = provContainer($konto);
    provItem($container, $person);

    expect(provLagen($person)['recommended'])->toBe('upload_document');
});

it('rekommenderar inget för ett konto i read_only', function () {
    [$konto, $person] = provKonto();
    $konto->update(['status' => 'read_only']);

    expect(provLagen($person)['steps']['create_container'])->toBe('incomplete')
        ->and(provLagen($person)['recommended'])->toBeNull();
});

it('rekommenderar inget när allt är klart, och hoppar över not_applicable', function () {
    [$konto, $person] = provKonto('pro');
    $container = provContainer($konto);
    $item = provItem($container, $person);
    provBilaga($item);
    provUppgift($item);
    ItemField::factory()->create(['container_id' => $container->id]);
    $person->forceFill(['totp_confirmed_at' => now()])->save();
    ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'grantee_type' => 'user',
        'grantee_id' => $person->id,
        'granted_by_user_id' => $person->id,
    ]);
    provAgent($person, $konto);

    $resultat = provLagen($person);

    expect(array_values(array_unique($resultat['steps'])))->toBe(['complete'])
        ->and($resultat['completed'])->toBe(8)
        ->and($resultat['total'])->toBe(8)
        ->and($resultat['recommended'])->toBeNull();
});

it('gör ett steg som kastar unverified, rapporterar och prövar de andra', function () {
    [$konto, $person] = provKonto();
    provContainer($konto);

    Exceptions::fake();

    $steps = new Steps([
        ['key' => 'okant_steg', 'section' => 'basics', 'type' => 'do', 'articles' => [], 'target' => 'okant'],
        ['key' => 'create_container', 'section' => 'basics', 'type' => 'do', 'articles' => [], 'target' => 'container_create'],
        ['key' => 'add_item', 'section' => 'basics', 'type' => 'do', 'articles' => [], 'target' => 'item_create'],
    ]);

    $resultat = (new EvaluateProgress($steps))->handle($person);

    expect($resultat['steps'])->toBe([
        'okant_steg' => 'unverified',
        'create_container' => 'complete',
        'add_item' => 'incomplete',
    ])->and($resultat['completed'])->toBe(1)
        ->and($resultat['total'])->toBe(3)
        // `unverified` hoppas över och det senare `incomplete`-steget
        // rekommenderas — de andra stegen prövades alltså.
        ->and($resultat['recommended'])->toBe('add_item');

    Exceptions::assertReportedCount(1);
    Exceptions::assertReported(LogicException::class);
});

it('rekommenderar inte connect_agent på Free när allt annat är klart', function () {
    [$konto, $person] = provKonto('free');
    $container = provContainer($konto);
    $item = provItem($container, $person);
    provBilaga($item);
    provUppgift($item);
    ItemField::factory()->create(['container_id' => $container->id]);
    $person->forceFill(['totp_confirmed_at' => now()])->save();
    ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'grantee_type' => 'user',
        'grantee_id' => $person->id,
        'granted_by_user_id' => $person->id,
    ]);

    $resultat = provLagen($person);

    expect($resultat['steps']['connect_agent'])->toBe('not_applicable')
        ->and($resultat['completed'])->toBe(7)
        ->and($resultat['total'])->toBe(7)
        ->and($resultat['recommended'])->toBeNull();
});

it('ställer lika många frågor för en container som för tio', function () {
    Carbon::setTestNow('2026-12-07 12:00:00');

    [$konto, $person] = provKonto('pro');
    $forsta = provContainer($konto);
    provItem($forsta, $person);

    $ett = provFragor(fn () => (new EvaluateProgress)->handle($person));

    for ($i = 0; $i < 9; $i++) {
        $extra = provContainer($konto);
        $item = provItem($extra, $person);
        provBilaga($item, ['uploaded_by_user_id' => $person->id]);
        provUppgift($item);
        ItemField::factory()->create(['container_id' => $extra->id]);
    }

    $tio = provFragor(fn () => (new EvaluateProgress)->handle($person));

    expect($ett)->toBeGreaterThan(0)
        ->and($tio)->toBe($ett);
});
