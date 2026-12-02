<?php

namespace App\Console\Commands\Estate;

use App\Actions\Estate\RecordEstateCaseNote;
use App\Models\EstateCase;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * `estate:note` — skriv en fri anteckning på dödsboärendet. Se [[ADR-0112
 * Konto efter dödsfall]] § 6.
 *
 * Anteckningen är händelsen `note` och ändrar inte ärendets status.
 * `estate:list` visar den aldrig; den läses med `estate:show`.
 *
 * Logiken bor i App\Actions\Estate\RecordEstateCaseNote.
 */
class EstateNote extends Command
{
    protected $signature = 'estate:note
                            {reference : Ärendets referens, EC-XXXXXXXX}
                            {text : Anteckningen, fritext}
                            {--by= : Handläggarens namn}';

    protected $description = 'Skriv en anteckning på ett dödsboärende.';

    public function handle(RecordEstateCaseNote $note): int
    {
        $by = $this->text('by');

        if ($by === null) {
            $this->error('--by måste anges: handläggarens namn.');

            return self::FAILURE;
        }

        $reference = (string) $this->argument('reference');

        $case = EstateCase::query()->where('reference', $reference)->first();

        if ($case === null) {
            $this->error("Inget ärende med referensen {$reference}.");

            return self::FAILURE;
        }

        try {
            $note->handle(
                case: $case,
                text: (string) $this->argument('text'),
                actor: $by,
            );
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->line("Referens: {$case->reference}");
        $this->line('Anteckning: sparad.');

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
