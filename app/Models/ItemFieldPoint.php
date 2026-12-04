<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ett värde i en serie: en rad per item, fält och tidpunkt, se
 * [[ADR-0115 Seriefält]] § 5 och [[Items och organisation]] § item_field_point.
 *
 * **Tidpunkten är ordningen.** `recorded_at` är värdets tidpunkt i UTC med
 * sekunder, och serien läses alltid i den ordningen — aldrig efter `id` eller
 * `created_at`. Det senaste värdet är det med den senaste tidpunkten, inte det
 * som skrevs sist (§ 4).
 *
 * **Värdet är alltid ett decimaltal**, som `item_field_value.value_number` —
 * aldrig ett flyttal. Rubriken bär enheten (§ 1).
 *
 * **Ingen papperskorg och ingen `deleted_at`.** Ett borttaget värde är borta,
 * och händelseloggen bär tidpunkten och värdet (§ 8).
 *
 * `billed_account_id` är itemets betalare, samma regel som för
 * `item_field_value` ([[ADR-0081 All lagrad data räknas mot kvoten]] § 3).
 */
#[Fillable(['recorded_at', 'value', 'note'])]
class ItemFieldPoint extends Model
{
    use HasUlid;

    /**
     * Tabellen heter `item_field_point`, inte Eloquents standardplural.
     */
    protected $table = 'item_field_point';

    /**
     * `recorded_at` läses som en tidpunkt och `value` som en decimal med sex
     * värdesiffror — aldrig som ett flyttal.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'recorded_at' => 'datetime',
            'value' => 'decimal:6',
        ];
    }

    /**
     * Itemet värdet hör till.
     *
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * Fältdefinitionen värdet är skrivet i.
     *
     * @return BelongsTo<ItemField, $this>
     */
    public function field(): BelongsTo
    {
        return $this->belongsTo(ItemField::class, 'item_field_id');
    }

    /**
     * Värdets utåtriktade form: tidpunkten i UTC med sekunder och talet som
     * decimalsträng, samma form som API:t, exporten och `ItemResource` ger
     * ([[ADR-0115 Seriefält]] § 9 och 10).
     *
     * @return array{at: string, value: string}
     */
    public function apiValue(): array
    {
        return [
            'at' => $this->recorded_at->utc()->format('Y-m-d\TH:i:s\Z'),
            'value' => $this->value,
        ];
    }
}
