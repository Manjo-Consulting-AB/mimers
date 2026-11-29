<?php

// rott-pa-basen: flyttade hjälpare utan testfall (issue 1880), inget att pröva mot basen.

use App\Models\Item;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;

/*
 * Hjälpare som flera testfiler delar, utbrutna ur tests/Feature/Frontend/TaskpagineringTest.php (issue 1880).
 * Under `artisan test --parallel` laddar varje process bara sina egna
 * testfiler, så en hjälpare som anropas från en annan fil måste bo här.
 * Laddas av tests/Pest.php, som läser in hela tests/Support/Delade.
 */

/**
 * $antal uppgifter på samma item med samma förfallodag, i skapelseordning.
 *
 * ULID:n är monoton i tiden (Symfony Ulid::generate()), så
 * skapelseordningen ÄR `ulid`-ordningen — och `ulid` är frågans andra nyckel.
 * Sidgränsen kan därför prövas mot en känd följd i stället för mot en
 * sortering provet självt gör.
 *
 * @return list<string> förekomsternas ULID:n, i `ulid`-ordning
 */
function pagineringRader(Item $item, string $due, int $antal, string $namn): array
{
    $ulider = [];

    foreach (range(1, $antal) as $i) {
        [, $rad] = todovyUppgift($item, $due, "{$namn} {$i}");

        $ulider[] = $rad->ulid;
    }

    return $ulider;
}

/**
 * Förekomsternas ULID:n i gruppernas ritningsordning, ur en testsidas props.
 *
 * @return list<string>
 */
function pagineringUlider(array $rader): array
{
    return array_column($rader, 'ulid');
}

/**
 * $antal öppna förekomster UTAN datum på samma item, i skapelseordning
 * (M26 · issue 234).
 *
 * Schemat är `none` utan `anchor_date` — den enda vägen till en odaterad rad
 * (ADR-0052 § 3) — och förekomsten byggs ur fabrikens `dateless()`. ULID:n är
 * monoton i tiden, så skapelseordningen ÄR `ulid`-ordningen, precis som i
 * `pagineringRader()`.
 *
 * @return list<string> förekomsternas ULID:n, i `ulid`-ordning
 */
function pagineringUtanDatum(Item $item, int $antal, string $namn): array
{
    $ulider = [];

    foreach (range(1, $antal) as $i) {
        $schema = Schedule::factory()->for($item, 'item')->create([
            'title' => "{$namn} {$i}",
            'recurrence_type' => 'none',
            'interval_unit' => null,
            'interval_count' => null,
            'anchor_date' => null,
        ]);

        $ulider[] = ScheduleOccurrence::factory()
            ->for($schema, 'schedule')
            ->dateless()
            ->create()
            ->ulid;
    }

    return $ulider;
}
