<?php

namespace App\Console;

use App\Actions\Billing\SyncPaddleSubscription;
use App\Models\Subscription;
use App\Support\Paddle\PaddleAlarm;
use App\Support\Paddle\PaddleConfig;
use Throwable;

/**
 * Avstämningen mot Paddle varje natt — [[ADR-0139 Betalningen genom Paddle]]
 * § Sanningen om abonnemanget. Varje rad med `source = 'paid'` och ett
 * `external_ref` som börjar på `sub_` och som inte är `cancelled` hämtas från
 * Paddle genom samma kod som händelserna, SyncPaddleSubscription. Ett fel för
 * ett abonnemang stoppar inte de andra.
 *
 * Schemaläggs i routes/console.php med `Schedule::call`, aldrig
 * `Schedule::command` — se AGENTS.md § Subprocesser i driftmiljön.
 */
class ReconcilesPaddleSubscriptions
{
    public function __construct(private readonly SyncPaddleSubscription $sync) {}

    /** @return int Antalet abonnemang som synkades utan fel. */
    public function handle(): int
    {
        if (! PaddleConfig::enabled()) {
            return 0;
        }

        $synced = 0;

        Subscription::query()
            ->where('source', 'paid')
            ->whereRaw('SUBSTR(external_ref, 1, 4) = ?', ['sub_'])
            ->where('status', '!=', 'cancelled')
            ->orderBy('id')
            ->each(function (Subscription $subscription) use (&$synced): void {
                try {
                    $this->sync->handle((string) $subscription->external_ref);
                    $synced++;
                } catch (Throwable) {
                    PaddleAlarm::report('reconcile_failed', ['subscription_id' => $subscription->external_ref]);
                }
            });

        return $synced;
    }
}
