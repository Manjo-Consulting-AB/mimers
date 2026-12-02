<?php

namespace App\Actions\Estate;

use App\Models\EstateCase;
use App\Models\EstateCaseEvent;
use InvalidArgumentException;

/**
 * Den enda vägen IN i estate_case_event — se [[ADR-0112 Konto efter
 * dödsfall]] § 6 och [[Konton och åtkomst]] § estate_case_event. Varje
 * händelse på ett ärende skrivs här: `opened` från OpenEstateCase, `viewed`
 * från ShowEstateCase, `note` från RecordEstateCaseNote, `reverted` från
 * RevertDeceasedReport, och senare issuers verifieringar och åtgärder.
 *
 * **Ingen egen transaktion**, av samma skäl som
 * App\Actions\Privacy\RecordPrivacyEvent: en nästlad transaktion ser ut att
 * skydda något den inte skyddar. Anroparen äger transaktionen.
 *
 * Slaget prövas mot EstateCaseEvent::EVENT_TYPES även om kolumnen har ett
 * CHECK-villkor: villkoret läggs bara på mysql, och en felstavad sträng ska
 * bli ett fel i testsviten i stället för en tyst rad.
 */
class RecordEstateCaseEvent
{
    /**
     * Skriv en händelse. `$actor` är handläggarens namn ur `--by` (eller
     * `self-service` när användaren själv avbryter anmälan), och `$meta` är
     * det som hör till slaget — aldrig en kopia av en handling.
     *
     * @param  array<string, mixed>  $meta
     */
    public function handle(
        EstateCase $case,
        string $type,
        string $actor,
        ?string $note = null,
        array $meta = [],
    ): EstateCaseEvent {
        if (! in_array($type, EstateCaseEvent::EVENT_TYPES, true)) {
            throw new InvalidArgumentException("Okänd händelsetyp: {$type}.");
        }

        $event = new EstateCaseEvent;
        $event->estate_case_id = $case->getKey();
        $event->type = $type;
        $event->by = $actor;
        $event->note = $note;
        $event->meta = $meta;
        $event->save();

        return $event;
    }
}
