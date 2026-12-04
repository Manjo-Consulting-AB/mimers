<?php

namespace App\Http\Requests\Field;

use App\Actions\Field\FieldPointRules;
use App\Actions\Field\FieldPointTimeInRange;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

/**
 * PATCH /api/containers/{container}/items/{item}/fields/{field}/points/{point},
 * se [[ADR-0115 Seriefält]] § 9 och issue 618.
 *
 * Kroppen är något av `{value}`, `{at}` och `{note}`. Att flytta värdet till
 * en tidpunkt som redan finns avvisas av App\Actions\Field\UpdateFieldPoint
 * med 422 `field.point_time_taken` — det kräver databasen och prövas därför
 * inte här. En tidpunkt utanför `recorded_at`s spann avvisas däremot här, av
 * App\Actions\Field\FieldPointTimeInRange.
 *
 * Behörigheten prövas av kontrollern (`ItemPolicy::update`).
 */
class UpdateFieldPointRequest extends FormRequest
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
            'value' => ['sometimes', 'required', 'numeric', 'regex:'.FieldPointRules::VALUE_PATTERN],
            'at' => ['sometimes', 'required', 'string', 'date', 'regex:'.FieldPointRules::ISO_8601_PATTERN, new FieldPointTimeInRange($user)],
            'note' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
