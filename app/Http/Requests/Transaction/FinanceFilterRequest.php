<?php

namespace App\Http\Requests\Transaction;

use App\Support\Transaction\ReportRange;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Filtren på `/finances` (issue 1805 · [[ADR-0103 Finances över hela
 * kontot]]): reglerna från ContainerCostFilterRequest utan de containerbundna
 * `exists`-reglerna, plus `container` och `tags` (listor med ULID:er).
 *
 * `category`, `item` och `tags` hör till en container, och vilken container det är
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
            'range' => ['nullable', 'string', Rule::in(ReportRange::VALUES)],
            'supplier' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', 'string'],
            'item' => ['nullable', 'string'],
            'kind' => ['nullable', 'string', Rule::in(['expense', 'income', 'all'])],
            'counterparty' => ['nullable', 'string', 'max:255'],
            'container' => ['nullable', 'array'],
            'container.*' => ['string'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string'],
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

        // Perioden: ett okänt värde är inget filter (ADR-0131).
        $range = $this->input('range');
        $clean['range'] = is_string($range) && in_array($range, ReportRange::VALUES, true) ? $range : null;

        foreach (['category', 'item'] as $key) {
            $value = $this->input($key);
            $clean[$key] = is_string($value) && Str::isUlid($value) ? $value : null;
        }

        foreach (['container', 'tags'] as $key) {
            $clean[$key] = $this->ulidList($this->input($key));
        }

        $this->merge($clean);
    }

    /**
     * @return list<string>|null
     */
    private function ulidList(mixed $value): ?array
    {
        $value = is_string($value) ? [$value] : $value;

        return is_array($value)
            ? array_values(array_unique(array_filter(
                $value,
                static fn (mixed $ulid): bool => is_string($ulid) && Str::isUlid($ulid),
            )))
            : null;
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
