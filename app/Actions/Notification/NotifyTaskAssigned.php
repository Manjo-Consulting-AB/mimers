<?php

namespace App\Actions\Notification;

use App\Models\Notification;
use App\Models\Schedule;
use App\Models\User;

/**
 * Säger till den som blir ansvarig för en uppgift — `task.assigned` (issue
 * 2313 · [[ADR-0123 Ansvarig för en uppgift]] § 13). Formen är
 * App\Actions\Notification\NotifyAccessLeft: en tunn action som bara
 * formulerar händelsen och lämnar skrivningen till CreateNotification.
 *
 * **Ingen rad när man tilldelar sig själv.** En agent anropar med sin
 * användare som `$actor`, så en agent som tilldelar sin egen användare ger
 * ingen rad — men en agent som tilldelar någon annan ger en, med agentens
 * användare som `assigned_by`.
 *
 * **Ingen rad när ansvaret tas bort.** `assignee_user_id = null` är ingen
 * tilldelning, och den som förlorar ansvaret får inget besked (§ 13). Det
 * gäller också nollställningen i App\Actions\Schedule\
 * ReleaseUnreachableAssignees, som rör kolumnen direkt och aldrig anropar
 * den här actionen.
 *
 * **`payload` bär data, aldrig text** ([[Notiser]] § notification): titeln,
 * itemets och containerns namn och namnet på den som tilldelade. Aldrig en
 * e-postadress.
 *
 * **Dedupe-nyckeln bär sekunden.** Att ändra fram och tillbaka ger därför en
 * notis per tilldelning, medan en dubbelpostning inom samma sekund — två
 * anropare i samma transaktion — ger EN rad (§ 13).
 */
final class NotifyTaskAssigned
{
    public function __construct(private readonly CreateNotification $createNotification) {}

    public function handle(Schedule $schedule, User $actor): void
    {
        // Ingen ansvarig, eller den som ändrar är den ansvarige själv:
        // ingenting att säga.
        if ($schedule->assignee_user_id === null || (int) $schedule->assignee_user_id === (int) $actor->id) {
            return;
        }

        $assignee = $schedule->assignee;
        $item = $schedule->item;
        $container = $item?->container;

        if ($assignee === null || $item === null || $container === null) {
            return;
        }

        $this->createNotification->handle(
            type: Notification::TYPE_TASK_ASSIGNED,
            // Ägarkontot, som för `task.due` (App\Console\
            // GeneratesTaskNotifications).
            account: $container->account,
            user: $assignee,
            container: $container,
            subject: $schedule,
            payload: [
                'title' => $schedule->title,
                'item' => $item->name,
                'container' => $container->name,
                'assigned_by' => $actor->name,
            ],
            dedupeKey: 'task.assigned:'.$schedule->ulid.':'.$assignee->ulid.':'.now()->format('YmdHis'),
        );
    }
}
