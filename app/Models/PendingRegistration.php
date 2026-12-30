<?php

namespace App\Models;

use Database\Factories\PendingRegistrationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * En webbregistrering som väntar på att adressen bekräftas, se
 * [[ADR-0137 Vägen in]] § 2 och 3 och [[Konton och åtkomst]] §
 * pending_registration. Flödet bor i App\Actions\Auth\StartsRegistration och
 * App\Actions\Auth\ConfirmsRegistration; modellen bär bara casts.
 *
 * `password_hash` är hashat redan här, `token_hash` är SHA-256 av slumpen i
 * mejlets länk och `code_hash` en `Hash::make()` av koden. Kupongkoden och
 * inbjudningstoken är krypterade. Inget av det ska någonsin serialiseras,
 * därför `Hidden` som i MagicLinkToken.
 */
#[Fillable([
    'email', 'name', 'password_hash', 'voucher_code', 'discount_code', 'invitation_token',
    'terms_accepted_at', 'registration_ip', 'locale', 'token_hash', 'code_hash',
    'attempts', 'sent_count', 'last_sent_at', 'expires_at',
])]
#[Hidden(['password_hash', 'voucher_code', 'invitation_token', 'token_hash', 'code_hash'])]
class PendingRegistration extends Model
{
    /** @use HasFactory<PendingRegistrationFactory> */
    use HasFactory;

    /** Antal felaktiga koder innan koden slutar gälla. */
    public const MAX_ATTEMPTS = 5;

    /** Högst så många mejl per rad, det första inräknat. */
    public const MAX_SENT = 5;

    /** Minsta tid mellan två mejl, i sekunder. */
    public const RESEND_SECONDS = 60;

    /** Sessionsnyckeln som pekar på sessionens egen rad. */
    public const SESSION_KEY = 'pending_registration';

    protected $table = 'pending_registration';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'voucher_code' => 'encrypted',
            'invitation_token' => 'encrypted',
            'terms_accepted_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'expires_at' => 'datetime',
            'attempts' => 'integer',
            'sent_count' => 'integer',
        ];
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function codeIsLocked(): bool
    {
        return $this->attempts >= self::MAX_ATTEMPTS;
    }
}
