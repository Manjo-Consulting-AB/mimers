<?php

namespace App\Http\Requests\Transaction;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Filtren på `/finances` (issue 1805 · [[ADR-0103 Finances över hela
 * kontot]]): reglerna från ContainerCostFilterRequest utan de containerbundna
 * `exists`-reglerna, plus `container` (en lista med ULID:er).
 *
 * `category` och `item` hör till en container, och vilken container det är
 * avgörs först när urvalet är gjort — så de bevisas inte här. Ett värde som
 * inte går att läsa (ett datum som inte är ett datum, en ULID som inte är en
 * ULID, ett `container` som inte är en lista) blir inget filter i stället för
 * ett fel, samma linje som DocumentController. Fel som kvarstår är de som
 * ContainerCostFilterRequest också ger: `to` före `from`, en för lång motpart
 * och en okänd riktning.
 *
 * Ingen plangrind: den prövas av kontrollern per container (Riktning 5).
 */
class FinanceFilterRequest extends FormRequest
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
        $to = ['nullable', 'date_format:Y-m-d'];

        if ($this->filled('from') && $this->filled('to')) {
            $to[] = 'after_or_equal:from';
        }

        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => $to,
            'supplier' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', 'string'],
            'item' => ['nullable', 'string'],
            'kind' => ['nullable', 'string', Rule::in(['expense', 'income', 'all'])],
            'counterparty' => ['nullable', 'string', 'max:255'],
            'container' => ['nullable', 'array'],
            'container.*' => ['string'],
        ];
    }

    /**
     * Sanerar det som inte går att läsa till ett saknat filter, före
     * valideringen.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('supplier') && ! $this->has('counterparty')) {
            $this->merge(['counterparty' => $this->input('supplier')]);
        }

        $clean = [];

        foreach (['from', 'to'] as $key) {
            $clean[$key] = $this->validDate($this->input($key));
        }

        foreach (['category', 'item'] as $key) {
            $value = $this->input($key);
            $clean[$key] = is_string($value) && Str::isUlid($value) ? $value : null;
        }

        $container = $this->input('container');
        $container = is_string($container) ? [$container] : $container;

        $clean['container'] = is_array($container)
            ? array_values(array_unique(array_filter(
                $container,
                static fn (mixed $value): bool => is_string($value) && Str::isUlid($value),
            )))
            : null;

        $this->merge($clean);
    }

    private function validDate(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1) {
            return null;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }
}
