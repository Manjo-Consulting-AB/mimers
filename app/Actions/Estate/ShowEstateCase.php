<?php

namespace App\Actions\Estate;

use App\Models\EstateCase;
use App\Models\EstateCaseEvent;
use Illuminate\Database\Eloquent\Collection;

/**
 * Läser ett dödsboärende och skriver att det lästes — se [[ADR-0112 Konto
 * efter dödsfall]] § 6.
 *
 * Läsningen skrivs som `viewed`, med handläggarens namn ur `--by`, före
 * ärendet lämnas ut. Det gör att en läsning går att följa på samma sätt som
 * `privacy:show` går att följa (ADR-0095 § 3).
 *
 * Tidsordningen sorteras på `created_at` och sedan `id`: tidsstämpeln har
 * sekundprecision, och två händelser skrivna i samma sekund ska ändå komma i
 * den ordning de skrevs.
 */
class ShowEstateCase
{
    public function __construct(
        private readonly RecordEstateCaseEvent $recordEvent,
    ) {}

    /**
     * @return array{case: EstateCase, events: Collection<int, EstateCaseEvent>}
     */
    public function handle(EstateCase $case, string $actor): array
    {
        $this->recordEvent->handle(
            case: $case,
            type: EstateCaseEvent::TYPE_VIEWED,
            actor: $actor,
        );

        return [
            'case' => $case,
            'events' => $case->events()
                ->orderBy('created_at')
                ->orderBy('id')
                ->get(),
        ];
    }
}
