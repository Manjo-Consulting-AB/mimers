<?php

namespace App\Support\Paddle;

use RuntimeException;

/**
 * Ett fel från Paddle. Bär bara statuskoden och Paddles felkod — aldrig
 * svarets innehåll, nyckeln eller en e-postadress.
 */
class PaddleException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly ?string $paddleCode = null,
    ) {
        parent::__construct("Paddle svarade {$status}".($paddleCode !== null ? " ({$paddleCode})" : ''), $status);
    }
}
