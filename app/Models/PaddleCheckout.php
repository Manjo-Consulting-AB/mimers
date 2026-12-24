<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ett köp som Mimers själv startat — bara det ger en plan. Se
 * [[Planer och kvoter]] § paddle_checkout.
 */
class PaddleCheckout extends Model
{
    protected $table = 'paddle_checkout';

    protected $guarded = [];

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
