<?php

namespace App\Actions\Schedule;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Notification\NotifyTaskAssigned;
use App\Exceptions\Api\ApiException;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\Schedule;
use App\Models\User;
use App\Support\Usage\MetadataLedger;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Skriver ett ändrat schema, återöppnar en förekomst vid en återaktivering och
 * loggar vad som ändrades — på ett ställe, så webbens och `/api`:s
 * uppdatering inte kan glida isär (issue 110, [[ADR-0043 Tre loggar]]
 * § Händelseloggen).
 *
 * Bryts ut enligt [[ADR-0024 Tunna controllers och actions]].
 * `UpdateScheduleRequest` delas redan av båda ytorna — också den regel som
 * nollar `interval_unit`/`interval_count` när typen blir `none` ligger kvar i
 * kontrollerna, för den hör till requestens sammanslagna tillstånd.
 *
 * **`$schedule` kommer färdigifylld.** Actionen läser skillnaden mot
 * databasen INNAN den sparar, för det är skillnaden som är händelsen.
 *
 * **En ändring loggas med fältens namn, inte med deras innehåll.**
 * `meta.changed` är namnen på de fält som ändrades. Titel och anteckning är
 * fritext och följer aldrig med, inte ens som gamla värdet: loggen får inte
 * bli ett andra register över vad användaren skrivit. `meta.values` bär gamla
 * och nya värdet för de fält som inte ÄR fritext — `recurrence_type` och
 * `interval_unit` (värdelistor), `interval_count` och `lead_days` (tal),
 * `anchor_date` (datum, som `Y-m-d`) och `is_active` (flaggan).
 *
 * **En ändring som inte ändrar något skriver ingen rad.** En PATCH med samma
 * värden som förut sparar ingenting och loggar ingenting.
 *
 * **Förvalet ignoreras för ett schema i inboxen** ([[ADR-0054 Inboxen]] § 5):
 * ett obearbetat schema har inget förval, och den invarianten hålls här så
 * att varken webbens formulär eller en handgjord PATCH kan bryta den.
 *
 * **Pausen är samma skrivning som en ändring av titeln** (issue 63a
 * § Beslut 6): bara `is_active` avgör vilken mening användaren möts av, och
 * `meta.changed` bär `is_active` i båda fallen.
 *
 * Ett PAUSAT schema som aktiveras och saknar en öppen förekomst öppnar en, i
 * samma transaktion (issue 22 § Beslut 3). Att pausa rör ALDRIG den öppna
 * förekomsten — raden ligger kvar och blockerar fortfarande de uppgifter som
 * beror på den.
 *
 * **En ändring av det återkommande FLYTTAR den öppna förekomsten** (M24,
 * issue 699 § Beslut 5): ändras `recurrence_type`, `interval_unit`,
 * `interval_count` eller `anchor_date` räknas `due_at` om, ändras bara
 * `lead_days` räknas `visible_from` om — i båda fallen av
 * OpenNextOccurrence::moveOpen(), i samma transaktion. Det gäller också ett
 * pausat schema: förekomsten ligger kvar och flyttas med sina nya värden.
 *
 * Flytten loggas INTE för sig (Beslut 6): raden `schedule.updated` bär redan
 * fälten i `meta.changed`/`meta.values`, och förekomsten är en följd av
 * ändringen, inte en egen handling — samma regel som CloseOccurrence följer
 * för förekomsten den öppnar.
 */
class UpdateSchedule
{
    /**
     * Fälten som får bära gamla och nya värdet i `meta.values` — värdelistor,
     * tal och datum. Titel och anteckning står med flit inte här.
     *
     * @var list<string>
     */
    private const VALUE_FIELDS = [
        'recurrence_type',
        'interval_unit',
        'interval_count',
        'anchor_date',
        'lead_days',
        'is_active',
        // Schemats förval (ADR-0052 § 2, M26 · issue 235 § Beslut 4): en
        // värdelista som `recurrence_type`, och det gamla och nya värdet hör i
        // loggen — förvalet får inte ändras utan att gå att läsa efteråt.
        'default_gtd_list',
    ];

    /**
     * Fälten som bestämmer den öppna förekomstens `due_at` (issue 699 § Beslut
     * 5). Ändras något av dem räknas förfallet om; annars räknas bara
     * `visible_from`.
     *
     * @var list<string>
     */
    private const DUE_FIELDS = [
        'recurrence_type',
        'interval_unit',
        'interval_count',
        'anchor_date',
    ];

    public function __construct(
        private readonly RecordAuditEvent $recordAuditEvent,
        private readonly OpenNextOccurrence $openNextOccurrence,
        private readonly ListAssignableUsers $assignableUsers,
        private readonly NotifyTaskAssigned $notifyTaskAssigned,
    ) {}

    /**
     * @param  User  $actor  Den som ändrar schemat; blir `user_id` på
     *                       loggraden. Behörigheten är redan prövad.
     * @param  string|null  $assignee  Den ansvariges ULID, eller null.
     * @param  bool  $assigneeGiven  Sant när klienten SKICKADE `assignee`.
     *                               En PATCH utan nyckeln lämnar den ansvarige
     *                               orörd, medan `assignee: null` tar bort
     *                               henne — därför två parametrar och inte en
     *                               nullable sträng ([[ADR-0123 Ansvarig för
     *                               en uppgift]] § 5).
     */
    public function handle(Schedule $schedule, User $actor, ?string $assignee = null, bool $assigneeGiven = false): void
    {
        // Ett schema som ligger i inboxen har inget förval ([[ADR-0054
        // Inboxen]] § 5): förekomsterna är obearbetade och får sin lista först
        // när uppgiften bearbetas. Formuläret skickar alltid fältet — dess
        // förval är *Next* — och en handgjord PATCH kan bära vilket värde som
        // helst, så invarianten hålls här och inte i vyn. Fältet IGNORERAS i
        // stället för att nekas: en titeländring på en obearbetad uppgift ska
        // inte falla på ett fält användaren inte rörde.
        if ($this->inInbox($schedule)) {
            $schedule->default_gtd_list = $schedule->getOriginal('default_gtd_list');
        }

        // Den ansvarige ([[ADR-0123 Ansvarig för en uppgift]] § 5). Bara när
        // klienten skickade fältet: en PATCH utan `assignee` lämnar henne
        // orörd. Uppslaget och prövningen ger 422
        // `schedule.assignee_not_eligible` — samma svar för en okänd ULID och
        // för en person utan `write`. Ett schema som ligger kvar i inboxen
        // klarar aldrig prövningen: `ListAssignableUsers` svarar `false` för
        // ett inbox-item (§ 12).
        if ($assigneeGiven) {
            $schedule->assignee_user_id = $this->resolveAssignee($schedule->item, $assignee);
        }

        // Läsningen sker FÖRE `save()`: `getDirty()` är skillnaden mot
        // databasen, och efter en sparad rad är den tom.
        $meta = $this->metaFor($schedule);

        // Återaktiveringen läses ur originalet och inte ur ett argument: två
        // anropare som var för sig räknar ut den kan räkna olika.
        $reactivated = $schedule->is_active && ! $schedule->getOriginal('is_active');

        // Före `save()`: efter en sparad rad är skillnaden mot databasen tom.
        $dueChanged = $schedule->isDirty(self::DUE_FIELDS);
        $leadChanged = $schedule->isDirty('lead_days');

        DB::transaction(function () use ($schedule, $actor, $meta, $reactivated, $dueChanged, $leadChanged): void {
            MetadataLedger::save($schedule);

            // Den ansvarige får veta att uppgiften är hennes, i samma
            // transaktion ([[ADR-0123 Ansvarig för en uppgift]] § 13). Bara
            // när kolumnen faktiskt ändrades till en person: en PATCH som
            // lämnar henne orörd ger ingen notis, och varken att ta bort
            // ansvaret eller nollställningen i ReleaseUnreachableAssignees
            // ger någon (§ 8 och § 13). Actionen prövar själv både null och
            // att man tilldelar sig själv.
            if ($schedule->wasChanged('assignee_user_id') && $schedule->assignee_user_id !== null) {
                $this->notifyTaskAssigned->handle($schedule, $actor);
            }

            if ($meta !== null) {
                $this->recordAuditEvent->handle(
                    action: AuditLog::ACTION_SCHEDULE_UPDATED,
                    account: $schedule->item->container->account,
                    user: $actor,
                    container: $schedule->item->container,
                    item: $schedule->item,
                    subjectType: 'schedule',
                    subjectUlid: $schedule->ulid,
                    meta: $meta,
                );
            }

            // Efter loggraden och före återaktiveringen (Beslut 5): den öppna
            // förekomsten flyttas med sina nya värden. Har schemat ingen öppen
            // rad att flytta gör anropet ingenting, och återaktiveringen
            // nedan öppnar en som vanligt.
            if ($dueChanged || $leadChanged) {
                $this->openNextOccurrence->moveOpen($schedule, $actor, $dueChanged);
            }

            if ($reactivated && ! $schedule->openOccurrence()->exists()) {
                // Dagen är den som aktiverar ([[ADR-0044 Användarens dag]]
                // § Beslut 3, issue 517) — samma regel som i CreateSchedule.
                $this->openNextOccurrence->handle($schedule, $actor->today());
            }
        });
    }

    /**
     * `meta` för de fält som ändrades, eller null när ingenting ändrades.
     *
     * @return array{changed: list<string>, values?: array<string, array{from: string|int|bool|null, to: string|int|bool|null}>}|null
     */
    private function metaFor(Schedule $schedule): ?array
    {
        $dirty = $schedule->getDirty();

        if ($dirty === []) {
            return null;
        }

        $changed = [];
        $values = [];

        foreach (array_keys($dirty) as $column) {
            $changed[] = $column;

            if (in_array($column, self::VALUE_FIELDS, true)) {
                $values[$column] = [
                    'from' => $this->valueFor($schedule, $column, original: true),
                    'to' => $this->valueFor($schedule, $column, original: false),
                ];
            }
        }

        $meta = ['changed' => $changed];

        if ($values !== []) {
            $meta['values'] = $values;
        }

        return $meta;
    }

    /**
     * Värdet med sin cast, serialiserat som kolumnen: ett datum har ingen
     * tidszon (issue 13a § Beslut 5).
     */
    private function valueFor(Schedule $schedule, string $column, bool $original): string|int|bool|null
    {
        $value = $original
            ? $schedule->getOriginal($column)
            : $schedule->getAttribute($column);

        return $value instanceof DateTimeInterface
            ? $value->format('Y-m-d')
            : $value;
    }

    /**
     * Ligger schemat på ett inbox-item? Containern är den enda som vet det
     * (`inbox_user_id`), och itemet kan vara mjukraderat — därav den
     * null-säkra vägen; ett schema utan item är inte i en inbox.
     */
    private function inInbox(Schedule $schedule): bool
    {
        return (bool) $schedule->item?->container?->isInbox();
    }

    /**
     * ULID:n blir en person, eller 422 — [[ADR-0123 Ansvarig för en uppgift]]
     * § 5. Samma uppslag och samma fel som i App\Actions\Schedule\
     * CreateSchedule, så skapande och ändring inte kan säga olika saker.
     */
    private function resolveAssignee(?Item $item, ?string $assignee): ?int
    {
        if ($assignee === null) {
            return null;
        }

        $user = User::query()->where('ulid', $assignee)->first();

        if ($item === null || $user === null || ! $this->assignableUsers->allows($item, $user)) {
            throw ApiException::make('schedule.assignee_not_eligible', [], 422);
        }

        return (int) $user->id;
    }
}
