<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Database\Factories\TrustedContactRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * En betrodd kontakts begäran om åtkomst, se [[ADR-0112 Konto efter
 * dödsfall]] § 3–5 och [[Konton och åtkomst]] § trusted_contact_request
 * (issue 589).
 *
 * **Statusarna är en livscykel, inte en flagga.** `pending` är en begäran som
 * väntar på `due_at`; `awaiting_approval` betyder att användaren varit aktiv
 * efter `requested_at` och att begäran därför väntar på ett uttryckligt svar;
 * `blocked_by_quota` betyder att kontaktens konto inte rymde innehållet och
 * att kontakten får försöka igen; `approved` är användarens ja, som
 * verkställs i samma svep och lämnar `executed`. `rejected` och `cancelled`
 * är slutlägen så när som på att en nekad begäran får ersättas av en ny
 * efter 30 dagar.
 *
 * **Bara en öppen begäran per kontakt.** OPEN_STATUSES är listan regeln
 * prövar mot, och den formuleras här så att
 * App\Actions\TrustedContact\RequestTrustedContactAccess inte kan glida isär
 * från modellens statusar.
 *
 * `requested_at` och `due_at` är tidsstämplar i UTC. `due_at` är
 * `requested_at` plus kontaktens `wait_days` när begäran skapades — en senare
 * ändring av väntetiden rör inte en begäran som redan gjorts.
 */
#[Fillable([
    'trusted_contact_id',
    'status',
    'requested_at',
    'due_at',
    'last_reminded_at',
    'decided_at',
    'executed_at',
])]
#[RouteKey('ulid')]
class TrustedContactRequest extends Model
{
    /** @use HasFactory<TrustedContactRequestFactory> */
    use HasFactory, HasUlid;

    /** Begäran väntar på att väntetiden ska löpa ut. */
    public const STATUS_PENDING = 'pending';

    /** Användaren har godkänt; verkställs i samma svep. */
    public const STATUS_APPROVED = 'approved';

    /** Användaren har nekat. Kontakten får begära igen efter 30 dagar. */
    public const STATUS_REJECTED = 'rejected';

    /** Kontakten eller ägaren tog bort kontakten medan begäran var öppen. */
    public const STATUS_CANCELLED = 'cancelled';

    /** Användaren har varit aktiv efter begäran; ett uttryckligt svar krävs. */
    public const STATUS_AWAITING_APPROVAL = 'awaiting_approval';

    /** Kontaktens konto rymde inte innehållet; begäran kan försökas igen. */
    public const STATUS_BLOCKED_BY_QUOTA = 'blocked_by_quota';

    /** Begäran är verkställd. */
    public const STATUS_EXECUTED = 'executed';

    /**
     * Alla statusar — samma värden som CHECK-villkoret i migrationen.
     *
     * @var list<string>
     */
    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_CANCELLED,
        self::STATUS_AWAITING_APPROVAL,
        self::STATUS_BLOCKED_BY_QUOTA,
        self::STATUS_EXECUTED,
    ];

    /**
     * Statusarna som räknas som en ÖPPEN begäran. Bara en sådan får finnas
     * per kontakt; `rejected`, `cancelled` och `executed` är stängda.
     *
     * @var list<string>
     */
    public const OPEN_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_AWAITING_APPROVAL,
        self::STATUS_BLOCKED_BY_QUOTA,
    ];

    /**
     * Efter en nekad begäran får kontakten begära igen tidigast så här många
     * dagar senare — [[ADR-0112 Konto efter dödsfall]] § 3.
     */
    public const REJECTION_COOLDOWN_DAYS = 30;

    /**
     * Tabellen heter `trusted_contact_request`, i singular som
     * `trusted_contact`.
     */
    protected $table = 'trusted_contact_request';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'due_at' => 'datetime',
            'last_reminded_at' => 'datetime',
            'decided_at' => 'datetime',
            'executed_at' => 'datetime',
        ];
    }

    /**
     * Kontakten begäran gäller.
     *
     * @return BelongsTo<TrustedContact, $this>
     */
    public function trustedContact(): BelongsTo
    {
        return $this->belongsTo(TrustedContact::class);
    }

    /**
     * Är begäran fortfarande öppen? Se OPEN_STATUSES.
     */
    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    /**
     * Väntar begäran på att väntetiden ska löpa ut? Bara `pending` verkställs
     * automatiskt av jobbet; övriga öppna statusar kräver ett svar eller en
     * ny framgång.
     */
    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }
}
