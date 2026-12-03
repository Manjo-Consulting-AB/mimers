<?php

namespace App\Console\Commands\Estate;

use App\Actions\Estate\VerifyAuthority;
use App\Models\EstateCase;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;

/**
 * `estate:verify-authority` — pröva behörigheten att företräda boet, se
 * [[ADR-0112 Konto efter dödsfall]] § 7 och [[Konton och åtkomst]]
 * § estate_case. Issue 587.
 *
 * **Både `--document` och ett prövat dödsfall krävs.** Beskrivningen av
 * handlingen sparas i `estate_case.authority_document`; ingen kopia sparas.
 * `--jurisdiction` är frivilligt och sparas som ISO 3166-1 alpha-2.
 *
 * Logiken — statusen, tidsstämpeln och `authority_verified`-händelsen — bor i
 * App\Actions\Estate\VerifyAuthority.
 */
class EstateVerifyAuthority extends Command
{
    protected $signature = 'estate:verify-authority
                            {reference : Ärendets referens, EC-XXXXXXXX}
                            {--document= : Typ, utfärdare och datum för handlingen om behörigheten}
                            {--jurisdiction= : Landet vars handlingar prövas, ISO 3166-1 alpha-2}
                            {--by= : Handläggarens namn}';

    protected $description = 'Pröva behörigheten att företräda dödsboet.';

    public function handle(VerifyAuthority $verify): int
    {
        $by = $this->text('by');

        if ($by === null) {
            $this->error('--by måste anges: handläggarens namn.');

            return self::FAILURE;
        }

        $document = $this->text('document');

        if ($document === null) {
            $this->error('--document måste anges: beskrivningen av handlingen om behörigheten.');

            return self::FAILURE;
        }

        $reference = (string) $this->argument('reference');

        $case = EstateCase::query()->where('reference', $reference)->first();

        if ($case === null) {
            $this->error("Inget ärende med referensen {$reference}.");

            return self::FAILURE;
        }

        try {
            $case = $verify->handle(
                case: $case,
                document: $document,
                jurisdiction: $this->text('jurisdiction'),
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
        $this->line('Behörighet: '.$case->authority_verified_at?->toIso8601String());
        $this->line('Land: '.($case->jurisdiction ?? '—'));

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
