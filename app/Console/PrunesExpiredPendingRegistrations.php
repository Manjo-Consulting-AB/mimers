<?php

namespace App\Console;

use App\Models\PendingRegistration;

/**
 * Raderar utgångna rader i pending_registration, se [[ADR-0137 Vägen in]] § 2.
 * Schemaläggs varje timme i routes/console.php med `Schedule::call(...)`.
 */
class PrunesExpiredPendingRegistrations
{
    /**
     * @return int Antal borttagna rader.
     */
    public function handle(): int
    {
        return PendingRegistration::query()
            ->where('expires_at', '<', now())
            ->delete();
    }
}
