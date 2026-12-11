<?php

namespace App\Actions\Schedule;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Notification\NotifyTaskAssigned;
use App\Exceptions\Api\ApiException;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use App\Support\Usage\MetadataLedger;
use App\Support\Usage\Payer;
use Illuminate\Support\Facades\DB;

/**
 * Skriver ett nytt schema, öppnar dess första förekomst och loggar
 * `schedule.created` — på ett ställe, så webbens och `/api`:s skapande inte
 * kan glida isär (issue 110, [[ADR-0043 Tre loggar]] § Händelseloggen).
 *
 * Bryts ut enligt [[ADR-0024 Tunna controllers och actions]]: `item_id` sätts
 * explicit från rutten (det är uteslutet ur `Schedule::#[Fillable]`), och
 * `StoreScheduleRequest` delas redan av båda ytorna — det som återstod var
 * skrivningen, och den bär numera en regel.
 *
 * **Förekomsten som öppnas loggas inte.** Den är en följd av att schemat
 * skapades, inte en egen handling (issue 110) — samma regel som gäller
 * `CloseOccurrence`: den nya förekomsten där loggas inte heller, och
 * App\Actions\Schedule\OpenNextOccurrence rörs inte.
 *
 * Schemat, dess första förekomst och loggraden ligger i EN transaktion (issue
 * 22 § Beslut 9): ett schema sparat utan sin öppna förekomst är ett tillstånd
 * användaren varken kan se eller laga, och en loggrad som överlevde ett
 * rollback beskriver ett schema som inte finns.
 *
 * Ett PAUSAT schema (`is_active: false`) får ingen förekomst — den öppnas
 * först när schemat aktiveras (issue 22 § Beslut 3).
 */
class CreateSchedule
{
    public function __construct(
        private readonly RecordAuditEvent $recordAuditEvent,
        private readonly OpenNextOccurrence $openNextOccurrence,
        private readonly ListAssignableUsers $assignableUsers,
        private readonly NotifyTaskAssigned $notifyTaskAssigned,
    ) {}

    /**
     * @param  User  $actor  Den som skapar schemat; blir `user_id` på
     *                       loggraden. Behörigheten är redan prövad.
     * @param  Schedule  $schedule  Det nya schemat med kroppens fält ifyllda,
     *                              utan `item_id`.
     * @param  string|null  $gtdList  Listan användaren valde i formuläret
     *                                (ADR-0052 § 2), eller null när ingen
     *                                valdes. På ett riktigt item får den
     *                                första förekomsten listan — eller `next`
     *                                när ingen valdes — och schemats förval
     *                                blir samma lista, eller `next` när
     *                                *Waiting* valdes (ADR-0054 § 5). Ligger
     *                                itemet i en inbox blir båda null: en
     *                                obearbetad uppgift har ingen lista.
     * @param  string|null  $assignee  Den ansvariges ULID
     *                                 ([[ADR-0123 Ansvarig för en uppgift]]
     *                                 § 5), eller null för ingen. Prövas mot
     *                                 itemets `write` av `resolveAssignee()`.
     *                                 Ett inbox-item ger samma fel som ett
     *                                 omöjligt val: `ListAssignableUsers` svarar
     *                                 `false` för en inbox (§ 12).
     */
    public function handle(Item $item, User $actor, Schedule $schedule, ?string $gtdList = null, ?string $assignee = null): Schedule
    {
        DB::transaction(function () use ($item, $actor, $schedule, $gtdList, $assignee): void {
            $schedule->item_id = $item->id;
            $schedule->billed_account_id = Payer::idFor($actor, $item->container);
            $schedule->assignee_user_id = $this->resolveAssignee($item, $assignee);

            // Listan och förvalet (ADR-0054 § 5, M27 · issue 244).
            //
            // **Inboxen är en plats och inte en lista.** Skapas uppgiften på
            // ett inbox-item är den obearbetad: förekomsten får ingen lista
            // och schemat inget förval. Listan sätts först när uppgiften
            // bearbetas (ProcessInboxTask).
            //
            // **Annars börjar uppgiften i `next`** när användaren inte valt
            // något — regeln i ADR-0052 § 2 att varje manuellt skapad uppgift
            // börjar i Inbox är upphävd. Förvalet blir användarens val, och
            // `waiting` blir aldrig ett förval: att vänta gäller en enskild
            // gång, så en uppgift som väljs till *Waiting* får förvalet `next`.
            $list = $item->container->isInbox()
                ? null
                : ($gtdList ?? ScheduleOccurrence::GTD_NEXT);

            $schedule->default_gtd_list = match (true) {
                $list === null => null,
                in_array($list, Schedule::DEFAULT_GTD_LISTS, true) => $list,
                default => ScheduleOccurrence::GTD_NEXT,
            };

            MetadataLedger::save($schedule);

            // Den ansvarige får veta att uppgiften är hennes, i samma
            // transaktion ([[ADR-0123 Ansvarig för en uppgift]] § 13). Utan
            // ansvarig händer ingenting; actionen prövar det själv.
            $this->notifyTaskAssigned->handle($schedule, $actor);

            $this->recordAuditEvent->handle(
                action: AuditLog::ACTION_SCHEDULE_CREATED,
                account: $item->container->account,
                user: $actor,
                container: $item->container,
                item: $item,
                subjectType: 'schedule',
                subjectUlid: $schedule->ulid,
            );

            if ($schedule->is_active) {
                // Dagen är skaparens ([[ADR-0044 Användarens dag]] § Beslut 3,
                // issue 517): ett `fixed`-schema vars `anchor_date` ligger
                // bakom oss får sin första förekomst på HENNES dag, inte på
                // serverns.
                $this->openNextOccurrence->handle($schedule, $actor->today(), gtdList: $list);
            }
        });

        return $schedule;
    }

    /**
     * ULID:n blir en person, eller 422 — [[ADR-0123 Ansvarig för en uppgift]]
     * § 5 och § 12.
     *
     * **En okänd ULID och en person utan `write` ger samma fel.** Koden är
     * `schedule.assignee_not_eligible` och `data` är tom, så svaret inte
     * avslöjar om adressen finns hos någon annan. Prövningen är
     * `ListAssignableUsers::allows()`, samma grind som `ReleaseUnreachable-
     * Assignees` och listan över möjliga använder, så de tre ytorna aldrig
     * säger olika saker.
     */
    private function resolveAssignee(Item $item, ?string $assignee): ?int
    {
        if ($assignee === null) {
            return null;
        }

        $user = User::query()->where('ulid', $assignee)->first();

        if ($user === null || ! $this->assignableUsers->allows($item, $user)) {
            throw ApiException::make('schedule.assignee_not_eligible', [], 422);
        }

        return (int) $user->id;
    }
}
