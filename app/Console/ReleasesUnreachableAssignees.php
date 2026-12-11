<?php

namespace App\Console;

use App\Actions\Schedule\ReleaseUnreachableAssignees;
use App\Models\Container;
use App\Models\Item;
use App\Models\Schedule;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Timsvepet som nollställer ansvariga som inte längre får vara ansvariga —
 * [[ADR-0123 Ansvarig för en uppgift]] § 8. Det går över containrar som har
 * minst ett schema med en ansvarig, i bitar om 100, och låter
 * App\Actions\Schedule\ReleaseUnreachableAssignees pröva varje schema mot
 * samma grind som resten av systemet.
 *
 * **Svepet är skyddsnätet.** De actions som tar bort någons `write` anropar
 * nollställningen direkt i sin egen transaktion; det som ingen action ser —
 * främst en gästrad som löper ut — fångas här. En utgången gäst kan alltså
 * vara ansvarig i högst en timme, och under den tiden får hon ingen
 * påminnelse eftersom nivågrinden stoppar henne.
 *
 * **Ett fel i en container stoppar inte de andra.** Varje container ligger i
 * ett eget try/catch, och felet loggas som en varning med containerns ULID —
 * samma form som App\Console\GeneratesTaskNotifications använder för en
 * användare.
 *
 * Schemaläggs i routes/console.php med `Schedule::call`, aldrig
 * `Schedule::command` — se AGENTS.md § Subprocesser i driftmiljön.
 */
class ReleasesUnreachableAssignees
{
    public function __construct(
        private readonly ReleaseUnreachableAssignees $releaseUnreachableAssignees,
    ) {}

    /**
     * En container i taget. Villkoret på containern står på itemet, med
     * `withTrashed()`: även ett schema vars item ligger i papperskorgen ska
     * prövas, av samma skäl som i actionen.
     */
    public function handle(): void
    {
        Container::query()
            ->whereIn('id', Item::withTrashed()
                ->whereIn('id', Schedule::query()
                    ->whereNotNull('assignee_user_id')
                    ->select('item_id'))
                ->select('container_id'))
            ->chunkById(100, function ($containers): void {
                foreach ($containers as $container) {
                    try {
                        $this->releaseUnreachableAssignees->handle($container);
                    } catch (Throwable $e) {
                        Log::warning('assignee_release.failed', [
                            'container_ulid' => $container->ulid,
                            'exception' => $e->getMessage(),
                        ]);
                    }
                }
            });
    }
}
