<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * En panel på containerns översikt med personens plats och storlek i
 * rutnätet, se [[ADR-0126 Översiktens fria rutnät]]. Pivot utan `ulid` och
 * `deleted_at`; raderna ersätts som helhet av
 * App\Actions\User\SaveOverviewLayout.
 */
#[Fillable([])]
class OverviewTile extends Model
{
    protected $table = 'overview_tile';

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
