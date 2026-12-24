<?php

namespace App\Actions\Billing;

use App\Models\PaddleEvent;
use App\Support\Paddle\PaddleAlarm;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Behandlar en rad i `paddle_event` — [[ADR-0139 Betalningen genom Paddle]]
 * § Sanningen om abonnemanget. Händelsen är bara en signal: den som rör ett
 * abonnemang får abonnemanget hämtat från Paddle och skrivet av
 * SyncPaddleSubscription. Övriga händelser markeras behandlade utan åtgärd.
 *
 * Går något fel räknas ett försök och raden lämnas obehandlad; minutjobbet
 * tar den igen med växande väntan. Det tjugonde misslyckandet larmar genom
 * Sentry. Felmeddelanden loggas inte — de kan bära innehåll från Paddle.
 */
class ProcessPaddleEvent
{
    public function __construct(
        private readonly SyncPaddleSubscription $sync,
        private readonly HandlePaddleAdjustment $adjustment,
    ) {}

    /** @return bool Sant när raden är behandlad. */
    public function handle(PaddleEvent $event): bool
    {
        if ($event->processed_at !== null) {
            return true;
        }

        try {
            if ($this->isAdjustment($event->event_type) && $event->adjustment_id !== null) {
                $this->adjustment->handle($event->adjustment_id);
            } elseif ($this->touchesSubscription($event->event_type) && $event->subscription_id !== null) {
                $this->sync->handle($event->subscription_id, $event->transaction_id);
            }
        } catch (Throwable $e) {
            $event->attempts = $event->attempts + 1;
            $event->save();

            Log::warning('paddle.event.failed', [
                'event_id' => $event->event_id,
                'attempts' => $event->attempts,
                'exception' => $e::class,
            ]);

            if ($event->attempts >= PaddleEvent::MAX_ATTEMPTS) {
                PaddleAlarm::report('event_gave_up', ['event_id' => $event->event_id]);
            }

            return false;
        }

        $event->processed_at = now();
        $event->save();

        return true;
    }

    private function isAdjustment(string $type): bool
    {
        return in_array($type, ['adjustment.created', 'adjustment.updated'], true);
    }

    private function touchesSubscription(string $type): bool
    {
        return str_starts_with($type, 'subscription.') || $type === 'transaction.completed';
    }
}
