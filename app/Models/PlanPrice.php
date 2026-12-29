<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * En plans årsbelopp i en annan valuta än euro, i minsta enhet — se
 * [[Planer och kvoter]] § plan_price och
 * [[ADR-0141 Priser i kronor och dollar]].
 */
#[Fillable(['plan_id', 'currency', 'amount'])]
class PlanPrice extends Model
{
    protected $table = 'plan_price';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
        ];
    }
}
