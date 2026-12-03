<?php

namespace App\Console\Commands\Estate;

use App\Actions\Estate\RecordEstateObjection;
use App\Models\EstateCase;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;

/**
 * `estate:object` — registrera att en företrädare har invänt, se [[ADR-0112
 * Konto efter dödsfall]] § 7 och § 8. Issue 587.
 *
 * **Invändningen är `objection_at`.** Så länge den är satt stoppar den
 * export, ägarbyte och radering. Den skrivs här av personalen efter en
 * invändning på mejl eller telefon; självbetjäningslänken i
 * bekräftelsemejlet skriver bara en händelse som personalen läser.
 *
 * `--note` är frivillig och sparas på händelsen. Logiken bor i
 * App\Actions\Estate\RecordEstateObjection.
 */
class EstateObject extends Command
{
    protected $signature = 'estate:object
                            {reference : Ärendets referens, EC-XXXXXXXX}
                            {--note= : Varför företrädaren invänder}
                            {--by= : Handläggarens namn}';

    protected $description = 'Registrera en invändning mot att ärendet verkställs.';

    public function handle(RecordEstateObjection $object): int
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
            $case = $object->handle(
                case: $case,
                note: $this->text('note'),
                actor: $by,
            );
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (ModelNotFoundException) {
            $this->error('Ärendets konto finns inte längre.');

            return self::FAILURE;
        }

        $this->line("Referens: {$case->reference}");
        $this->line("Status: {$case->status}");
        $this->line('Invändning: '.$case->objection_at?->toIso8601String());

        return self::SUCCESS;
    }

    /**
     * Ett optionvärde som text, eller null när det inte angetts. Samma
     * hjälpare som de andra estate-kommandona använder.
     */
    private function text(string $name): ?string
    {
        $varde = $this->option($name);

        return is_string($varde) && $varde !== '' ? $varde : null;
    }
}
