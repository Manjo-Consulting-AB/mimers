<?php

namespace App\Console\Commands\Estate;

use App\Actions\Estate\ConfirmDeath;
use App\Models\Account;
use App\Models\EstateCase;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;

/**
 * `estate:confirm-death` — bekräfta ett dödsfall och lås kontot, se
 * [[ADR-0112 Konto efter dödsfall]] § 9 och [[Konton och åtkomst]]
 * § Konto efter dödsfall. Issue 586.
 *
 * **Både `--document` och ett kopplat konto krävs.** Saknas något av dem
 * avbryts kommandot utan att något ändras — ingen status, ingen återkallelse,
 * ingen loggrad. Handlingen beskrivs med typ, utfärdare och datum och sparas
 * i `estate_case.death_document`; ingen kopia sparas.
 *
 * Logiken — återkallandet, prenumerationen, säkerhetsloggen, ärendets
 * händelse, mejlet och mottagarnas `container.locked` — bor i
 * App\Actions\Estate\ConfirmDeath.
 */
class EstateConfirmDeath extends Command
{
    protected $signature = 'estate:confirm-death
                            {reference : Ärendets referens, EC-XXXXXXXX}
                            {--document= : Typ, utfärdare och datum för handlingen om dödsfallet}
                            {--by= : Handläggarens namn}';

    protected $description = 'Bekräfta ett dödsfall, lås kontot och återkalla dess inloggningar.';

    public function handle(ConfirmDeath $confirm): int
    {
        $by = $this->text('by');

        if ($by === null) {
            $this->error('--by måste anges: handläggarens namn.');

            return self::FAILURE;
        }

        $document = $this->text('document');

        if ($document === null) {
            $this->error('--document måste anges: beskrivningen av handlingen om dödsfallet.');

            return self::FAILURE;
        }

        $reference = (string) $this->argument('reference');

        $case = EstateCase::query()->where('reference', $reference)->first();

        if ($case === null) {
            $this->error("Inget ärende med referensen {$reference}.");

            return self::FAILURE;
        }

        try {
            $confirm->handle(case: $case, document: $document, actor: $by);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (ModelNotFoundException) {
            $this->error('Ärendets konto finns inte längre.');

            return self::FAILURE;
        }

        $case->refresh();

        $this->line("Referens: {$case->reference}");

        $account = $case->account_id === null
            ? null
            : Account::query()->find($case->account_id);

        $this->line('Konto: '.($account->ulid ?? '—'));
        $this->line("Status: {$case->status}");

        if ($account !== null) {
            $this->line("Dödsfall: {$account->deceased_status}");
        }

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
