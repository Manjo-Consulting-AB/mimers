<?php

namespace App\Console\Commands\Estate;

use App\Actions\Estate\LinkEstateCaseToAccount;
use App\Models\Account;
use App\Models\EstateCase;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;

/**
 * `estate:link` — koppla ett dödsboärende till ett konto och sätt igång
 * pausen. Se [[ADR-0112 Konto efter dödsfall]] § 6 och § 9.
 *
 * Kopplingen sätter `deceased_status = 'reported'` och
 * `deceased_reported_at`, skickar mejlet med länken som avbryter anmälan och
 * skriver `account.deceased_reported` i säkerhetsloggen. En ULID som inte
 * finns är ett fel — inte en ny rad — och ingenting skrivs då.
 *
 * Logiken bor i App\Actions\Estate\LinkEstateCaseToAccount.
 */
class EstateLink extends Command
{
    protected $signature = 'estate:link
                            {reference : Ärendets referens, EC-XXXXXXXX}
                            {--account= : Kontots ULID}
                            {--by= : Handläggarens namn}';

    protected $description = 'Koppla ett dödsboärende till ett konto.';

    public function handle(LinkEstateCaseToAccount $link): int
    {
        $by = $this->text('by');

        if ($by === null) {
            $this->error('--by måste anges: handläggarens namn.');

            return self::FAILURE;
        }

        $accountUlid = $this->text('account');

        if ($accountUlid === null) {
            $this->error('--account måste anges: kontots ULID.');

            return self::FAILURE;
        }

        $reference = (string) $this->argument('reference');

        $case = EstateCase::query()->where('reference', $reference)->first();

        if ($case === null) {
            $this->error("Inget ärende med referensen {$reference}.");

            return self::FAILURE;
        }

        try {
            $link->handle(case: $case, accountUlid: $accountUlid, actor: $by);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (ModelNotFoundException) {
            // Actionen slår upp ULID:en med firstOrFail(); en felstavad eller
            // okänd identifierare ska bli ett felmeddelande, inte ett
            // stacktrace — och ingenting har skrivits.
            $this->error('--account måste vara en ULID som finns.');

            return self::FAILURE;
        }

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
     * hjälpare som privacy-kommandona använder.
     */
    private function text(string $name): ?string
    {
        $varde = $this->option($name);

        return is_string($varde) && $varde !== '' ? $varde : null;
    }
}
