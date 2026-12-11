<?php

namespace App\Http\Requests\Schedule;

use App\Models\Schedule;
use Illuminate\Validation\Rule;

/**
 * Reglerna för schemats EGNA fält — titel, anteckning, typ, intervall, datum
 * och påminnelsedagar — på ett ställe, så att ändringsformuläret och
 * bearbetningen av en inbox-uppgift inte kan glida isär
 * ([[ADR-0054 Inboxen]] tillägg 2026-12-06, M128 · issue 2116).
 *
 * **Alla fält är frivilliga** (`sometimes`): både en PATCH och en
 * bearbetning skickar bara det användaren rörde. Reglerna gäller därför det
 * SAMMANSLAGNA tillståndet — `validationData()` lägger radens nuvarande
 * värden under klientens, så att ett anrop som bara ändrar titeln på ett
 * `fixed`-schema inte tvingas skicka om sina intervallkolumner, och så att
 * `fixed`/`interval` fortfarande kräver intervall och datum.
 *
 * **`none` nollar intervallkolumnerna** i den sammanslagna datan i stället för
 * att tvinga fram dem ur raden: de är på väg att nollställas, och ett värde
 * klienten skickade med behålls så att `prohibited_if` kan avvisa det.
 *
 * Klassen bär bara regler och sammanslagning — inte behörighet, målitem eller
 * fält som bara hör till en av ytorna (`is_active`, `default_gtd_list` och
 * `return` stannar i UpdateScheduleRequest).
 */
final class ScheduleFieldRules
{
    /**
     * Fälten reglerna i `rules()` gäller, i den ordning de skrivs. Anropare
     * som ska föra vidare bara det klienten skickade filtrerar på listan.
     *
     * `assignee` står med flit UTANFÖR listan: det är en användares ULID och
     * ingen kolumn. Den som för vidare kolumnerna till `fill()` ska inte bära
     * med den — uppslaget och prövningen mot itemets `write` görs av
     * App\Actions\Schedule\CreateSchedule, UpdateSchedule och
     * App\Actions\Inbox\ProcessInboxTask, som skriver `assignee_user_id`.
     *
     * @var list<string>
     */
    public const FIELDS = [
        'title',
        'notes',
        'recurrence_type',
        'interval_unit',
        'interval_count',
        'anchor_date',
        'lead_days',
    ];

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'title' => ['sometimes', 'string', 'max:255'],
            'notes' => ['sometimes', 'nullable', 'string'],
            'recurrence_type' => ['sometimes', Rule::in(Schedule::RECURRENCE_TYPES)],
            'interval_unit' => [
                'sometimes',
                'nullable',
                'prohibited_if:recurrence_type,none',
                'required_if:recurrence_type,fixed',
                'required_if:recurrence_type,interval',
                Rule::in(Schedule::INTERVAL_UNITS),
            ],
            'interval_count' => [
                'sometimes',
                'nullable',
                'prohibited_if:recurrence_type,none',
                'required_if:recurrence_type,fixed',
                'required_if:recurrence_type,interval',
                'integer',
                'min:1',
            ],
            // Frivillig för `none`, obligatorisk för de återkommande typerna
            // (ADR-0052 § 3, M26 · issue 236 § Beslut 1). `sometimes` plus
            // `nullable`: att tömma datumet på ett `none`-schema är lagligt.
            'anchor_date' => [
                'sometimes',
                'nullable',
                'required_if:recurrence_type,fixed',
                'required_if:recurrence_type,interval',
                'date_format:Y-m-d',
            ],
            'lead_days' => ['sometimes', 'integer', 'min:0', 'max:365'],
            // Den ansvarige som en användares ULID, eller `null` för att ta
            // bort henne ([[ADR-0123 Ansvarig för en uppgift]] § 5 och § 10).
            // En saknad nyckel lämnar fältet orört. Varken uppslaget eller
            // prövningen bor här: actions ger
            // `schedule.assignee_not_eligible` för en okänd ULID och för en
            // person som inte når itemet på `write` — samma fel för båda, så
            // svaret inte röjer om en adress finns (§ 12).
            'assignee' => ['sometimes', 'nullable', 'string'],
        ];
    }

    /**
     * Den data valideringen ser: schemats nuvarande värden sammanslagna med
     * klientens. Intervallkolumnerna plockas ur de nuvarande värdena när
     * typen är `none`, eftersom de är på väg att nollställas — klientens egna
     * värden (om några) behålls så att de kan avvisas.
     *
     * Raddens värden läses genom attributen (inte getAttributes) så
     * `anchor_date` serialiseras som "2027-05-05" och `lead_days`/
     * `interval_count` som int — databasens råa format (sqlite kan ge
     * "2027-05-05 00:00:00") skulle annars fälla `date_format:Y-m-d` på
     * oförändrade fält.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function validationData(Schedule $schedule, array $input): array
    {
        $current = [
            'title' => $schedule->title,
            'notes' => $schedule->notes,
            'recurrence_type' => $schedule->recurrence_type,
            'interval_unit' => $schedule->interval_unit,
            'interval_count' => $schedule->interval_count,
            'anchor_date' => $schedule->anchor_date?->toDateString(),
            'lead_days' => $schedule->lead_days,
        ];

        $data = array_merge($current, $input);

        if (($data['recurrence_type'] ?? null) === 'none') {
            $data['interval_unit'] = array_key_exists('interval_unit', $input) ? $input['interval_unit'] : null;
            $data['interval_count'] = array_key_exists('interval_count', $input) ? $input['interval_count'] : null;
        }

        return $data;
    }
}
