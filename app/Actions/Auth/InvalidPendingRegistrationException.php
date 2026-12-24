<?php

namespace App\Actions\Auth;

use RuntimeException;

/**
 * Raden finns inte, har gått ut, eller adressen har redan ett konto. Webben
 * visar samma sida för alla tre.
 */
class InvalidPendingRegistrationException extends RuntimeException {}
