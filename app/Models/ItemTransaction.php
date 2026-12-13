<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Database\Factories\ItemTransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * En kostnadsrad på ett item — vad en sak har kostat, se
 * [[Items och organisation]] § item_transaction, [[ADR-0016 Kostnadsregistrering]]
 * och issue 45a.
 *
 * `amount` är medvetet UTESLUTEN ur `#[Fillable]` (§ Beslut 3): det som
 * kommer in är en STRÄNG i huvudenhet ("1200,50"), det som lagras är ett
 * heltal i minsta enhet (120050), och de två får aldrig råka bli samma
 * tilldelning. Kontrollern sätter `amount` explicit med resultatet från
 * App\Support\Transaction\MinorUnits::parse().
 *
 * `container_id`, `item_id` och `created_by_*` är också utanför
 * `#[Fillable]` — de sätts explicit av kontrollern (itemets container och
 * den inloggade användaren), aldrig ur kroppen (§ Beslut 2). Ett item byter
 * aldrig container (issue 21 § Beslut 3), så `container_id` kan
 * denormaliseras från itemet vid sparning.
 *
 * Tabellen heter `item_transaction`, inte Eloquents standardplural `cost_entries`.
 *
 * `description` är NULL-bar sedan issue 605 ([[ADR-0114 Format för tal och
 * datum]] § 8): en transaktion får sakna beskrivning. `incurred_on` är kvar
 * NOT NULL — saknas datumet sätter App\Actions\Transaction\
 * CreateItemTransaction dagens datum i användarens tidszon.
 */
#[Fillable(['kind', 'quantity', 'incurred_on', 'currency', 'description', 'counterparty'])]
#[RouteKey('ulid')]
class ItemTransaction extends Model
{
    /** @use HasFactory<ItemTransactionFactory> */
    use HasFactory, HasUlid, SoftDeletes;

    /**
     * Tabellen heter `item_transaction`, inte Eloquents standardplural `cost_entries`.
     */
    protected $table = 'item_transaction';

    /** Riktningen: en utgift (förvalet) eller en intäkt, ADR-0102. */
    public const KIND_EXPENSE = 'expense';

    public const KIND_INCOME = 'income';

    /**
     * Get the attributes that should be cast.
     *
     * `incurred_on` är en DATE-kolumn, castad till datum och serialiserad med
     * `toDateString()` ("2026-04-12") — aldrig `toIso8601String()`, en
     * kostnads dag har ingen tidszon (§ Beslut 13). `amount` är redan
     * heltalet i minsta enhet och castas inte.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'incurred_on' => 'date',
            'quantity' => 'decimal:6',
        ];
    }

    /**
     * Bara utgifter (ADR-0102). Samma form som ContainerAccess::scopeValid().
     *
     * @param  Builder<ItemTransaction>  $query
     * @return Builder<ItemTransaction>
     */
    public function scopeExpenses(Builder $query): Builder
    {
        return $query->where($query->getModel()->getTable().'.kind', self::KIND_EXPENSE);
    }

    /**
     * Bara intäkter (ADR-0102).
     *
     * @param  Builder<ItemTransaction>  $query
     * @return Builder<ItemTransaction>
     */
    public function scopeIncomes(Builder $query): Builder
    {
        return $query->where($query->getModel()->getTable().'.kind', self::KIND_INCOME);
    }

    /**
     * Itemet kostnaden gäller — exakt ett, sätts alltid via
     * App\Models\Item::costs() (eller direkt på item_id) och byter aldrig
     * item.
     *
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * Kontot posten tillskrivs — varvet, inte den anställde, samma regel som
     * Item::createdByAccount(). Läses av ItemTransactionResource som
     * `created_by_account`; `created_by_user` exponeras aldrig.
     *
     * @return BelongsTo<Account, $this>
     */
    public function createdByAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'created_by_account_id');
    }

    /**
     * Bilagorna transaktionen är kopplad till, över
     * `item_transaction_attachment` (issue 570 · [[ADR-0109 Bilagor på
     * transaktioner]] § Riktning 1). En bilaga måste höra till samma item och
     * vara levande; regeln prövas när kopplingen skrivs, i
     * App\Actions\Transaction\SyncTransactionAttachments.
     *
     * Attachment bär SoftDeletes, så relationens fråga filtrerar bort en
     * bilaga i papperskorgen — kopplingen syns bara när båda ändarna lever
     * (Riktning 5). Det är inget eget villkor här; det följer av modellen.
     *
     * @return BelongsToMany<Attachment, $this>
     */
    public function attachments(): BelongsToMany
    {
        return $this->belongsToMany(Attachment::class, 'item_transaction_attachment')
            ->withPivot('created_at');
    }

    /**
     * Containerns taggar på transaktionen, över `item_transaction_tag`
     * ([[ADR-0124 Taggar på transaktioner]] § 1). Tag bär SoftDeletes, så en
     * tagg i papperskorgen filtreras bort av relationen (§ 3).
     *
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'item_transaction_tag')
            ->withPivot('created_at');
    }
}
