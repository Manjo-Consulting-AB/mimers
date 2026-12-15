<?php

namespace App\Http\Requests;

use App\Support\Frontend\OverviewPanels;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Layouten personen sparar, se [[ADR-0126 Översiktens fria rutnät]] § 11:
 * varje känd nyckel exakt en gång, heltal inom rutnätet, storlek inom
 * panelens gränser och inga två synliga paneler som överlappar. Annars
 * valideringsfel och ingenting skrivs. En dold panel prövas för storlek och
 * gränser men inte för överlapp (§ 15).
 */
class UpdateOverviewLayoutRequest extends FormRequest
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
            'tiles' => ['required', 'array', 'size:'.count(OverviewPanels::tileKeys())],
            'tiles.*' => ['required', 'array'],
            'tiles.*.key' => ['required', 'string', 'distinct', Rule::in(OverviewPanels::tileKeys())],
            'tiles.*.x' => ['required', 'integer', 'min:0', 'max:'.(OverviewPanels::COLUMNS - 1)],
            'tiles.*.y' => ['required', 'integer', 'min:0', 'max:'.OverviewPanels::MAX_Y],
            'tiles.*.w' => ['required', 'integer', 'min:1', 'max:'.OverviewPanels::MAX_W],
            'tiles.*.h' => ['required', 'integer', 'min:1', 'max:'.OverviewPanels::MAX_H],
            'tiles.*.hidden' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Prövningarna som beror på flera fält, och som bara körs när reglerna
     * ovan gått igenom.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var list<array<string, mixed>> $tiles */
            $tiles = $this->input('tiles');
            $visible = [];

            foreach ($tiles as $tile) {
                $key = (string) $tile['key'];
                [$x, $y, $w, $h] = [(int) $tile['x'], (int) $tile['y'], (int) $tile['w'], (int) $tile['h']];
                $limits = OverviewPanels::TILES[$key];

                if ($w < $limits['min_w'] || $h < $limits['min_h'] || $x + $w > OverviewPanels::COLUMNS) {
                    $validator->errors()->add('tiles', 'validation.failed');

                    return;
                }

                if (! filter_var($tile['hidden'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    $visible[] = [$x, $y, $w, $h];
                }
            }

            foreach ($visible as $i => $a) {
                foreach (array_slice($visible, $i + 1) as $b) {
                    if ($a[0] < $b[0] + $b[2] && $b[0] < $a[0] + $a[2] && $a[1] < $b[1] + $b[3] && $b[1] < $a[1] + $a[3]) {
                        $validator->errors()->add('tiles', 'validation.failed');

                        return;
                    }
                }
            }
        });
    }
}
