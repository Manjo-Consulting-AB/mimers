<?php

namespace App\Actions\Estate;

use App\Models\EstateCase;
use App\Models\EstateCaseEvent;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Prövar behörigheten att företräda boet och sparar beskrivningen av
 * handlingen — `estate:verify-authority`, se [[ADR-0112 Konto efter
 * dödsfall]] § 7 och [[Konton och åtkomst]] § estate_case.
 *
 * **Bara beskrivningen sparas.** `authority_document` är handlingens typ,
 * utfärdare och datum; ingen kopia av handlingen sparas, och det finns ingen
 * kolumn för en fil. `jurisdiction` är landet vars handlingar prövas (ISO
 * 3166-1 alpha-2) och sätts när det anges.
 *
 * **Dödsfallet måste vara prövat först.** Trappan i § 7 börjar med
 * handlingen om dödsfallet; att pröva behörigheten innan den finns vore att
 * hoppa över ett steg som `estate:confirm-death` redan har tagit.
 *
 * Ärendet får status `authority_verified` och en `authority_verified`-händelse
 * skrivs i samma transaktion. En öppen invändning ändrar inte det: ärendet
 * står kvar som `disputed` medan invändningen gäller, och behörigheten sparas
 * ändå som underlag för prövningen. Ett stängt ärende nekas.
 */
class VerifyAuthority
{
    private const DOCUMENT_MAX_LENGTH = 255;

    /**
     * Händelsen i ärendet. `EstateCaseEvent::EVENT_TYPES` räknar redan upp
     * slaget; någon konstant finns ännu inte för det.
     */
    private const EVENT_TYPE = 'authority_verified';

    public function __construct(
        private readonly RecordEstateCaseEvent $recordEvent,
    ) {}

    /**
     * @param  string  $document  Typ, utfärdare och datum för handlingen om
     *                            behörigheten. En kopia sparas aldrig.
     * @param  string|null  $jurisdiction  ISO 3166-1 alpha-2, när det anges.
     * @param  string  $actor  Handläggarens namn ur `--by`.
     *
     * @throws InvalidArgumentException när dokumentet saknas, är för långt,
     *                                  landet är fel format, ärendet inte är
     *                                  kopplat, är stängt eller dödsfallet
     *                                  inte är prövat; ingenting har då
     *                                  skrivits.
     */
    public function handle(
        EstateCase $case,
        string $document,
        ?string $jurisdiction,
        string $actor,
    ): EstateCase {
        $document = trim($document);

        if ($document === '') {
            throw new InvalidArgumentException('Ange --document: beskrivningen av handlingen om behörigheten.');
        }

        if (mb_strlen($document) > self::DOCUMENT_MAX_LENGTH) {
            throw new InvalidArgumentException('--document får vara högst '.self::DOCUMENT_MAX_LENGTH.' tecken.');
        }

        if ($jurisdiction !== null) {
            $jurisdiction = strtoupper(trim($jurisdiction));

            if (preg_match('/^[A-Z]{2}$/', $jurisdiction) !== 1) {
                throw new InvalidArgumentException('--jurisdiction måste vara en ISO 3166-1 alpha-2-kod.');
            }
        }

        return DB::transaction(function () use ($case, $document, $jurisdiction, $actor): EstateCase {
            $lockedCase = EstateCase::query()->whereKey($case->getKey())->lockForUpdate()->firstOrFail();

            EstateRequirements::requireAccount($lockedCase);
            EstateRequirements::requireOpen($lockedCase);
            EstateRequirements::requireDeathVerified($lockedCase);

            $lockedCase->authority_document = $document;
            $lockedCase->authority_verified_at = now();

            // En invändning gäller fortfarande: behörigheten sparas, men
            // statusen stannar i `disputed` tills den hävs.
            $lockedCase->status = $lockedCase->objection_at === null
                ? EstateCase::STATUS_AUTHORITY_VERIFIED
                : EstateCase::STATUS_DISPUTED;

            if ($jurisdiction !== null) {
                $lockedCase->jurisdiction = $jurisdiction;
            }

            $lockedCase->save();

            $this->recordEvent->handle(
                case: $lockedCase,
                type: self::EVENT_TYPE,
                actor: $actor,
                meta: ['jurisdiction' => $lockedCase->jurisdiction],
            );

            return $lockedCase;
        });
    }
}
