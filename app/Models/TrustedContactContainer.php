<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Det valda omfånget för en betrodd kontakt, se [[Konton och åtkomst]]
 * § trusted_contact_container och [[ADR-0112 Konto efter dödsfall]] § 2.
 *
 * Ingen `ulid`: raden nås bara genom sin kontakt, aldrig som en resurs.
 * Raderas kontakten eller containern försvinner raden med den — båda
 * nycklarna är `ON DELETE CASCADE`, till skillnad från de flesta andra
 * tabeller i systemet.
 */
#[Fillable(['trusted_contact_id', 'container_id'])]
class TrustedContactContainer extends Model
{
    /**
     * Tabellen heter `trusted_contact_container`.
     */
    protected $table = 'trusted_contact_container';

    /**
     * @return BelongsTo<TrustedContact, $this>
     */
    public function trustedContact(): BelongsTo
    {
        return $this->belongsTo(TrustedContact::class);
    }

    /**
     * @return BelongsTo<Container, $this>
     */
    public function container(): BelongsTo
    {
        return $this->belongsTo(Container::class);
    }
}
