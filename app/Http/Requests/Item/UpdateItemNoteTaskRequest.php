<?php

namespace App\Http\Requests\Item;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PATCH /containers/{container}/items/{item}/notes/tasks — [[ADR-0127
 * Anteckningens verktyg]] § 4. Behörigheten prövas i kontrollern.
 */
class UpdateItemNoteTaskRequest extends FormRequest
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
            'index' => ['required', 'integer', 'min:0'],
            'checked' => ['required', 'boolean'],
        ];
    }
}
