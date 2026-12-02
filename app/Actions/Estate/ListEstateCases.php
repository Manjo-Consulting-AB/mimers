<?php

namespace App\Actions\Estate;

use App\Models\EstateCase;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

/**
 * Listan över dödsboärenden — se [[ADR-0112 Konto efter dödsfall]] § 6.
 *
 * **Listan visar aldrig namn, e-postadress eller fritext.** Den ska kunna
 * köras utan att något om dödsboet eller den avlidne hamnar på skärmen; den
 * som behöver läsa ärendet gör det med `estate:show`, och det är läsningen
 * som skrivs som en händelse. Listan skriver därför ingen händelse.
 *
 * `--all` tar med de avslutade ärendena, och `--status=` visar bara en
 * status — också en avslutad sådan, utan att `--all` behövs.
 */
class ListEstateCases
{
    /**
     * @return Collection<int, EstateCase>
     *
     * @throws InvalidArgumentException när statusen är okänd.
     */
    public function handle(bool $all = false, ?string $status = null): Collection
    {
        $query = EstateCase::query();

        if ($status !== null) {
            if (! in_array($status, EstateCase::STATUSES, true)) {
                throw new InvalidArgumentException("Okänd status: {$status}.");
            }

            // En uttrycklig status går före --all: den som frågar efter
            // `closed` vill se dem, oavsett om de räknas som avslutade.
            $query->where('status', $status);
        } elseif (! $all) {
            $query->whereNull('closed_at');
        }

        return $query
            ->orderBy('received_at')
            ->orderBy('id')
            ->get();
    }
}
