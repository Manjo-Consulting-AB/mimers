<?php

namespace App\Console\Commands\Estate;

use App\Actions\Estate\CloseEstateCase;
use App\Models\EstateCase;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;

/**
 * `estate:close` — stäng ärendet och verkställ taket, se [[ADR-0112 Konto
 * efter dödsfall]] § 9. Issue 587.
 *
 * **Stängningen är taket.** Är dödsfallet bekräftat raderas det som är kvar
 * av kontot med App\Actions\Account\DeleteAccount, precis som när
 * sexmånaderstaket slår till; är det bara anmält släpps pausen. En öppen
 * invändning eller en rättslig spärr stoppar stängningen, eftersom den
 * skulle verkställa raderingen.
 *
 * Logiken bor i App\Actions\Estate\CloseEstateCase.
 */
class EstateClose extends Command
{
    protected $signature = 'estate:close
                            {reference : Ärendets referens, EC-XXXXXXXX}
                            {--by= : Handläggarens namn}';

    protected $description = 'Stäng dödsboärendet och radera det som är kvar av kontot.';

    public function handle(CloseEstateCase $close): int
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
            $case = $close->handle(case: $case, actor: $by);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (ModelNotFoundException) {
            $this->error('Ärendets konto finns inte längre.');

            return self::FAILURE;
        }

        $this->line("Referens: {$case->reference}");
        $this->line("Status: {$case->status}");
        $this->line('Stängt: '.$case->closed_at?->toIso8601String());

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
