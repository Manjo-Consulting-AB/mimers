<?php

namespace App\Console;

use App\Actions\Billing\ProcessPaddleEvent;
use App\Models\PaddleEvent;
use App\Support\Paddle\PaddleConfig;

/**
 * Slutför de händelser från Paddle som inte blev behandlade när de kom —
 * [[ADR-0139 Betalningen genom Paddle]]. Varje minut tas rader utan
 * `processed_at` och med färre än {@see PaddleEvent::MAX_ATTEMPTS} försök.
 * Väntan mellan försöken växer: 2^försök minuter, högst sex timmar, räknat
 * från det senaste försöket (`updated_at`). Det tjugonde misslyckandet larmar
 * genom Sentry, i ProcessPaddleEvent, och raden tas inte igen.
 *
 * {@see self::prune()} raderar behandlade rader efter 90 dagar.
 *
 * Schemaläggs i routes/console.php med `Schedule::call`, aldrig
 * `Schedule::command` — se AGENTS.md § Subprocesser i driftmiljön.
 */
class ProcessesPaddleEvents
{
    public const RETENTION_DAYS = 90;

    private const MAX_WAIT_MINUTES = 360;

    public function __construct(private readonly ProcessPaddleEvent $process) {}

    /** @return int Antalet rader som blev behandlade. */
    public function handle(): int
    {
        if (! PaddleConfig::enabled()) {
            return 0;
        }

        $done = 0;

        PaddleEvent::query()
            ->whereNull('processed_at')
            ->where('attempts', '<', PaddleEvent::MAX_ATTEMPTS)
            ->orderBy('id')
            ->each(function (PaddleEvent $event) use (&$done): void {
                if ($event->attempts > 0) {
                    $wait = min(2 ** $event->attempts, self::MAX_WAIT_MINUTES);

                    if ($event->updated_at !== null && $event->updated_at->gt(now()->subMinutes($wait))) {
                        return;
                    }
                }

                if ($this->process->handle($event)) {
                    $done++;
                }
            });

        return $done;
    }

    /** @return int Antalet raderade rader. */
    public function prune(): int
    {
        return PaddleEvent::query()
            ->whereNotNull('processed_at')
            ->where('processed_at', '<', now()->subDays(self::RETENTION_DAYS))
            ->delete();
    }
}
