<?php

namespace App\Console\Commands\Estate;

use App\Actions\Estate\OpenEstateCase;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * `estate:open` — registrera ett dödsboärende och skriv ut referensen. Se
 * [[ADR-0112 Konto efter dödsfall]] § 6.
 *
 * Kommandot körs för hand över SSH av den som sköter ärendena, och
 * schemaläggs aldrig. Åtkomsten till ärendena är åtkomsten till servern:
 * ingen rutt, inget API och ingen vy. `--by` är obligatoriskt, som på varje
 * `estate:*`-kommando, och sparas på den `opened`-händelse actionen skriver.
 *
 * **Kommandot letar inte upp ett konto ur e-postadressen.** Kopplingen görs
 * av handläggaren med `estate:link` när kontot är identifierat.
 *
 * Logiken bor i App\Actions\Estate\OpenEstateCase.
 */
class EstateOpen extends Command
{
    protected $signature = 'estate:open
                            {name : Den som skriver till oss}
                            {email : Dit svaret går, aldrig den avlidnes adress}
                            {--jurisdiction= : Landet vars handlingar prövas, ISO 3166-1 alpha-2}
                            {--by= : Handläggarens namn}';

    protected $description = 'Öppna ett dödsboärende.';

    public function handle(OpenEstateCase $open): int
    {
        // --by är obligatoriskt på varje estate-kommando: händelsen bär
        // handläggarens namn, och en händelse utan avsändare är inget bevis.
        $by = $this->text('by');

        if ($by === null) {
            $this->error('--by måste anges: handläggarens namn.');

            return self::FAILURE;
        }

        try {
            $case = $open->handle(
                requesterName: (string) $this->argument('name'),
                requesterEmail: (string) $this->argument('email'),
                actor: $by,
                jurisdiction: $this->text('jurisdiction'),
            );
        } catch (InvalidArgumentException $e) {
            // Namn, adress eller land. Ingenting har skrivits när actionen
            // kastar.
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->line("Referens: {$case->reference}");
        $this->line("Status: {$case->status}");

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
