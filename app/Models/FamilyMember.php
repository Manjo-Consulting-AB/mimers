<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Database\Factories\FamilyMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * En medlem i en familj i Pro+ — se [[Planer och kvoter]] § family_member
 * och [[ADR-0128 Pro+ Familj]].
 *
 * Familjen är betalarens konto och raderna som pekar på det. Betalaren är
 * ingen rad: `payer_account_id` är betalaren, `account_id` är medlemmen, och
 * `account_id` är unik eftersom ett konto är med i högst en familj.
 */
#[Fillable([
    'payer_account_id',
    'account_id',
    'storage_cap_bytes',
    'joined_at',
])]
#[RouteKey('ulid')]
class FamilyMember extends Model
{
    /** @use HasFactory<FamilyMemberFactory> */
    use HasFactory, HasUlid;

    /**
     * Tabellen heter `family_member`, i singular som `account` och `user`.
     */
    protected $table = 'family_member';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'storage_cap_bytes' => 'integer',
            'joined_at' => 'datetime',
        ];
    }

    /**
     * Kontot som betalar för familjen.
     *
     * @return BelongsTo<Account, $this>
     */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'payer_account_id');
    }

    /**
     * Medlemmens konto.
     *
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
