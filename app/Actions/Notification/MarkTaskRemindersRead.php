<?php

namespace App\Actions\Notification;

use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\ScheduleOccurrence;
use Illuminate\Database\Eloquent\Builder;

/**
 * Markerar en förekomsts olästa `in_app`-rader som lästa när uppgiften
 * stängs — [[ADR-0077 Notislistan i appen]] § Tillägg 2026-12-10, punkt 3.
 * Klockan ska inte påminna om något som redan är gjort.
 *
 * **Ingen mottagare filtreras.** Frågan går på förekomsten som subject och
 * typen, inte på `notification.user_id`: uppgiften är gjord för alla som fick
 * påminnelsen, inte bara för den som råkade bocka av den. En medlem som ser
 * avbockningen i efterhand ska inte mötas av en oläst påminnelse om den.
 *
 * **Bara olästa rader skrivs.** `read_at` är första gången personen såg raden;
 * en rad som redan var läst behåller sin tidsstämpel, och ett andra anrop
 * uppdaterar noll rader. Returvärdet är antalet rader som faktiskt ändrades.
 *
 * **Actionen öppnar ingen egen transaktion**, av samma skäl som
 * App\Actions\Notification\ReleaseTaskReminders: den anropas inifrån
 * App\Actions\Schedule\CloseOccurrence, som redan har en öppen transaktion,
 * och en egen `DB::transaction` där vore en nästlad transaktion som ser ut att
 * skydda något den inte skyddar.
 *
 * **Ingen rad i händelseloggen.** Markeringen är en följd av avbockningen och
 * inte en egen handling — `schedule_occurrence.completed`/`.skipped` som
 * CloseOccurrence skriver bär redan händelsen. En återöppnad förekomst gör
 * heller inte raderna olästa igen (se App\Actions\Schedule\ReopenOccurrence),
 * och nästa påminnelse kommer genom ReleaseTaskReminders som vanligt.
 */
class MarkTaskRemindersRead
{
    /**
     * Sätter `read_at` på förekomstens olästa `task.due`/`task.overdue`-rader
     * i appen. Returnerar antalet rader som fick `read_at`.
     */
    public function handle(ScheduleOccurrence $occurrence): int
    {
        return NotificationDelivery::query()
            ->where('channel', NotificationDelivery::CHANNEL_IN_APP)
            ->whereNull('read_at')
            ->whereHas('notification', function (Builder $query) use ($occurrence): void {
                $query->where('subject_type', $occurrence->getMorphClass())
                    ->where('subject_id', $occurrence->getKey())
                    ->whereIn('type', [Notification::TYPE_TASK_DUE, Notification::TYPE_TASK_OVERDUE]);
            })
            ->update(['read_at' => now()]);
    }
}
