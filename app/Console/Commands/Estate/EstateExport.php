<?php

namespace App\Console\Commands\Estate;

use App\Actions\Estate\RequestEstateExport;
use App\Models\EstateCase;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;
use RuntimeException;

/**
 * `estate:export` — beställ kontoexporten och mejla länken till dödsboet,
 * se [[ADR-0112 Konto efter dödsfall]] § 8 och [[ADR-0098 Kontoexporten]].
 * Issue 587.
 *
 * **Länken går till `requester_email`**, aldrig till kontots adress.
 * Exporten byggs av samma kod som personens egen kontoexport, och
 * behörigheten att företräda boet måste vara prövad. En öppen invändning
 * stoppar beställningen.
 *
 * Logiken bor i App\Actions\Estate\RequestEstateExport.
 */
class EstateExport extends Command
{
    protected $signature = 'estate:export
                            {reference : Ärendets referens, EC-XXXXXXXX}
                            {--by= : Handläggarens namn}';

    protected $description = 'Beställ en kontoexport åt dödsboet och mejla länken till ärendets adress.';

    public function handle(RequestEstateExport $export): int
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
            $bestalld = $export->handle(case: $case, actor: $by);
        } catch (ModelNotFoundException) {
            $this->error('Ärendets konto finns inte längre.');

            return self::FAILURE;
        } catch (InvalidArgumentException|RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $case->refresh();

        $this->line("Referens: {$case->reference}");
        $this->line("Status: {$case->status}");
        $this->line("Export: {$bestalld->ulid}");
        $this->line("Skickad till: {$case->requester_email}");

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
