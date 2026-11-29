<?php

// rott-pa-basen: flyttade hjälpare utan testfall (issue 1880), inget att pröva mot basen.

use App\Models\Account;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/*
 * Hjälpare som flera testfiler delar, utbrutna ur tests/Feature/Frontend/TodovyTest.php (issue 1880).
 * Under `artisan test --parallel` laddar varje process bara sina egna
 * testfiler, så en hjälpare som anropas från en annan fil måste bo här.
 * Laddas av tests/Pest.php, som läser in hela tests/Support/Delade.
 */

/**
 * En dag relativt serverns idag, som DATE-sträng.
 */
function todovyDatum(int $dagar): string
{
    return Carbon::today()->addDays($dagar)->toDateString();
}

/**
 * Ett ägarkonto med en medlem i. Ingen container — den som behöver en skapar en med
 * todovyPärm().
 *
 * @return array{0: Account, 1: User}
 */
function todovyKonto(): array
{
    $konto = Account::factory()->create(['locale' => 'sv_SE']);
    $anvandare = User::factory()->create(['locale' => 'sv_SE']);
    $konto->users()->attach($anvandare, ['role' => 'owner']);

    return [$konto, $anvandare];
}

/**
 * En container under $konto.
 */
function todovyPärm(Account $konto): Container
{
    return Container::factory()->for($konto, 'account')->create();
}

/**
 * Ett item i containern. `created_by_*` sätts sammanhängande, som i SokvyTest:
 * fabrikens egna default-skapare hade blivit två ovidkommande rader per item.
 */
function todovyItem(Container $container, string $namn): Item
{
    return Item::factory()->for($container, 'container')->create([
        'name' => $namn,
        'created_by_user_id' => User::factory()->create()->id,
        'created_by_account_id' => $container->account_id,
    ]);
}

/**
 * Ett aktivt schema på itemet.
 *
 * @param  array<string, mixed>  $attribut
 */
function todovySchema(Item $item, string $due, array $attribut = []): Schedule
{
    return Schedule::factory()->for($item, 'item')->create(array_merge([
        'title' => 'Byt olja',
        'recurrence_type' => 'interval',
        'interval_unit' => 'month',
        'interval_count' => 12,
        'anchor_date' => $due,
        'lead_days' => 0,
        'is_active' => true,
    ], $attribut));
}

/**
 * En förekomstrad. Produktionen går alltid genom
 * App\Actions\Schedule\OpenNextOccurrence (se fabrikens docblock) — här byggs
 * raden direkt så att förfallodatumet är känt utan att räkna kalender.
 *
 * `visible_from` ärver INTE `due_at` som i fabriken: en uppgift som förfaller
 * framåt i tiden har redan blivit synlig, och standarden är därför en månad
 * bakåt. Sedan M24 (issue 698) styr `visible_from` inte listan utan bara
 * påminnelsen, så ett test som vill pröva en framtida synlighetsdag sätter
 * kolumnen explicit.
 *
 * @param  array<string, mixed>  $attribut
 */
function todovyRad(Schedule $schema, string $due, array $attribut = []): ScheduleOccurrence
{
    return ScheduleOccurrence::factory()->create(array_merge([
        'schedule_id' => $schema->id,
        'due_at' => $due,
        'visible_from' => todovyDatum(-30),
        'status' => 'open',
    ], $attribut));
}

/**
 * En färdig uppgift: ett schema med sin öppna förekomst.
 *
 * @param  array<string, mixed>  $radAttribut
 * @return array{0: Schedule, 1: ScheduleOccurrence}
 */
function todovyUppgift(Item $item, string $due, string $titel = 'Byt olja', array $radAttribut = []): array
{
    $schema = todovySchema($item, $due, ['title' => $titel]);

    return [$schema, todovyRad($schema, $due, $radAttribut)];
}

/**
 * Ett konto med en medlem, en container och ett item i den.
 *
 * @return array{0: Account, 1: User, 2: Container, 3: Item}
 */
function todovyKontext(string $itemNamn = 'Motorn'): array
{
    [$konto, $anvandare] = todovyKonto();

    $container = todovyPärm($konto);

    return [$konto, $anvandare, $container, todovyItem($container, $itemNamn)];
}

/**
 * En mottagare UTANFÖR ägarkontot, med en grant på angiven nivå — item-bred
 * när $item ges, container-bred annars.
 */
function todovyMottagare(Container $container, ?Item $item, string $niva, ?User $mottagare = null): User
{
    $mottagare ??= User::factory()->create(['locale' => 'sv_SE']);

    ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'item_id' => $item?->id,
        'grantee_type' => 'user',
        'grantee_id' => $mottagare->id,
        'level' => $niva,
        'kind' => 'guest',
        'granted_by_user_id' => User::factory()->create()->id,
    ]);

    return $mottagare;
}

/**
 * Alla rader i svaret, i gruppernas ritningsordning: försenat, idag, denna
 * vecka, kommande.
 *
 * Ordningen är `due_at` stigande — varje försenad rad ligger före varje rad som
 * förfaller idag, som i sin tur ligger före varje rad i innevarande vecka och
 * varje kommande.
 *
 * @return list<array<string, mixed>>
 */
function todovyRader(TestResponse $svar): array
{
    /** @var array<string, list<array<string, mixed>>> $grupper */
    $grupper = $svar->inertiaProps()['groups'];

    return array_merge(
        $grupper['overdue'],
        $grupper['today'],
        $grupper['this_week'],
        $grupper['upcoming'],
    );
}

/**
 * En grupp ur svaret.
 *
 * @return list<array<string, mixed>>
 */
function todovyGrupp(TestResponse $svar, string $namn): array
{
    /** @var array<string, list<array<string, mixed>>> $grupper */
    $grupper = $svar->inertiaProps()['groups'];

    return $grupper[$namn];
}

/**
 * Antalet frågor $anrop ställer, mätt i en KALL request: ett första anrop
 * värmer guarderna, kontocachen, texten och `last_active_at`, och därefter
 * rensas den scoped-bundna omfångsmemon precis före mätningen.
 *
 * Rensningen är hela poängen och den skiljer sig från SokvyTest:s motsvarighet.
 * `ResolveItemScope` är `scoped` och memoiserar per `{user, container}` i
 * drift — en ny request i produktionen har en tom memo — men i testsviten
 * överlever instansen mellan HTTP-anropen. Utan rensningen hade det uppvärmda
 * anropet lagt BÅDE det gamla och det nya antalet rader i memon, och
 * jämförelsen hade varit konstant vad kontrollern än gjorde.
 */
function todovyFrågor(Closure $anrop): int
{
    // Frågeräkningen kräver fryst klocka (FragerakningTest). Anroparna
    // fryser redan; det här skyddar en ny anropare som glömmer det.
    if (! Carbon::hasTestNow()) {
        Carbon::setTestNow(Carbon::now());
    }

    $anrop();

    app()->forgetScopedInstances();

    $frågor = 0;

    DB::listen(function ($query) use (&$frågor) {
        if (! str_contains($query->sql, 'last_active_at')) {
            $frågor++;
        }
    });

    $anrop();

    return $frågor;
}
