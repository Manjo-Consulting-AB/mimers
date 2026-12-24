<?php

namespace App\Console;

use App\Actions\Access\ResolveItemScope;
use App\Actions\Notification\CreateNotification;
use App\Models\Notification;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use App\Support\Access\AccessLevel;
use App\Support\Plan\DormantContainers;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Uppgiftsnotiserna — issue 34b. Förekomster som blivit synliga eller
 * förfallit skapar en notis per mottagare; själva leveransen äger 34a och
 * mallarna 32a. Se [[Notiser]] § Kön och § notification.
 *
 * Urvalet är todo-listans — `ScheduleOccurrence::scopeTodoFor()` (Beslut 3):
 * öppen, aktivt schema och inga blockerande beroenden — plus
 * `scopeVisibleToday()`. Sedan M24 (issue 698 § Beslut 2) bär listan en öppen
 * förekomst från att den skapas och ställer inte längre `visible_from`, men
 * PÅMINNELSEN ska fortfarande komma när fönstret öppnas: `task.due` faller
 * först när `visible_from` passerats. Villkoret formuleras inte om här; en
 * andra formulering av samma regel skulle glida isär från listan och låta
 * produktens två ytor säga olika saker om samma uppgift.
 *
 * **En förekomst utan datum ger ingen notis** (ADR-0052 § 3): `whereNotNull
 * ('due_at')` står på frågan, och en rad utan förfall når aldrig typvalet.
 *
 * Ovanpå urvalet ligger en NIVÅGRIND, inte en kontogrind (issue 75
 * § Beslut 8): notisen går till den som kan bocka av uppgiften, och
 * `complete()`/`skip()` går via ItemPolicy::update() — alltså
 * `AccessLevel::WRITE`. En mottagare med bara `read` ser uppgiften i
 * todo-listan men kan aldrig stänga den, och `task.due` följd av
 * `task.overdue` till henne vore en uppmaning produkten inte låter henne
 * följa. Ägarkontots medlemmar passerar grinden utan undantag: regel 1 ger
 * dem `unrestricted(DELETE)`, och `delete` klarar `write`.
 *
 * Ovanpå nivågrinden ligger en ANSVARIG-GRIND (ADR-0123 § 7): har
 * uppgiften en ansvarig går påminnelsen bara till henne. Grinden ersätter
 * inte nivågrinden utan läggs efter den, och ordningen är medveten: en
 * ansvarig som inte längre når `write` får ingen påminnelse, och de andra
 * får heller ingen så länge hon står som ansvarig. Timsvepet
 * (App\Console\ReleasesUnreachableAssignees) nollställer henne inom en
 * timme, och då går påminnelserna till alla igen. Utan ansvarig är
 * urvalet oförändrat.
 *
 * Grinden ställs per FÖREKOMST, men omfånget löses i ETT batchat anrop:
 * `forContainers()` för förekomsternas containers, en gång per användare,
 * och svaret indexeras per container. Ett `handle()` per förekomst hade gett
 * samma svar till priset av tre frågor per förekomst.
 *
 * Generators har ingen inloggad användare, så loopen går över MOTTAGARE i
 * stället för förekomster (Beslut 4): för varje användare hämtas hens konton
 * och todoFor körs en gång. `scopeTodoFor()` bygger sin EGEN instans med
 * `app()->build()`, så den injicerade `$this->scopes` har kall memo — batchen
 * ovan kan alltså inte läsas ur en redan värmd cache, den är hela poängen.
 *
 * Varje förekomst ger högst två notiser över tid, en per typ: `task.due` när
 * den blir synlig och `task.overdue` när datumet passerats. `dedupe_key` bär
 * förekomstens och användarens ULID, så jobbets 96 körningar per dygn ger en
 * rad — och en ny förekomst efter avbockning har en ny ULID och får en ny
 * påminnelse (Beslut 5). En FLYTT ger också en ny påminnelse: en förekomst
 * som flyttats till ett nytt `due_at` får sina nycklar frigjorda av
 * App\Actions\Notification\ReleaseTaskReminders, och påminns därför igen när
 * den nya tidpunkten inträffar (M24, issue 700).
 *
 * Ett fel för en användare stoppar inte de andra (Beslut 9): varje användare
 * ligger i ett eget try/catch och ett fångat fel loggas som en varning.
 *
 * Memon i ResolveItemScope töms per användare (issue 75 § Beslut 2). Loopen
 * är ETT schemalagt anrop, och `scoped()` töms mellan anrop men inte mellan
 * varv i en loop — utan `flush()` bär jobbet varje användares omfång i varje
 * container hen når, samtidigt, resten av natten.
 *
 * Schemaläggs i routes/console.php med `Schedule::call`, aldrig
 * `Schedule::command` — se AGENTS.md § Subprocesser i driftmiljön.
 */
class GeneratesTaskNotifications
{
    public function __construct(
        private readonly ResolveItemScope $scopes,
    ) {}

    /**
     * Skapar uppgiftsnotiser för alla som har en synlig eller förfallen
     * förekomst de kan bocka av.
     */
    public function handle(): void
    {
        User::query()
            ->whereHas('accounts')
            ->chunkById(100, function ($users): void {
                foreach ($users as $user) {
                    try {
                        $this->notifyForUser($user);
                    } catch (Throwable $e) {
                        Log::warning('task_notification.generation_failed', [
                            'user_ulid' => $user->ulid,
                            'exception' => $e->getMessage(),
                        ]);
                    } finally {
                        // `finally` och inte slutet av try: ett fångat fel
                        // ska inte lämna en användares omfång kvar till nästa
                        // varv i loopen (Beslut 2).
                        $this->scopes->flush();
                    }
                }
            });
    }

    /**
     * En användare i taget: alla hens konton, och todoFor som redan
     * begränsar förekomsterna till de items hon når (issue 74). Kvar att
     * avgöra här är bara NIVÅN (Beslut 8) — se klassdocblocket. `$accountIds`
     * är kontona användaren är medlem i.
     */
    private function notifyForUser(User $user): void
    {
        $accountIds = $user->accounts->pluck('id')->values()->all();

        if ($accountIds === []) {
            return;
        }

        $occurrences = ScheduleOccurrence::query()
            ->todoFor($user, $accountIds)
            // En förekomst utan datum ger ingen notis (ADR-0052 § 3): det
            // finns ingen dag att påminna om. Villkoret ligger på FRÅGAN och
            // inte som en kontroll per rad — raden är utesluten innan den
            // når typvalet nedan, som annars hade jämfört null med ett datum.
            ->whereNotNull('due_at')
            ->visibleToday($user)
            ->with(['schedule.item.container.account'])
            ->get();

        // ETT anrop för alla containers förekomsterna ligger i. forContainers()
        // svarar med en nyckel per begärd container, så indexeringen nedan är
        // alltid definierad — en container utan svar blir `restricted([])` och
        // släpper inte igenom något.
        $scopes = $this->scopes->forContainers(
            $user,
            $occurrences->pluck('schedule.item.container_id')->unique()->values()->all(),
        );

        $occurrences = $occurrences->filter(
            fn (ScheduleOccurrence $occurrence): bool => $scopes[$occurrence->schedule->item->container_id]
                ->allows($occurrence->schedule->item->id, AccessLevel::WRITE),
        );

        // Ansvarig-grinden EFTER nivågrinden (ADR-0123 § 7): en ansvarig som
        // tappat `write` stoppas redan ovan, och hennes kolumner nollställs av
        // timsvepet. Filtret rör inte urvalet i scopeTodoFor(): uppgiften syns
        // i allas todo-lista, men bara den ansvarige påminns.
        $occurrences = $occurrences->filter(
            fn (ScheduleOccurrence $occurrence): bool => $occurrence->schedule->assignee_user_id === null
                || $occurrence->schedule->assignee_user_id === $user->id,
        );

        // Förekomsterna i en vilande container hittas som vanligt, men
        // notisen skapas utan leverans ([[ADR-0138 Vilande containrar]] § 4
        // och 8). Raden bär `dedupe_key`, så uppgiften ger inget meddelande i
        // efterhand när containern vaknar. Filtret i ListTodo sitter därför
        // inte i `scopeTodoFor()`.
        $dormant = app(DormantContainers::class)->idsForUser($user);

        foreach ($occurrences as $occurrence) {
            $this->notifyForOccurrence(
                $occurrence,
                $user,
                in_array($occurrence->schedule->item->container_id, $dormant, true),
            );
        }
    }

    /**
     * Typen följer klockan, aldrig en lagrad status: en öppen förekomst vars
     * `due_at` passerats är `task.overdue`, annars `task.due`. Båda kan
     * alltså skapas för samma förekomst över tid — först en `due` när den blir
     * synlig, sedan en `overdue` när datumet passerats — med två dedupe-nycklar.
     *
     * **Klockan är mottagarens, inte serverns** ([[ADR-0044 Användarens dag]]
     * § Beslut 2): `due_at` jämförs mot `$user->today()`, samma dag som
     * `scopeTodoFor()` valde ut förekomsten med. Serverns `Carbon::today()`
     * ligger en dag efter hennes mellan midnatt och klockan två svensk tid,
     * och gav då en `task.due` om en uppgift todo-listan redan visade som
     * försenad.
     */
    private function notifyForOccurrence(ScheduleOccurrence $occurrence, User $user, bool $silent): void
    {
        $container = $occurrence->schedule->item->container;

        $type = $occurrence->due_at->lessThan($user->today())
            ? Notification::TYPE_TASK_OVERDUE
            : Notification::TYPE_TASK_DUE;

        app(CreateNotification::class)->handle(
            type: $type,
            account: $container->account,
            user: $user,
            container: $container,
            subject: $occurrence,
            payload: [
                'title' => $occurrence->schedule->title,
                'item' => $occurrence->schedule->item->name,
                'container' => $container->name,
                'date' => $occurrence->due_at->toDateString(),
            ],
            dedupeKey: "{$type}:{$occurrence->ulid}:{$user->ulid}",
            silent: $silent,
        );
    }
}
