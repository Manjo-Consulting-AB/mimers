<?php

namespace App\Http\Requests\Field;

use App\Actions\Field\FieldPointRules;
use App\Actions\Field\FieldPointTimeInRange;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/containers/{container}/items/{item}/fields/{field}/points, se
 * [[ADR-0115 Seriefält]] § 9 och issue 618.
 *
 * Kroppen är `{value, at?, note?}`. `value` är ett tal med samma form som ett
 * talfält; `at` är ISO 8601, med eller utan tidszon, eller bara ett datum.
 * Ett flyttal görs om till en decimalsträng utan exponent före valideringen,
 * som App\Actions\Field\ItemFieldInput gör för talfält — `1.0E+3` ska bli
 * `1000`, inte falla på regexen.
 *
 * `at` prövas också mot `recorded_at`s spann av
 * App\Actions\Field\FieldPointTimeInRange: ett årtal kolumnen inte rymmer är
 * ett valideringsfel, inte ett databasfel.
 *
 * Behörigheten prövas av kontrollern (`ItemPolicy::update`), aldrig här.
 */
class StoreFieldPointRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $value = $this->input('value');

        if (is_float($value)) {
            $this->merge(['value' => sprintf('%.6F', $value)]);
        }

        if (is_string($this->input('note'))) {
            $this->merge(['note' => trim($this->input('note'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();

        return [
            'value' => ['required', 'numeric', 'regex:'.FieldPointRules::VALUE_PATTERN],
            'at' => ['sometimes', 'nullable', 'string', 'date', 'regex:'.FieldPointRules::ISO_8601_PATTERN, new FieldPointTimeInRange($user)],
            'note' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
