<?php

namespace App\Http\Requests\Field;

use App\Actions\Field\FieldPointRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * GET /api/containers/{container}/items/{item}/fields/{field}/points, se
 * [[ADR-0115 Seriefält]] § 9 och issue 618.
 *
 * `from` och `to` är frivilliga och tolkas som tidpunkterna i
 * App\Actions\Field\FieldPointTime — ett datum utan klockslag är användarens
 * midnatt. `cursor` är `meta.next_cursor` från föregående sida.
 *
 * Behörigheten prövas av kontrollern (`ItemPolicy::view`).
 */
class IndexFieldPointRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'nullable', 'string', 'date', 'regex:'.FieldPointRules::ISO_8601_PATTERN],
            'to' => ['sometimes', 'nullable', 'string', 'date', 'regex:'.FieldPointRules::ISO_8601_PATTERN],
            'cursor' => ['sometimes', 'nullable', 'string', 'max:128'],
        ];
    }
}
