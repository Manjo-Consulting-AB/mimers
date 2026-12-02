<?php

namespace App\Console\Commands\Estate;

use App\Actions\Estate\ListEstateCases;
use App\Models\EstateCase;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * `estate:list` — dödsboärendena med det äldsta först. Se [[ADR-0112 Konto
 * efter dödsfall]] § 6.
 *
 * **Listan visar aldrig namn, e-postadress eller anteckningar.** Den ska
 * kunna köras utan att något om dödsboet eller den avlidne hamnar på
 * skärmen; den som behöver läsa ärendet gör det med `estate:show`, och det är
 * läsningen som skrivs som en händelse. Listan skriver därför ingen händelse
 * — men `--by` krävs ändå, som på varje `estate:*`-kommando.
 *
 * `--all` tar med de avslutade ärendena, och `--status=` visar bara en status.
 *
 * Logiken bor i App\Actions\Estate\ListEstateCases.
 */
class EstateList extends Command
{
    protected $signature = 'estate:list
                            {--all : Ta med de avslutade ärendena}
                            {--status= : Visa bara ärenden med den statusen}
                            {--by= : Handläggarens namn}';

    protected $description = 'Visa dödsboärendena med det äldsta först.';

    public function handle(ListEstateCases $list): int
    {
        if ($this->text('by') === null) {
            $this->error('--by måste anges: handläggarens namn.');

            return self::FAILURE;
        }

        try {
            $ärenden = $list->handle(
                all: (bool) $this->option('all'),
                status: $this->text('status'),
            );
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($ärenden->isEmpty()) {
            $this->line('Inga ärenden.');

            return self::SUCCESS;
        }

        $this->table(
            ['Referens', 'Status', 'Mottaget', 'Stängt'],
            $ärenden->map(fn (EstateCase $ärende): array => [
                $ärende->reference,
                $ärende->status,
                $ärende->received_at->format('Y-m-d'),
                $ärende->closed_at?->format('Y-m-d') ?? '—',
            ])->all(),
        );

        return self::SUCCESS;
    }

    /**
     * Ett optionvärde som text, eller null när det inte angetts. Samma
     * hjälpare som privacy-kommandona använder.
     */
    private function text(string $name): ?string
    {
        $varde = $this->option($name);

        return is_string($varde) && $varde !== '' ? $varde : null;
    }
}
