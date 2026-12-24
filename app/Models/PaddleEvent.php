<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * En händelse från Paddle, utan innehåll — bara id:n och tider. Se
 * [[Planer och kvoter]] § paddle_event och [[ADR-0139 Betalningen genom
 * Paddle]]. `updated_at` är tidpunkten för det senaste försöket och styr
 * väntan mellan försöken.
 */
class PaddleEvent extends Model
{
    protected $table = 'paddle_event';

    /** Högst så här många försök innan jobbet larmar och ger upp. */
    public const MAX_ATTEMPTS = 20;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'processed_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }
}
