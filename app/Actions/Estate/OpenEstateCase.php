<?php

namespace App\Actions\Estate;

use App\Models\EstateCase;
use App\Models\EstateCaseEvent;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Öppnar ett dödsboärende — se [[ADR-0112 Konto efter dödsfall]] § 6 och
 * [[Konton och åtkomst]] § estate_case.
 *
 * **Intaget är per mejl.** Bara namnet och adressen till den som skriver
 * krävs; kopplingen till kontot görs först med `estate:link`, när
 * handläggaren har identifierat det. Actionen läser därför inget ur
 * konsolen: allt den behöver kommer som argument.
 *
 * **Referensen är `EC-` och åtta slumpade tecken.** Den prövas mot tabellen
 * innan raden skrivs; det unika indexet är det sista skyddet. Ärendet och
 * dess `opened`-händelse skrivs i EN transaktion — ett ärende utan spår av
 * att det öppnats vore värre än inget.
 *
 * `jurisdiction` är landet vars handlingar prövas (ISO 3166-1 alpha-2), och
 * är frivilligt: det kan dröja till dess att handlingarna kommer in.
 */
class OpenEstateCase
{
    public function __construct(
        private readonly RecordEstateCaseEvent $recordEvent,
    ) {}

    /**
     * @param  string  $requesterName  Den som skriver till oss.
     * @param  string  $requesterEmail  Dit svaret går; aldrig den avlidnes adress.
     * @param  string  $actor  Handläggarens namn, sparas på händelsen.
     * @param  string|null  $jurisdiction  ISO 3166-1 alpha-2, när det är känt.
     *
     * @throws InvalidArgumentException när namn, adress eller land är ogiltigt;
     *                                  ingenting har då skrivits.
     */
    public function handle(
        string $requesterName,
        string $requesterEmail,
        string $actor,
        ?string $jurisdiction = null,
    ): EstateCase {
        $requesterName = trim($requesterName);
        $requesterEmail = trim($requesterEmail);

        if ($requesterName === '') {
            throw new InvalidArgumentException('Namnet får inte vara tomt.');
        }

        if ($requesterEmail === '' || filter_var($requesterEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('E-postadressen måste vara en giltig adress.');
        }

        if ($jurisdiction !== null) {
            $jurisdiction = strtoupper(trim($jurisdiction));

            if (preg_match('/^[A-Z]{2}$/', $jurisdiction) !== 1) {
                throw new InvalidArgumentException('Landet måste vara en ISO 3166-1 alpha-2-kod.');
            }
        }

        return DB::transaction(function () use (
            $requesterName,
            $requesterEmail,
            $actor,
            $jurisdiction,
        ): EstateCase {
            $case = new EstateCase;
            $case->reference = $this->newReference();
            $case->status = EstateCase::STATUS_RECEIVED;
            $case->requester_name = $requesterName;
            $case->requester_email = $requesterEmail;
            $case->jurisdiction = $jurisdiction;
            $case->received_at = now();
            $case->save();

            $this->recordEvent->handle(
                case: $case,
                type: EstateCaseEvent::TYPE_OPENED,
                actor: $actor,
            );

            return $case;
        });
    }

    /**
     * En referens som inte redan finns i tabellen. Formen och alfabetet bor
     * på modellen; unikhetsfrågan hör hit, för det är här raden skrivs.
     */
    private function newReference(): string
    {
        do {
            $reference = EstateCase::newReference();
        } while (EstateCase::query()->where('reference', $reference)->exists());

        return $reference;
    }
}
