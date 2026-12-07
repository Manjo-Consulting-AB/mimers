<?php

namespace App\Http\Requests\Inbox;

use App\Http\Requests\Schedule\ScheduleFieldRules;
use App\Http\Requests\TargetItemRequest;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use Illuminate\Validation\Rule;

/**
 * Kroppen för `POST /inbox/tasks/{schedule}/process` —
 * `{"target": "<item-ulid>", "gtd_list": "next", "due_at": "2026-11-01"}`,
 * och sedan M128 · issue 2116 schemats egna fält på samma sätt som
 * ändringsformuläret: `title`, `notes`, `recurrence_type`, `interval_unit`,
 * `interval_count`, `anchor_date` och `lead_days`, alla frivilliga.
 * Se [[ADR-0054 Inboxen]] § 6 och tillägget 2026-12-06.
 *
 * **Målet är ett item och kan ligga var som helst** där användaren har
 * `create`, precis som för en flytt: ULID:n slås upp globalt av
 * App\Http\Requests\TargetItemRequest, som den här klassen ärver — 404 för en
 * ULID som saknas eller är mjukraderad. Väljaren (issue 242) visar aldrig en
 * inbox, så ett inbox-item kan inte väljas som mål.
 *
 * **Listan krävs och är en av de tre lagrade** (`ScheduleOccurrence::
 * GTD_LISTS`) — att bearbeta en uppgift ÄR att ge den en lista, och *Calendar*
 * och *Done* är härledda vyer som aldrig skrivs i kolumnen (ADR-0052 § 1).
 *
 * **Schemats fält delar regler med ändringsformuläret** genom
 * App\Http\Requests\Schedule\ScheduleFieldRules: samma `validationData()`-
 * sammanslagning mot schemats nuvarande värden, så att `fixed`/`interval`
 * kräver intervall och datum och att `none` nollar intervallet. Ett fält som
 * inte skickades rörs inte, och ändringen skrivs genom
 * App\Actions\Schedule\UpdateSchedule i samma transaktion som flytten.
 *
 * **`due_at` behåller sin gamla betydelse** — det valda förfallet, som för
 * ett `none`-schema blir `anchor_date`. Det står kvar så att befintliga
 * anropare i `/api` och `inbox_tasks_process` fungerar oförändrade, men får
 * inte blandas med `anchor_date` i samma begäran: de beskriver samma datum på
 * två sätt, och vilket som gällde hade varit en gissning. Spärren läser
 * klientens egna nycklar, inte den sammanslagna datan — `anchor_date` finns
 * ju alltid där ur en återkommande rad.
 */
class ProcessInboxTaskRequest extends TargetItemRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'target' => ['required', 'string'],
            'gtd_list' => ['required', Rule::in(ScheduleOccurrence::GTD_LISTS)],
            'due_at' => [
                'nullable',
                'date',
                Rule::prohibitedIf(fn (): bool => $this->has('anchor_date')),
            ],
            ...ScheduleFieldRules::rules(),
        ];
    }

    /**
     * Samma sammanslagning som ändringsformuläret: schemats nuvarande värden
     * under klientens, så att reglerna gäller tillståndet efter ändringen.
     *
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        $schedule = $this->route('schedule');

        return $schedule instanceof Schedule
            ? ScheduleFieldRules::validationData($schedule, $this->all())
            : $this->all();
    }

    /**
     * Fälten som ska skrivas genom UpdateSchedule — bara de klienten
     * SKICKADE, inte de sammanslagna nuvarande värdena. `validated()` bär
     * annars hela raden, och ett tomt fält ska lämna schemat orört.
     *
     * **`none` nollar intervallet** även om klienten inte skickade de två
     * kolumnerna: samma nollning som `validationData()` gjorde för
     * valideringen, och samma skrivning som ändringsformuläret gör genom sin
     * `validated()`. Utan den hade ett återkommande schema kunnat bli `none`
     * med kvarvarande intervallvärden, ett tillstånd modellen inte har.
     *
     * @return array<string, mixed>
     */
    public function scheduleFields(): array
    {
        $fields = array_intersect_key(
            $this->validated(),
            $this->only(ScheduleFieldRules::FIELDS),
        );

        if (($fields['recurrence_type'] ?? null) === 'none') {
            $fields['interval_unit'] = null;
            $fields['interval_count'] = null;
        }

        return $fields;
    }
}
