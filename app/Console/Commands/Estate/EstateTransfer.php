<?php

namespace App\Console\Commands\Estate;

use App\Actions\Estate\TransferEstateContainer;
use App\Exceptions\Api\ApiException;
use App\Models\EstateCase;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;

/**
 * `estate:transfer` — överlåt en container till ett namngivet Mimers-konto,
 * se [[ADR-0112 Konto efter dödsfall]] § 8 och [[Konton och åtkomst]]
 * § ownership_transfer. Issue 587.
 *
 * **Samma regler som en vanlig accept.** Bytet går genom
 * App\Actions\OwnershipTransfer\AcceptOwnershipTransfer: kvoten prövas mot
 * mottagarens nuvarande plan, ingen bonus ges, och `audit_log` får
 * `container.transferred` med `meta.via = 'estate_case'`. Mottagaren måste
 * ha ett konto — adressen slås upp, den inbjuds inte.
 *
 * Behörigheten att företräda boet måste vara prövad, och en öppen
 * invändning stoppar bytet. `--container` är containerns ULID och
 * `--to` mottagarens adress.
 *
 * Logiken bor i App\Actions\Estate\TransferEstateContainer.
 */
class EstateTransfer extends Command
{
    protected $signature = 'estate:transfer
                            {reference : Ärendets referens, EC-XXXXXXXX}
                            {--container= : Containerns ULID}
                            {--to= : Mottagarens e-postadress}
                            {--by= : Handläggarens namn}';

    protected $description = 'Överlåt en container till ett Mimers-konto åt dödsboet.';

    public function handle(TransferEstateContainer $transfer): int
    {
        $by = $this->text('by');

        if ($by === null) {
            $this->error('--by måste anges: handläggarens namn.');

            return self::FAILURE;
        }

        $containerUlid = $this->text('container');

        if ($containerUlid === null) {
            $this->error('--container måste anges: containerns ULID.');

            return self::FAILURE;
        }

        $toEmail = $this->text('to');

        if ($toEmail === null) {
            $this->error('--to måste anges: mottagarens e-postadress.');

            return self::FAILURE;
        }

        $reference = (string) $this->argument('reference');

        $case = EstateCase::query()->where('reference', $reference)->first();

        if ($case === null) {
            $this->error("Inget ärende med referensen {$reference}.");

            return self::FAILURE;
        }

        try {
            $container = $transfer->handle(
                case: $case,
                containerUlid: $containerUlid,
                toEmail: $toEmail,
                actor: $by,
            );
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (ApiException $e) {
            // Samma regler som en vanlig accept: kvoten, ett fryst konto
            // eller tvåfaktorskravet nekar bytet med en felkod.
            $this->error("Ägarbytet nekades: {$e->errorCode()}");

            return self::FAILURE;
        } catch (ModelNotFoundException) {
            $this->error('Containern finns inte på ärendets konto.');

            return self::FAILURE;
        }

        $case->refresh();

        $this->line("Referens: {$case->reference}");
        $this->line("Status: {$case->status}");
        $this->line("Container: {$container->ulid}");
        $this->line("Ny ägare: {$container->account->ulid}");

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
