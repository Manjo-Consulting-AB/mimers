<?php

namespace App\Console\Commands\Estate;

use App\Actions\Estate\DeleteEstateAccount;
use App\Models\Account;
use App\Models\EstateCase;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;

/**
 * `estate:delete` — radera kontot i förtid åt dödsboet, se [[ADR-0112 Konto
 * efter dödsfall]] § 7 och § 8. Issue 587.
 *
 * **Dödsfallet måste vara prövat, inte behörigheten.** Trappan i § 7 säger
 * att en förtida radering kräver handlingen om dödsfallet; behörigheten
 * krävs bara för export och ägarbyte. En öppen invändning stoppar
 * raderingen, och en rättslig spärr gör detsamma.
 *
 * Raderingen går genom App\Actions\Account\DeleteAccount, som tar
 * containrarna och innehållet med sig; medlemmarna får `container.deleted`
 * som vid varje annan kontoradering. `deleted` skrivs i ärendet.
 *
 * **Handläggaren bekräftar genom att skriva ärendets referens**, se
 * [[ADR-0142 Menyn i terminalen]] § 6. Det finns ingen `--force`.
 *
 * Logiken bor i App\Actions\Estate\DeleteEstateAccount.
 */
class EstateDelete extends Command
{
    protected $signature = 'estate:delete
                            {reference : Ärendets referens, EC-XXXXXXXX}
                            {--by= : Handläggarens namn}';

    protected $description = 'Radera det avlidnas konto åt dödsboet.';

    public function handle(DeleteEstateAccount $delete): int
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

        $accountUlid = $case->account_id === null
            ? null
            : (string) Account::query()->whereKey($case->account_id)->value('ulid');

        $this->line("Referens: {$case->reference}");
        $this->line("Status: {$case->status}");
        $this->line('Konto: '.($accountUlid ?? '—'));
        $this->warn('Kontot raderas. Det går inte att ångra.');

        $answer = $this->ask('Skriv ärendets referens för att radera kontot');

        // Utan terminal blir svaret null, och då raderas ingenting.
        if (! is_string($answer) || strtoupper(trim($answer)) !== $case->reference) {
            $this->error('Referensen stämmer inte. Inget ändrat.');

            return self::FAILURE;
        }

        try {
            $delete->handle(case: $case, actor: $by);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (ModelNotFoundException) {
            $this->error('Ärendets konto finns inte längre.');

            return self::FAILURE;
        }

        $case->refresh();

        $this->line("Referens: {$case->reference}");
        $this->line("Status: {$case->status}");
        $this->line('Konto: '.($accountUlid ?? '—'));
        $this->line('Kontot är raderat.');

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
