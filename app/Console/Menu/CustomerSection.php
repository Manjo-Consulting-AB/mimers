<?php

namespace App\Console\Menu;

/**
 * Kunden: kontots läge, en spärrad adress och en tappad tvåfaktor, se
 * [[ADR-0140 Supportens kommandon]].
 */
class CustomerSection extends Section
{
    /** @psalm-cli-only */
    public function open(): void
    {
        $email = $this->required('Kundens e-postadress');

        $this->run('support:show', ['email' => $email]);

        while (true) {
            $choice = $this->choose("Kund: {$email}", [
                'visa' => 'Visa kontots läge igen',
                'slapp' => 'Släpp en adress som är spärrad för mejl',
                'tvafaktor' => 'Stäng av tvåfaktorn',
                'annan' => 'Välj en annan kund',
            ]);

            switch ($choice) {
                case 'visa':
                    $this->run('support:show', ['email' => $email]);
                    break;
                case 'slapp':
                    $this->run('support:release-email', ['email' => $email]);
                    break;
                case 'tvafaktor':
                    $this->run('support:reset-two-factor', [
                        'email' => $email,
                        '--by' => $this->by,
                        '--passkeys' => $this->agree('Ta också bort personens passkeys?'),
                    ]);
                    break;
                case 'annan':
                    $email = $this->required('Kundens e-postadress');
                    $this->run('support:show', ['email' => $email]);
                    break;
                default:
                    return;
            }
        }
    }
}
