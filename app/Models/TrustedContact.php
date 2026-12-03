<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Database\Factories\TrustedContactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * En betrodd kontakt som en användare utsett, se [[Konton och åtkomst]]
 * § trusted_contact och [[ADR-0112 Konto efter dödsfall]] § 2 (issue 588).
 *
 * **Kontakten är ett konto, inte en adress.** Fram till accept är
 * `contact_user_id` NULL och raden bär bara adressen inbjudan gick till
 * (`email`) och SHA-256 av engångstokenet (`token_hash`). Vid accept sätts
 * `contact_user_id` och `accepted_at`, och de två inbjudningskolumnerna
 * nollas — klartexttokenet finns aldrig i databasen.
 *
 * **`revoked_at` är den enda raderingen.** En kontakt som användaren tagit
 * bort eller kontakten avböjt står kvar som historik. `NULL` betyder levande,
 * och bara levande rader räknas mot taket och mot transferregeln.
 *
 * `token_hash` är dold i serialiseringen: ingen kontroller returnerar en rad,
 * men ett skyddsnät ska finnas om någon gör det senare.
 *
 * Två frågor bor här därför att både actions och vyn ställer dem:
 * `isPending()` (inbjudan obesvarad) och `containersInScope()` (vilka
 * containrar kontakten faktiskt omfattar).
 */
#[Fillable([
    'account_id',
    'contact_user_id',
    'email',
    'token_hash',
    'scope',
    'permission',
    'wait_days',
    'accepted_at',
    'revoked_at',
])]
#[Hidden(['token_hash'])]
#[RouteKey('ulid')]
class TrustedContact extends Model
{
    /** @use HasFactory<TrustedContactFactory> */
    use HasFactory, HasUlid;

    /**
     * Tabellen heter `trusted_contact`, i singular liksom `account`, `user`
     * och `invitation`.
     */
    protected $table = 'trusted_contact';

    /** Omfånget är alla kontots containrar utom inboxen. */
    public const SCOPE_ALL = 'all';

    /** Omfånget är raderna i `trusted_contact_container`. */
    public const SCOPE_SELECTED = 'selected';

    /** Kontakten får ägarskapet när en begäran verkställs. */
    public const PERMISSION_TRANSFER = 'transfer';

    /** Kontakten får läsrätt när en begäran verkställs. */
    public const PERMISSION_READ = 'read';

    /**
     * Väntetiderna i dagar. Förvalet är 30, se kolumnens default.
     */
    public const WAIT_DAYS = [7, 14, 30, 60];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'wait_days' => 'integer',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * Kontot vars containrar kontakten gäller.
     *
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * Kontaktens person, när inbjudan accepterats. NULL medan den väntar.
     *
     * @return BelongsTo<User, $this>
     */
    public function contactUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'contact_user_id');
    }

    /**
     * Det valda omfånget när `scope` är `selected`.
     *
     * **Bara containrar som hör till kontaktens konto.** En pivotrad kan i
     * teorin peka på en container i ett annat konto; relationen filtrerar
     * bort en sådan rad i stället för att lita på att skrivningarna aldrig
     * gör fel. Filtret bär därför alla läsningar av `selected`-omfånget —
     * `containersInScope()`, säkerhetssidans båda listor och
     * inbjudningssidan — eftersom de går genom den här relationen.
     *
     * @return BelongsToMany<Container, $this>
     */
    public function containers(): BelongsToMany
    {
        return $this->belongsToMany(Container::class, 'trusted_contact_container')
            ->join('trusted_contact', 'trusted_contact.id', '=', 'trusted_contact_container.trusted_contact_id')
            ->whereColumn('container.account_id', 'trusted_contact.account_id')
            ->withTimestamps();
    }

    /**
     * Är inbjudan obesvarad? En accepterad rad har `accepted_at`, och en
     * återkallad har `revoked_at` — båda gör den inte pending.
     */
    public function isPending(): bool
    {
        return $this->accepted_at === null && $this->revoked_at === null;
    }

    /**
     * Kontaktens begäranden om åtkomst, se [[ADR-0112 Konto efter dödsfall]]
     * § 3 och [[Konton och åtkomst]] § trusted_contact_request (issue 589).
     *
     * Relationen bär hela historiken. Den som listar en kontakt filtrerar på
     * TrustedContactRequest::OPEN_STATUSES eller på `status = rejected` för
     * cooldownen.
     *
     * @return HasMany<TrustedContactRequest, $this>
     */
    public function requests(): HasMany
    {
        return $this->hasMany(TrustedContactRequest::class);
    }

    /**
     * Är raden levande? Bara levande rader räknas mot taket och mot
     * transferregeln, och bara de syns i listorna.
     */
    public function isLive(): bool
    {
        return $this->revoked_at === null;
    }

    /**
     * Containrarna kontakten omfattar, utan inboxen.
     *
     * **Inboxen kan aldrig ingå**, varken när omfånget är `selected` eller
     * `all` ([[ADR-0054 Inboxen]] § 2). `selected` läses ur pivottabellen,
     * `all` ur kontots containrar; båda filtreras på `inbox_user_id`.
     *
     * En mjukraderad container följer med `all`-frågan som en vanlig
     * Eloquent-fråga: den är borta ur listan men raden finns kvar, och en
     * container som gallras tas ur `selected` av den kaskaderande nyckeln.
     *
     * @return Collection<int, Container>
     */
    public function containersInScope(): Collection
    {
        if ($this->scope === self::SCOPE_ALL) {
            return Container::query()
                ->where('account_id', $this->account_id)
                ->whereNull('inbox_user_id')
                ->orderBy('name')
                ->get();
        }

        return $this->containers()
            ->whereNull('container.inbox_user_id')
            ->orderBy('container.name')
            ->get();
    }
}
