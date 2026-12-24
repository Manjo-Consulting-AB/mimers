<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * En uppsägning hos Paddle som Mimers själv ska göra — se [[ADR-0139
 * Betalningen genom Paddle]] § Byten och avslut. Raden har med flit ingen
 * koppling till kontot: den ska finnas kvar när kontot är raderat.
 * `updated_at` är tidpunkten för det senaste försöket och styr väntan.
 */
class PaddleCancellation extends Model
{
    protected $table = 'paddle_cancellation';

    /** Efter så här många misslyckade försök larmar jobbet, och därefter varje dygn. */
    public const ALARM_AFTER_ATTEMPTS = 10;

    public const REASON_ACCOUNT_DELETED = 'account_deleted';

    public const REASON_DEATH = 'death';

    public const REASON_REFUND = 'refund';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'done_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }
}
