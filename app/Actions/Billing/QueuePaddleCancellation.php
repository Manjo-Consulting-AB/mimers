<?php

namespace App\Actions\Billing;

use App\Models\PaddleCancellation;
use Illuminate\Support\Facades\DB;

/**
 * Köar en uppsägning hos Paddle — [[ADR-0139 Betalningen genom Paddle]] §
 * Byten och avslut. Raden skrivs i anroparens transaktion: rullas den
 * tillbaka finns ingen rad i kön, och lyckas den finns raden även om Paddle
 * är nere eller kontot är borta. En rad som redan finns ger inget nytt.
 *
 * Bara en betald rad med ett `sub_`-id som inte redan är avslutad köas;
 * koder, bonus och interna planer har inget abonnemang hos Paddle.
 */
class QueuePaddleCancellation
{
    /** @return bool Sant när en ny rad skrevs. */
    public function forAccount(int $accountId, string $reason): bool
    {
        $row = DB::table('subscription')
            ->where('account_id', $accountId)
            ->where('source', 'paid')
            ->where('status', '!=', 'cancelled')
            ->whereNotNull('external_ref')
            ->first(['external_ref']);

        // Prefixet prövas här och inte med LIKE: `_` är ett jokertecken, och
        // escape-tecknet i LIKE skiljer mellan MariaDB och SQLite.
        if ($row === null || ! str_starts_with((string) $row->external_ref, 'sub_')) {
            return false;
        }

        return $this->handle((string) $row->external_ref, $reason);
    }

    /** @return bool Sant när en ny rad skrevs. */
    public function handle(string $subscriptionId, string $reason): bool
    {
        $now = now();

        return DB::table('paddle_cancellation')->insertOrIgnore([
            'subscription_id' => $subscriptionId,
            'reason' => $reason,
            'attempts' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]) > 0;
    }

    public static function exists(string $subscriptionId): bool
    {
        return PaddleCancellation::query()->where('subscription_id', $subscriptionId)->exists();
    }
}
