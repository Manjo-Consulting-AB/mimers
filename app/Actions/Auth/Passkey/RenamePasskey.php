<?php

namespace App\Actions\Auth\Passkey;

use App\Models\Passkey;

/**
 * Byter namn på en passkey (issue 549). Ägandet prövas av kontrollern, som
 * bara slår upp personens egna rader. Namnet är en etikett åt människan och
 * ändrar ingenting i nyckeln; ingen säkerhetslogg, eftersom inget i
 * inloggningen ändras.
 */
final class RenamePasskey
{
    public function handle(Passkey $passkey, string $name): Passkey
    {
        $passkey->name = $name;
        $passkey->save();

        return $passkey;
    }
}
