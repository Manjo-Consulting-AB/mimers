<?php

namespace App\Actions\Estate;

use App\Models\EstateCase;
use App\Models\EstateCaseEvent;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Häver en invändning — `estate:lift-objection`, se [[ADR-0112 Konto efter
 * dödsfall]] § 7 och § 8.
 *
 * `objection_at` nollställs, och statusen går tillbaka till det läge
 * prövningarna ger: `authority_verified` om behörigheten är prövad,
 * annars `death_verified` om dödsfallet är det, annars `received`. Det finns
 * ingen egen händelsetyp för en hävd invändning i `EstateCaseEvent::
 * EVENT_TYPES`, så hävningen skrivs som en `note` med förklaringen — den
 * append-only-loggen behåller både `objection` och hävningen.
 */
class LiftEstateObjection
{
    /**
     * Förklaringen på händelsen. Slaget är `note`; se klassdocblocket.
     */
    private const NOTE = 'Invändningen hävd.';

    public function __construct(
        private readonly RecordEstateCaseEvent $recordEvent,
    ) {}

    /**
     * @param  string  $actor  Handläggarens namn ur `--by`.
     *
     * @throws InvalidArgumentException när ärendet inte är kopplat till ett
     *                                  konto, är stängt eller ingen invändning
     *                                  är öppen; ingenting har då skrivits.
     * @throws ModelNotFoundException när
     *                                ärendets konto inte finns; ingenting har då
     *                                skrivits.
     */
    public function handle(EstateCase $case, string $actor): EstateCase
    {
        return DB::transaction(function () use ($case, $actor): EstateCase {
            $lockedCase = EstateCase::query()->whereKey($case->getKey())->lockForUpdate()->firstOrFail();

            EstateRequirements::requireAccount($lockedCase);
            EstateRequirements::requireOpen($lockedCase);

            if ($lockedCase->objection_at === null) {
                throw new InvalidArgumentException('Ingen öppen invändning att häva.');
            }

            $lockedCase->objection_at = null;
            $lockedCase->status = self::statusAfterLift($lockedCase);
            $lockedCase->save();

            $this->recordEvent->handle(
                case: $lockedCase,
                type: EstateCaseEvent::TYPE_NOTE,
                actor: $actor,
                note: self::NOTE,
            );

            return $lockedCase;
        });
    }

    /**
     * Läget prövningarna ger, i trappans ordning.
     */
    private static function statusAfterLift(EstateCase $case): string
    {
        if ($case->authority_verified_at !== null) {
            return EstateCase::STATUS_AUTHORITY_VERIFIED;
        }

        if ($case->death_verified_at !== null) {
            return EstateCase::STATUS_DEATH_VERIFIED;
        }

        return EstateCase::STATUS_RECEIVED;
    }
}
