<?php

namespace App\Console\Commands\Estate;

use App\Actions\Estate\ShowEstateCase;
use App\Models\Account;
use App\Models\EstateCase;
use Illuminate\Console\Command;

/**
 * `estate:show` — visa ett dödsboärende och alla händelser, och skriv att det
 * lästes. Se [[ADR-0112 Konto efter dödsfall]] § 6.
 *
 * Den här ytan visar namnet och adressen till den som skriver, och
 * anteckningarna — till skillnad från `estate:list`, som aldrig gör det.
 * Läsningen skrivs som en `viewed`-händelse med handläggarens namn ur
 * `--by`.
 *
 * Logiken bor i App\Actions\Estate\ShowEstateCase.
 */
class EstateShow extends Command
{
    protected $signature = 'estate:show
                            {reference : Ärendets referens, EC-XXXXXXXX}
                            {--by= : Handläggarens namn}';

    protected $description = 'Visa ett dödsboärende och dess händelser.';

    public function handle(ShowEstateCase $show): int
    {
        $by = $this->text('by');

        if ($by === null) {
            $this->error('--by måste anges: handläggarens namn.');

            return self::FAILURE;
        }

        $reference = (string) $this->argument('reference');

        $case = EstateCase::query()->where('reference', $reference)->first();

        if ($case === null) {
            // Ingen händelse skrivs: ett okänt ärende finns inte att läsa,
            // och en viewed-rad hade påstått motsatsen.
            $this->error("Inget ärende med referensen {$reference}.");

            return self::FAILURE;
        }

        $resultat = $show->handle($case, $by);

        $this->line("Referens: {$case->reference}");
        $this->line("Status: {$case->status}");
        $this->line('Mottaget: '.$case->received_at->format('Y-m-d'));
        $this->line("Namn: {$case->requester_name}");
        $this->line("E-post: {$case->requester_email}");

        if ($case->jurisdiction !== null) {
            $this->line("Land: {$case->jurisdiction}");
        }

        if ($case->account_id !== null) {
            // ULID:en och inte löpnumret; kontot kan vara raderat sedan
            // kopplingen gjordes, eftersom kolumnen saknar främmande nyckel.
            $konto = Account::query()->find($case->account_id);

            $this->line('Konto: '.($konto->ulid ?? '—'));
        }

        if ($case->closed_at !== null) {
            $this->line('Stängt: '.$case->closed_at->format('Y-m-d'));
        }

        $this->line('Händelser:');

        foreach ($resultat['events'] as $event) {
            $this->line(
                $event->created_at->format('Y-m-d H:i')
                ." · {$event->type} · {$event->by}"
            );

            if ($event->note !== null) {
                $this->line('    '.$event->note);
            }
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
