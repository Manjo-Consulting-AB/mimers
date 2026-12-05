<?php

namespace App\Actions\Field;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Tidpunkten måste rymmas i `item_field_point.recorded_at`, se
 * [[ADR-0115 Seriefält]] § 4 och 9 och issue 618.
 *
 * **`recorded_at` är en `TIMESTAMP`.** På MariaDB går den från
 * `1970-01-01 00:00:01` till `2038-01-19 03:14:07` UTC; ett `at` utanför
 * spannet — ett felskrivet år, `1965-05-01`, `2040-01-01` — gav förut ett
 * databasfel och 500 i strikt läge. sqlite (testsviten) märker inget, så
 * gränsen prövas här och inte av kolumnen.
 *
 * **Framtiden inom intervallet är tillåten.** En mätning kan vara
 * inrapporterad i förväg; bara det kolumnen inte kan lagra avvisas.
 *
 * Tolkningen är App\Actions\Field\FieldPointTime:s, så gränsen mäts mot
 * samma UTC-tidpunkt som skrivs — ett datum utan tidszon tolkas i användarens
 * tidszon först.
 */
final class FieldPointTimeInRange implements ValidationRule
{
    public function __construct(private readonly User $user) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            return;
        }

        $time = FieldPointTime::parse($value, $this->user);

        if ($time === null || ! FieldPointTime::withinColumnRange($time)) {
            // Requesten är API:ets, och API-höljet bär koden
            // `validation.field_point_time_in_range`; meningen används
            // aldrig där. Se AGENTS.md § Felformat i API:et.
            $fail('The time must fall between 1970-01-01 and 2038-01-19 UTC.');
        }
    }
}
