<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Database\Factories\EstateCaseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ett dödsboärende — se [[ADR-0112 Konto efter dödsfall]] § 6, § 7 och § 9
 * samt [[Konton och åtkomst]] § estate_case.
 *
 * **Ytan är kommandon, inte en sida.** Ärendet skapas av
 * App\Actions\Estate\OpenEstateCase, läses av ShowEstateCase, kopplas till
 * ett konto av LinkEstateCaseToAccount och får anteckningar av
 * RecordEstateCaseNote. Det finns ingen rutt, inget API och inget
 * MCP-verktyg; den enda webbdelen är länken i mejlet som avbryter en anmälan
 * (App\Http\Controllers\EstateReportCancelController).
 *
 * **Referensen är `EC-` och åtta tecken i Crockfords base32**, samma form som
 * `privacy_request`. Inget löpnummer, eftersom det hade läckt volymen.
 *
 * **`account_id` och `user_id` är identifierare utan främmande nycklar**, som
 * i `privacy_request`: ärendet överlever den radering det kan beställa.
 *
 * **`death_document` och `authority_document` är beskrivningar, inte kopior.**
 * Ingen handling sparas, och det finns ingen kolumn för en fil
 * (ADR-0112 § 7).
 */
#[Fillable([
    'account_id',
    'user_id',
    'status',
    'requester_name',
    'requester_email',
    'jurisdiction',
    'death_document',
    'authority_document',
    'death_verified_at',
    'authority_verified_at',
    'objection_at',
    'received_at',
    'closed_at',
])]
#[RouteKey('ulid')]
class EstateCase extends Model
{
    /** @use HasFactory<EstateCaseFactory> */
    use HasFactory, HasUlid;

    /**
     * Ärendet är mottaget men ingenting är prövat. Läget OpenEstateCase
     * skapar.
     */
    public const STATUS_RECEIVED = 'received';

    /**
     * Handlingarna om dödsfallet är prövade (ADR-0112 § 7).
     */
    public const STATUS_DEATH_VERIFIED = 'death_verified';

    /**
     * Behörigheten att företräda boet är prövad (ADR-0112 § 7).
     */
    public const STATUS_AUTHORITY_VERIFIED = 'authority_verified';

    /**
     * Handläggaren väntar på kompletterande uppgifter från dödsboet.
     */
    public const STATUS_AWAITING_REQUESTER = 'awaiting_requester';

    /**
     * En företrädare har invänt. Inget verkställs medan invändningen gäller.
     */
    public const STATUS_DISPUTED = 'disputed';

    /**
     * Ärendet verkställs.
     */
    public const STATUS_IN_PROGRESS = 'in_progress';

    /**
     * Det dödsboet bad om är gjort.
     */
    public const STATUS_COMPLETED = 'completed';

    /**
     * Ärendet avslogs.
     */
    public const STATUS_REJECTED = 'rejected';

    /**
     * Ärendet avslutades utan att något verkställdes.
     */
    public const STATUS_CLOSED = 'closed';

    /**
     * Alla statusar — samma värden som CHECK-villkoret i migrationen.
     *
     * @var list<string>
     */
    public const STATUSES = [
        self::STATUS_RECEIVED,
        self::STATUS_DEATH_VERIFIED,
        self::STATUS_AUTHORITY_VERIFIED,
        self::STATUS_AWAITING_REQUESTER,
        self::STATUS_DISPUTED,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
        self::STATUS_REJECTED,
        self::STATUS_CLOSED,
    ];

    /**
     * Prefixet i referensen. Formatet står i [[Konton och åtkomst]]
     * § estate_case.
     */
    private const REFERENCE_PREFIX = 'EC-';

    /**
     * Crockfords base32 utan `I`, `L`, `O` och `U` — samma alfabet som
     * `privacy_request` och `voucher` använder.
     */
    private const REFERENCE_ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    private const REFERENCE_LENGTH = 8;

    /**
     * Tabellen heter `estate_case`, i singular som `privacy_request`.
     */
    protected $table = 'estate_case';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'death_verified_at' => 'datetime',
            'authority_verified_at' => 'datetime',
            'objection_at' => 'datetime',
            'received_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /**
     * En ny referens — `EC-` och åtta slumpade tecken. Unikheten prövas av
     * den som skriver raden, för den här metoden känner inte tabellen.
     *
     * `random_int` och aldrig `rand`/`mt_rand`: referensen är det dödsboet
     * får och handläggaren slår upp, och den ska inte gå att förutsäga.
     */
    public static function newReference(): string
    {
        $tecken = '';

        for ($i = 0; $i < self::REFERENCE_LENGTH; $i++) {
            $tecken .= self::REFERENCE_ALPHABET[random_int(0, strlen(self::REFERENCE_ALPHABET) - 1)];
        }

        return self::REFERENCE_PREFIX.$tecken;
    }

    /**
     * Ärendets händelser, i den ordning de skrevs.
     *
     * @return HasMany<EstateCaseEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(EstateCaseEvent::class);
    }

    /**
     * Kontot ärendet gäller, när kopplingen gjorts. Kolumnen saknar främmande
     * nyckel, så relationen kan peka på ett raderat konto — det är avsiktligt.
     *
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * Personen ärendet gäller. Samma avvägning som `account()`.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Pausar ett anmält dödsfall hårdraderingen av kontot? Den enda fråga de
     * hårdraderande jobben ställer, och den enda formuleringen av den — i
     * samma form som App\Models\LegalHold::covers().
     *
     * `reported` svarar ja; `confirmed` svarar också ja (kontot är då låst
     * och raderas först när ärendet stänger det, issue 586), och `NULL`
     * svarar nej. Frågan läser kontots kolumn och inte ärendet: statusen är
     * satt av `estate:link`, och ett ärende utan koppling pausar ingenting.
     */
    public static function pauses(Account $account): bool
    {
        return $account->deceased_status !== null;
    }
}
