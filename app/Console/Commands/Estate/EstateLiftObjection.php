<?php

namespace App\Console\Commands\Estate;

use App\Actions\Estate\LiftEstateObjection;
use App\Models\EstateCase;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;

/**
 * `estate:lift-objection` — häv en invändning, se [[ADR-0112 Konto efter
 * dödsfall]] § 7 och § 8. Issue 587.
 *
 * `objection_at` nollställs, och ärendet går tillbaka till det läge
 * prövningarna ger. Först då släpps export, ägarbyte och radering igen.
 * Hävningen skrivs som en `note` i ärendet, eftersom händelsetyperna inte har
 * ett eget slag för den.
 *
 * Logiken bor i App\Actions\Estate\LiftEstateObjection.
 */
class EstateLiftObjection extends Command
{
    protected $signature = 'estate:lift-objection
                            {reference : Ärendets referens, EC-XXXXXXXX}
                            {--by= : Handläggarens namn}';

    protected $description = 'Häv en invändning mot att ärendet verkställs.';

    public function handle(LiftEstateObjection $lift): int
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
            $case = $lift->handle(case: $case, actor: $by);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (ModelNotFoundException) {
            $this->error('Ärendets konto finns inte längre.');

            return self::FAILURE;
        }

        $this->line("Referens: {$case->reference}");
        $this->line("Status: {$case->status}");
        $this->line('Invändning: —');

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
