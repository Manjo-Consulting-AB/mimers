<?php

namespace App\Console\Commands\Estate;

use App\Actions\Estate\RevertDeceasedConfirmation;
use App\Models\Account;
use App\Models\EstateCase;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;

/**
 * `estate:revert` — häv ett bekräftat dödsfall, se [[ADR-0112 Konto efter
 * dödsfall]] § 9 och [[Konton och åtkomst]] § Konto efter dödsfall.
 * Issue 586.
 *
 * Kontot öppnas igen och `account.deceased_revoked` skrivs i säkerhetsloggen.
 * Ingenting har raderats, men det som återkallades vid bekräftelsen förblir
 * återkallat. Logiken bor i App\Actions\Estate\RevertDeceasedConfirmation.
 */
class EstateRevert extends Command
{
    protected $signature = 'estate:revert
                            {reference : Ärendets referens, EC-XXXXXXXX}
                            {--by= : Handläggarens namn}';

    protected $description = 'Häv ett bekräftat dödsfall och öppna kontot igen.';

    public function handle(RevertDeceasedConfirmation $revert): int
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
            $account = $revert->handle(case: $case, actor: $by);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (ModelNotFoundException) {
            $this->error('Ärendets konto finns inte längre.');

            return self::FAILURE;
        }

        $this->line("Referens: {$case->reference}");
        $this->line("Konto: {$account->ulid}");
        $this->line('Dödsfall: —');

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
