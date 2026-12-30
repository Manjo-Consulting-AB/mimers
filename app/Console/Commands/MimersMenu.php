<?php

namespace App\Console\Commands;

use App\Console\Menu\CommandRunner;
use App\Console\Menu\CustomerSection;
use App\Console\Menu\EstateSection;
use App\Console\Menu\OperationsSection;
use App\Console\Menu\PrivacySection;
use App\Console\Menu\VoucherSection;
use Illuminate\Console\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;

use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * `mimers` — personalens kommandon samlade i en meny över ssh, se
 * [[ADR-0142 Menyn i terminalen]].
 *
 * Menyn är ett skal. Regler, spår och bekräftelser bor i kommandona, som går
 * att köra direkt som förut. Prompts styr terminalen med `stty` genom
 * `proc_open`; använd aldrig de delar som läser terminalens färger, för de
 * kräver `shell_exec`, som är avstängd hos inleed.
 */
class MimersMenu extends Command
{
    /** Samma gräns som `support:reset-two-factor` har. */
    private const BY_MAX_LENGTH = 60;

    protected $signature = 'mimers
                            {--by= : Handläggarens namn}';

    protected $description = 'Öppna menyn med personalens kommandon.';

    public function handle(CommandRunner $runner): int
    {
        if (! $this->hasTerminal()) {
            $this->error('Menyn kräver en terminal. Logga in med ssh -t, eller kör kommandot direkt.');

            return self::FAILURE;
        }

        $option = $this->option('by');
        $by = trim(is_string($option) && $option !== '' ? $option : text(label: 'Ditt namn', hint: 'Står som handläggare på det du gör.'));

        if ($by === '' || mb_strlen($by) > self::BY_MAX_LENGTH || str_contains($by, '@')) {
            $this->error('Ange handläggarens namn, högst '.self::BY_MAX_LENGTH.' tecken och utan @.');

            return self::FAILURE;
        }

        while (true) {
            $this->showHeader($by);

            $section = match (select(
                label: 'Vad vill du göra?',
                options: [
                    'kund' => 'Kund',
                    'integritet' => PrivacySection::summary(),
                    'dodsbon' => EstateSection::summary(),
                    'koder' => 'Inbjudningskoder',
                    'drift' => 'Drift',
                    'avsluta' => 'Avsluta',
                ],
                scroll: 10,
            )) {
                'kund' => new CustomerSection($this, $runner, $by),
                'integritet' => new PrivacySection($this, $runner, $by),
                'dodsbon' => new EstateSection($this, $runner, $by),
                'koder' => new VoucherSection($this, $runner, $by),
                'drift' => new OperationsSection($this, $runner, $by),
                default => null,
            };

            if ($section === null) {
                return self::SUCCESS;
            }

            $section->open();
        }
    }

    private function showHeader(string $by): void
    {
        $environment = (string) config('app.env');
        $label = $environment === 'production'
            ? '<fg=white;bg=red;options=bold> PRODUKTION </>'
            : '<options=bold>'.OutputFormatter::escape(mb_strtoupper($environment)).'</>';

        $this->newLine();
        $this->line("Mimers · {$label} · ".OutputFormatter::escape($by));
    }

    /** Proven har ingen terminal men svarar ändå på frågorna. */
    private function hasTerminal(): bool
    {
        return $this->input->isInteractive()
            && ($this->laravel->runningUnitTests() || (defined('STDIN') && stream_isatty(STDIN)));
    }
}
