<?php

use App\Console\GeneratesTaskNotifications;
use App\Models\Account;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\Notification;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use Illuminate\Support\Carbon;

/*
 * ADR-0123 § 7 · Uppgiftsnotiserna går till den ansvarige om det finns en,
 * annars som i dag till alla som når itemet på `write`. Se
 * App\Console\GeneratesTaskNotifications och [[Notiser]] § Vem får en
 * uppgiftsnotis.
 *
 * kontoMedMedlem(), beviljaAccess() och oppnaForekomst() är globala
 * testhjälpare i tests/Support/Testhjalpare.php.
 *
 * Klockan fryses: due_at jämförs med användarens datum, så utan fryst tid
 * beror utfallet på klockslaget när sviten körs. Varje "Klart när"-punkt i
 * issuen motsvarar ett namngivet test här.
 */

beforeEach(function () {
    Carbon::setTestNow('2026-09-02 10:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * En container på ett konto med en ägare, och en medlem som når containern
 * på `write` genom en delegerad container_access-rad.
 *
 * @return array{0: Account, 1: User, 2: User, 3: Container, 4: ContainerAccess}
 */
function uppgiftsnotisAnsvarigBas(): array
{
    [$account, $ägare] = kontoMedMedlem();
    $container = Container::factory()->for($account, 'account')->create(['name' => 'Vindil']);

    [$medlemsKonto, $medlem] = kontoMedMedlem();
    $access = beviljaAccess($container, $medlem, 'write', 'member');

    expect($medlem->accounts->pluck('id'))->toContain($medlemsKonto->id);

    return [$account, $ägare, $medlem, $container, $access];
}

/**
 * En förfallen, öppen förekomst på containern — due_at är gårdagen.
 * $ansvarig = null ger en uppgift utan ansvarig.
 */
function uppgiftsnotisAnsvarigForekomst(
    Container $container,
    User $ägare,
    Account $account,
    ?User $ansvarig,
): ScheduleOccurrence {
    $item = Item::factory()->for($container, 'container')->create([
        'name' => 'Motor',
        'created_by_user_id' => $ägare->id,
        'created_by_account_id' => $account->id,
    ]);

    [, $occurrence] = oppnaForekomst($item, [
        'title' => 'Byt impeller',
        'anchor_date' => '2026-09-01',
        'lead_days' => 0,
        'assignee_user_id' => $ansvarig?->id,
    ]);

    return $occurrence;
}

it('utan ansvarig får både ägaren och medlemmen en task.overdue', function () {
    [$account, $ägare, $medlem, $container] = uppgiftsnotisAnsvarigBas();
    uppgiftsnotisAnsvarigForekomst($container, $ägare, $account, null);

    app(GeneratesTaskNotifications::class)->handle();

    expect(Notification::query()->count())->toBe(2);
    expect(Notification::query()->pluck('user_id'))->toContain($ägare->id)->toContain($medlem->id);
    expect(Notification::query()->where('type', Notification::TYPE_TASK_OVERDUE)->count())->toBe(2);
});

it('med medlemmen som ansvarig får bara medlemmen notisen', function () {
    [$account, $ägare, $medlem, $container] = uppgiftsnotisAnsvarigBas();
    uppgiftsnotisAnsvarigForekomst($container, $ägare, $account, $medlem);

    app(GeneratesTaskNotifications::class)->handle();

    expect(Notification::query()->count())->toBe(1);
    expect(Notification::query()->firstOrFail()->user_id)->toBe($medlem->id);
});

it('med ägaren som ansvarig får bara ägaren notisen', function () {
    [$account, $ägare, $medlem, $container] = uppgiftsnotisAnsvarigBas();
    uppgiftsnotisAnsvarigForekomst($container, $ägare, $account, $ägare);

    app(GeneratesTaskNotifications::class)->handle();

    expect(Notification::query()->count())->toBe(1);
    expect(Notification::query()->firstOrFail()->user_id)->toBe($ägare->id);
});

it('en ansvarig som sänkts till read får ingen notis, och inte heller ägaren', function () {
    [$account, $ägare, $medlem, $container, $access] = uppgiftsnotisAnsvarigBas();
    uppgiftsnotisAnsvarigForekomst($container, $ägare, $account, $medlem);

    // Timsvepet har inte hunnit nollställa kolumnen: medlemmen står kvar som
    // ansvarig men når inte längre `write`. Nivågrinden stoppar henne, och
    // ansvarig-grinden stoppar ägaren — ingen påminnelse går ut.
    $access->update(['level' => 'read']);

    app(GeneratesTaskNotifications::class)->handle();

    expect(Notification::query()->count())->toBe(0);
});

it('efter att kolumnen nollställts får båda notisen vid nästa körning', function () {
    [$account, $ägare, $medlem, $container] = uppgiftsnotisAnsvarigBas();
    $occurrence = uppgiftsnotisAnsvarigForekomst($container, $ägare, $account, $medlem);

    app(GeneratesTaskNotifications::class)->handle();
    expect(Notification::query()->count())->toBe(1);

    // Timsvepet (App\Console\ReleasesUnreachableAssignees) nollställer
    // kolumnen; vi sätter den direkt här för att pröva notisjobbet isolerat.
    $occurrence->schedule->update(['assignee_user_id' => null]);

    app(GeneratesTaskNotifications::class)->handle();

    expect(Notification::query()->count())->toBe(2);
    expect(Notification::query()->pluck('user_id'))->toContain($ägare->id)->toContain($medlem->id);
});
