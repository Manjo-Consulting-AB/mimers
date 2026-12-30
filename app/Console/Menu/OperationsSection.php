<?php

namespace App\Console\Menu;

/**
 * Driftens läsande kommandon. Det som når alla användare finns inte här och
 * körs för hand, se [[ADR-0142 Menyn i terminalen]] § 5.
 */
class OperationsSection extends Section
{
    /** @psalm-cli-only */
    public function open(): void
    {
        while (true) {
            $choice = $this->choose('Drift', [
                'paddle' => 'Kontrollera Paddle och priserna',
                'hjalp' => 'Visa kommentarerna från hjälpen',
                'valutor' => 'Visa ogiltiga valutakoder',
            ]);

            switch ($choice) {
                case 'paddle':
                    $this->run('paddle:check');
                    break;
                case 'hjalp':
                    $this->run('help:feedback', ['--days' => $this->required('Antal dygn bakåt', 'Till exempel 7.')]);
                    break;
                case 'valutor':
                    $this->run('costs:report-invalid-currencies');
                    break;
                default:
                    return;
            }
        }
    }
}
