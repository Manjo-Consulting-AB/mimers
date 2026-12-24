<?php

namespace App\Actions\Schedule;

use App\Models\ScheduleOccurrence;
use Illuminate\Database\Eloquent\Builder;

/**
 * Tar bort förekomster vars item ligger i en vilande container
 * ([[ADR-0138 Vilande containrar]] § 5).
 *
 * Filtret bor här och inte i `ScheduleOccurrence::scopeTodoFor()`: scopet
 * avgör åtkomst, och påminnelsegeneratorn ska fortfarande hitta förekomsterna
 * i en vilande container för att kunna skapa notisen tyst (§ 8). Varje vy som
 * visar eller räknar uppgifter lägger på det här efter todo-urvalet.
 */
final class ExcludeDormantOccurrences
{
    /**
     * @param  Builder<ScheduleOccurrence>  $query
     * @param  list<int>  $dormantIds  ur DormantContainers::idsForUser()
     * @return Builder<ScheduleOccurrence>
     */
    public static function apply(Builder $query, array $dormantIds): Builder
    {
        if ($dormantIds === []) {
            return $query;
        }

        return $query->whereHas('schedule.item', fn (Builder $item) => $item->whereNotIn('item.container_id', $dormantIds));
    }
}
