<?php

// rott-pa-basen: flyttade hjälpare utan testfall (issue 1880), inget att pröva mot basen.

use App\Models\Item;
use App\Models\ScheduleOccurrence;
use Illuminate\Testing\TestResponse;

/*
 * Hjälpare som flera testfiler delar, utbrutna ur tests/Feature/Frontend/GtdFlikarTest.php (issue 1880).
 * Under `artisan test --parallel` laddar varje process bara sina egna
 * testfiler, så en hjälpare som anropas från en annan fil måste bo här.
 * Laddas av tests/Pest.php, som läser in hela tests/Support/Delade.
 */

/**
 * En öppen förekomst i vald lista, med ett datum $dagar fram (eller bak).
 */
function gtdFlikDaterad(Item $item, string $titel, int $dagar, ?string $lista = 'next'): ScheduleOccurrence
{
    [, $rad] = todovyUppgift($item, todovyDatum($dagar), $titel, ['gtd_list' => $lista]);

    return $rad;
}

/**
 * Schematitlarna i en grupp ur svaret.
 *
 * @return list<string>
 */
function gtdFlikTitlar(TestResponse $svar, string $grupp): array
{
    return array_map(fn (array $rad): string => $rad['schedule']['title'], todovyGrupp($svar, $grupp));
}
