<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * En händelse på ett dödsboärende — se [[ADR-0112 Konto efter dödsfall]]
 * § 6 och [[Konton och åtkomst]] § estate_case_event.
 *
 * **Append-only och den enda vägen in är
 * App\Actions\Estate\RecordEstateCaseEvent.** Allt är därför UTESLUTET ur
 * `#[Fillable]` och sätts explicit av actionen — samma resonemang som
 * App\Models\PrivacyRequestEvent. Ingen `updated_at` och ingen `deleted_at`:
 * en händelse som kan ändras är inget bevis, och raden försvinner bara med
 * sitt ärende.
 *
 * Ingen `ulid`: ingen rutt, ingen resurs och ingen vy identifierar en
 * händelse. `by` är handläggarens namn ur kommandots `--by`; `note` är
 * fritext och `meta` är det som hör till slaget.
 */
#[Fillable([])]
class EstateCaseEvent extends Model
{
    /**
     * Ärendet skapades. Skrivs av OpenEstateCase, i samma transaktion som
     * raden i estate_case.
     */
    public const TYPE_OPENED = 'opened';

    /**
     * Ärendet lästes. Skrivs av ShowEstateCase.
     */
    public const TYPE_VIEWED = 'viewed';

    /**
     * En fri anteckning. Skrivs av RecordEstateCaseNote.
     */
    public const TYPE_NOTE = 'note';

    /**
     * Anmälan om dödsfall avbröts av användaren via länken i mejlet. Skrivs
     * av RevertDeceasedReport.
     */
    public const TYPE_REVERTED = 'reverted';

    /**
     * Alla slag en händelse kan ha — samma värden som CHECK-villkoret i
     * migrationen. Listan är fullständig redan nu eftersom tabellen skapades
     * för hela ärendet; senare issuers skriver `death_verified`,
     * `authority_verified`, `objection`, `exported`, `transferred`, `deleted`
     * och `closed`.
     *
     * @var list<string>
     */
    public const EVENT_TYPES = [
        self::TYPE_OPENED,
        self::TYPE_VIEWED,
        'death_verified',
        'authority_verified',
        'objection',
        'exported',
        'transferred',
        'deleted',
        self::TYPE_REVERTED,
        self::TYPE_NOTE,
        'closed',
    ];

    /**
     * Tabellen heter `estate_case_event`, i singular.
     */
    protected $table = 'estate_case_event';

    /**
     * Händelsen har ingen `updated_at` — se klassdocblocket.
     */
    public const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Ärendet händelsen hör till.
     *
     * @return BelongsTo<EstateCase, $this>
     */
    public function estateCase(): BelongsTo
    {
        return $this->belongsTo(EstateCase::class);
    }
}
