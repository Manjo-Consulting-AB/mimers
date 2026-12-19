<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Database\Factories\FamilyInvitationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * En obesvarad inbjudan till en familj i Pro+ — se [[Planer och kvoter]]
 * § family_invitation och [[ADR-0128 Pro+ Familj]].
 *
 * Formen är densamma som för en betrodd kontakt: mottagaren är en adress
 * (`email`) och `token_hash` är SHA-256 av tokenet i länken. Klartexttokenet
 * finns aldrig i databasen, och hashen är dold i serialiseringen.
 */
#[Fillable([
    'payer_account_id',
    'invited_by_user_id',
    'email',
    'token_hash',
    'storage_cap_bytes',
    'expires_at',
    'accepted_at',
    'revoked_at',
])]
#[Hidden(['token_hash'])]
#[RouteKey('ulid')]
class FamilyInvitation extends Model
{
    /** @use HasFactory<FamilyInvitationFactory> */
    use HasFactory, HasUlid;

    /**
     * Tabellen heter `family_invitation`, i singular som `invitation`.
     */
    protected $table = 'family_invitation';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'storage_cap_bytes' => 'integer',
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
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
     * Personen som skickade inbjudan. NULL när personen raderats.
     *
     * @return BelongsTo<User, $this>
     */
    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by_user_id');
    }

    /**
     * Obesvarad och inte utgången — varken accepterad eller återkallad, och
     * `expires_at` i framtiden. Samma form som `Invitation::scopeOutstanding()`.
     *
     * @param  Builder<FamilyInvitation>  $query
     * @return Builder<FamilyInvitation>
     */
    public function scopeOutstanding(Builder $query): Builder
    {
        return $query
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now());
    }
}
