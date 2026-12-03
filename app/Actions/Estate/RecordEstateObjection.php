<?php

namespace App\Actions\Estate;

use App\Models\EstateCase;
use App\Models\EstateCaseEvent;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * En företrädare har invänt — `estate:object`, se [[ADR-0112 Konto efter
 * dödsfall]] § 7 och § 8 och [[Konton och åtkomst]] § estate_case.
 *
 * **Invändningen är `objection_at`.** Så länge den är satt stoppar den
 * export, ägarbyte och radering, och den hävs bara av `estate:lift-objection`.
 * Den självbetjäningslänk som mejlet vid bekräftelsen bär skriver bara en
 * `objection`-händelse — personalen läser den och avgör saken här.
 *
 * Tidsstämpeln sätts första gången och flyttas inte av en omkörning: när
 * invändningen började gälla är det som avgör om en åtgärd hann före.
 * Händelsen skrivs varje gång, så en omkörning syns i loggen.
 */
class RecordEstateObjection
{
    /**
     * Händelsen i ärendet. `EstateCaseEvent::EVENT_TYPES` räknar redan upp
     * slaget; någon konstant finns ännu inte för det.
     */
    private const EVENT_TYPE = 'objection';

    public function __construct(
        private readonly RecordEstateCaseEvent $recordEvent,
    ) {}

    /**
     * @param  string|null  $note  Varför företrädaren invänder, när det anges.
     * @param  string  $actor  Handläggarens namn ur `--by`.
     *
     * @throws InvalidArgumentException när ärendet inte är kopplat till ett
     *                                  konto eller är stängt; ingenting har då
     *                                  skrivits.
     * @throws ModelNotFoundException när
     *                                ärendets konto inte finns; ingenting har då
     *                                skrivits.
     */
    public function handle(EstateCase $case, ?string $note, string $actor): EstateCase
    {
        return DB::transaction(function () use ($case, $note, $actor): EstateCase {
            $lockedCase = EstateCase::query()->whereKey($case->getKey())->lockForUpdate()->firstOrFail();

            EstateRequirements::requireAccount($lockedCase);
            EstateRequirements::requireOpen($lockedCase);

            $lockedCase->objection_at ??= now();
            $lockedCase->status = EstateCase::STATUS_DISPUTED;
            $lockedCase->save();

            $this->recordEvent->handle(
                case: $lockedCase,
                type: self::EVENT_TYPE,
                actor: $actor,
                note: $note,
            );

            return $lockedCase;
        });
    }
}
