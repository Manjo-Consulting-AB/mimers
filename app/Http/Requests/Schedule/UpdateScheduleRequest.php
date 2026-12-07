<?php

namespace App\Http\Requests\Schedule;

use App\Models\Schedule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PATCH /api/containers/{container}/items/{item}/schedules/{schedule}, se
 * issue 21 § Beslut 5 och § Att se upp med. Varje dokumenterat fält är
 * valfritt (`sometimes`); bara skickade fält ändras.
 *
 * Reglerna gäller det SAMMANSLAGNA tillståndet efter ändringen, inte bara
 * de fält som skickades med. Därför lägger validationData() raden nuvarande
 * värden under klientens — ett PATCH som bara ändrar `title` på ett
 * `fixed`-schema ska inte tvingas skicka om sina intervallkolumner, och en
 * omkoppling från `interval` till `none` är laglig trots att raden just nu
 * har intervalvärden (de nollställs i samma skrivning).
 *
 * En klient som skickar `interval_unit`/`interval_count` tillsammans med
 * `recurrence_type: none` avvisas däremot (prohibited_if) — se
 * StoreScheduleRequest, samma regel.
 */
class UpdateScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        // App\Policies\ContainerPolicy::update() avgör behörighet i
        // kontrollern, inte här — se issue 21 § Beslut 2.
        return true;
    }

    /**
     * Den data valideringen ser: radens nuvarande värden sammanslagna med
     * klientens — samma sammanslagning som bearbetningen av en inbox-uppgift
     * använder, se App\Http\Requests\Schedule\ScheduleFieldRules.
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
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...ScheduleFieldRules::rules(),
            'is_active' => ['sometimes', 'boolean'],
            // Vägen tillbaka från webben (issue 1158). Prövas med safeReturn()
            // i kontrollern; ingen schemakolumn.
            'return' => ['sometimes', 'nullable', 'string'],
            // Schemats förval (ADR-0052 § 2, M26 · issue 235 § Beslut 4).
            // Nullbar med flit: förvalet får tömmas, och `null` är då svaret på
            // "inget förval ännu" — samma tillstånd ett nytt schema föds i.
            // Bara `next` och `someday` är förval; `waiting` gäller en enskild
            // gång och `inbox` är bara en förekomsts första hem.
            'default_gtd_list' => ['sometimes', 'nullable', Rule::in(Schedule::DEFAULT_GTD_LISTS)],
        ];
    }
}
