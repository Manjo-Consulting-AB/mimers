<?php

namespace App\Actions\Estate;

use App\Models\EstateCase;
use App\Models\EstateCaseEvent;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Skriver en fri anteckning på dödsboärendet — se [[ADR-0112 Konto efter
 * dödsfall]] § 6 och [[Konton och åtkomst]] § estate_case_event.
 *
 * Anteckningen ligger i händelsens `note` och `meta` är tom, så att en
 * sökning på ärendets fält aldrig får träff på fritext. Den ändrar inte
 * ärendets status: anteckningen är en minnesanteckning, inte ett steg i
 * handläggningen.
 */
class RecordEstateCaseNote
{
    public function __construct(
        private readonly RecordEstateCaseEvent $recordEvent,
    ) {}

    /**
     * @param  string  $text  Anteckningen, fritext.
     * @param  string  $actor  Handläggarens namn ur `--by`.
     *
     * @throws InvalidArgumentException när texten är tom; ingenting har då
     *                                  skrivits.
     */
    public function handle(
        EstateCase $case,
        string $text,
        string $actor,
    ): EstateCaseEvent {
        $text = trim($text);

        if ($text === '') {
            throw new InvalidArgumentException('Anteckningen får inte vara tom.');
        }

        return DB::transaction(fn (): EstateCaseEvent => $this->recordEvent->handle(
            case: $case,
            type: EstateCaseEvent::TYPE_NOTE,
            actor: $actor,
            note: $text,
        ));
    }
}
