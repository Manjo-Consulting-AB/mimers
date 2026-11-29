<?php

namespace App\Actions\Auth\Passkey;

use App\Models\User;
use RuntimeException;

/**
 * Passkey-inloggningen avvisades (issue 550). Bär bara användaren när
 * nyckeln var känd, så att säkerhetsloggen kan peka ut kontot — aldrig
 * orsaken, som inte ska nå klienten.
 */
final class PasskeyLoginFailed extends RuntimeException
{
    public function __construct(public readonly ?User $user)
    {
        parent::__construct('Passkey login failed.');
    }
}
