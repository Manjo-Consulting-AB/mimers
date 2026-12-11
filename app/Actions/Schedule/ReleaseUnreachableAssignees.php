<?php

namespace App\Actions\Schedule;

use App\Actions\Audit\RecordAuditEvent;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\Item;
use App\Models\Schedule;

/**
 * Nollställer uppgifter vars ansvarige inte längre får vara ansvarig —
 * [[ADR-0123 Ansvarig för en uppgift]] § 8.
 *
 * Varje schema i containern med en ansvarig prövas med
 * ListAssignableUsers::allows(): når personen fortfarande itemet på `write`?
 * Klarar hon inte grinden sätts `assignee_user_id = null`, och uppgiften
 * saknar ansvarig. Då går påminnelserna till alla som kan stänga den igen
 * (§ 7), och ett namn som inte gäller visas inte längre.
 *
 * **Ändringen går genom modellen** och sparas, så `updated_at` följer med.
 * Raden i revisionsloggen skrivs i samma anrop, i anroparens transaktion, och
 * visar att fältet ändrades (§ 9). **Ingen notis skickas** — att förlora
 * ansvaret är tyst, varken den förra ansvarige eller någon annan får en rad
 * (§ 9 och § 13).
 *
 * **Även ett schema vars item ligger i papperskorgen prövas.** Itemet läses
 * med `withTrashed()`: mjukraderingen återkallar ingen åtkomst, och ett
 * schema som hänger på ett slängt item ska inte behålla en ansvarig som inte
 * längre når det. Schemat självt får däremot inte vara mjukraderat — det
 * följer SoftDeletes' globala scope.
 *
 * Anropas i samma transaktion av de actions som kan ta bort någons `write`
 * (återkallelse, sänkt nivå, lämnad container, ägarbyte, flytt av item eller
 * schema, konto- och personradering), och en gång i timmen av
 * App\Console\ReleasesUnreachableAssignees. Svepet fångar det ingen action
 * ser, främst en gästrad som löper ut.
 *
 * Returen är antalet nollställda scheman.
 */
class ReleaseUnreachableAssignees
{
    public function __construct(
        private readonly ListAssignableUsers $assignableUsers,
        private readonly RecordAuditEvent $recordAuditEvent,
    ) {}

    public function handle(Container $container): int
    {
        // Itemet läses med withTrashed() — se klassdocblocket. Villkoret på
        // containern står på itemet, eftersom `schedule` själv inte bär
        // `container_id` (den härleds ur itemet).
        $schedules = Schedule::query()
            ->whereNotNull('assignee_user_id')
            ->whereIn('item_id', Item::withTrashed()
                ->where('container_id', $container->id)
                ->select('id'))
            ->with([
                'item' => fn ($query) => $query->withTrashed(),
                'assignee',
            ])
            ->get();

        $released = 0;

        foreach ($schedules as $schedule) {
            $item = $schedule->item;

            // `schedule.item_id` är ON DELETE RESTRICT, så itemet finns alltid
            // — kontrollen är för den statiska analysen.
            if ($item === null) {
                continue;
            }

            $assignee = $schedule->assignee;

            if ($assignee !== null && $this->assignableUsers->allows($item, $assignee)) {
                continue;
            }

            $from = $assignee?->ulid;

            $schedule->assignee_user_id = null;
            $schedule->save();

            // Samma form som App\Actions\Schedule\UpdateSchedule använder för
            // `schedule.updated`: `changed` bär kolumnen och `values` gamla
            // och nya värdet. Ingen e-postadress — en ULID.
            $this->recordAuditEvent->handle(
                action: AuditLog::ACTION_SCHEDULE_UPDATED,
                account: $container->account,
                container: $container,
                item: $item,
                subjectType: 'schedule',
                subjectUlid: $schedule->ulid,
                meta: [
                    'changed' => ['assignee_user_id'],
                    'values' => [
                        'assignee_user_id' => ['from' => $from, 'to' => null],
                    ],
                ],
            );

            $released++;
        }

        return $released;
    }
}
