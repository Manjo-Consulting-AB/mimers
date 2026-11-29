<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Database\Factories\PasskeyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * En passkey (issue 549 · [[ADR-0105 Passkeys]] § 1, [[Konton och åtkomst]]).
 *
 * `credential_id` är base64url, `public_key` den COSE-kodade nyckeln.
 * Nyckelmaterialet är dolt i serialiseringen och lämnar aldrig servern:
 * varken sidan, säkerhetsloggen eller svaret på art. 15 tar med det.
 *
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property string $name
 * @property string $credential_id
 * @property string $public_key
 * @property int $sign_count
 * @property array<int, string> $transports
 * @property string $aaguid
 * @property bool $backup_eligible
 * @property Carbon|null $last_used_at
 */
#[Fillable([])]
#[Hidden(['credential_id', 'public_key'])]
class Passkey extends Model
{
    /** @use HasFactory<PasskeyFactory> */
    use HasFactory;

    use HasUlid;

    protected $table = 'passkey';

    /** Högst så många per användare (ADR-0105 § 1). */
    public const MAX_PER_USER = 10;

    /** Längsta namnet. */
    public const NAME_MAX_LENGTH = 60;

    protected function casts(): array
    {
        return [
            'transports' => 'array',
            'backup_eligible' => 'boolean',
            'sign_count' => 'integer',
            'last_used_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
