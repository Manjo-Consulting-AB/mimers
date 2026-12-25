<?php

namespace App\Console;

use App\Models\PaddleCancellation;
use App\Support\Paddle\PaddleAlarm;
use App\Support\Paddle\PaddleClient;
use App\Support\Paddle\PaddleConfig;
use App\Support\Paddle\PaddleException;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Säger upp raderna i `paddle_cancellation` hos Paddle med
 * `effective_from: immediately` — [[ADR-0139 Betalningen genom Paddle]] §
 * Byten och avslut. Varje minut tas rader utan `done_at`. Väntan växer: 2^försök
 * minuter, högst sex timmar; efter {@see PaddleCancellation::ALARM_AFTER_ATTEMPTS}
 * misslyckade försök väntar jobbet ett dygn mellan försöken och larmar varje
 * gång. En rad ges aldrig upp: kunden skulle annars fortsätta betala.
 *
 * Nekar Paddle uppsägningen (400–499, utom 429) avgör abonnemangets status hos
 * Paddle om raden är klar: bara `canceled` räknas. Felkoden avgör ingenting, och
 * ett pausat abonnemang är inte uppsagt. Allt annat är ett misslyckat försök.
 *
 * {@see self::prune()} raderar klara rader efter 90 dagar.
 *
 * Schemaläggs med `Schedule::call` — se AGENTS.md § Subprocesser i driftmiljön.
 */
class ProcessesPaddleCancellations
{
    public const RETENTION_DAYS = 90;

    private const MAX_WAIT_MINUTES = 360;

    private const DAILY_WAIT_MINUTES = 1440;

    public function __construct(private readonly PaddleClient $client) {}

    /** @return int Antalet rader som blev klara. */
    public function handle(): int
    {
        if (! PaddleConfig::enabled()) {
            return 0;
        }

        $done = 0;

        PaddleCancellation::query()
            ->whereNull('done_at')
            ->orderBy('id')
            ->each(function (PaddleCancellation $row) use (&$done): void {
                if ($row->attempts > 0 && $row->updated_at !== null
                    && $row->updated_at->gt(now()->subMinutes($this->waitMinutes($row->attempts)))) {
                    return;
                }

                if ($this->attempt($row)) {
                    $done++;
                }
            });

        return $done;
    }

    /** @return int Antalet raderade rader. */
    public function prune(): int
    {
        return PaddleCancellation::query()
            ->whereNotNull('done_at')
            ->where('done_at', '<', now()->subDays(self::RETENTION_DAYS))
            ->delete();
    }

    private function waitMinutes(int $attempts): int
    {
        if ($attempts >= PaddleCancellation::ALARM_AFTER_ATTEMPTS) {
            return self::DAILY_WAIT_MINUTES;
        }

        return min(2 ** $attempts, self::MAX_WAIT_MINUTES);
    }

    private function attempt(PaddleCancellation $row): bool
    {
        try {
            $this->client->cancelSubscription($row->subscription_id, 'immediately');
        } catch (PaddleException $e) {
            if ($this->isRefusal($e) && $this->isCancelledAtPaddle($row->subscription_id)) {
                return $this->finish($row);
            }

            $this->fail($row, $e);

            return false;
        } catch (Throwable $e) {
            $this->fail($row, $e);

            return false;
        }

        return $this->finish($row);
    }

    /** Paddle har tagit emot anropet och nekat det. 429 säger inget om abonnemanget. */
    private function isRefusal(PaddleException $e): bool
    {
        return $e->status >= 400 && $e->status < 500 && $e->status !== 429;
    }

    /** Misslyckas hämtningen vet vi inget, och då är raden inte klar. */
    private function isCancelledAtPaddle(string $subscriptionId): bool
    {
        try {
            return ($this->client->subscription($subscriptionId)['status'] ?? null) === 'canceled';
        } catch (Throwable) {
            return false;
        }
    }

    private function finish(PaddleCancellation $row): bool
    {
        $row->done_at = now();
        $row->save();

        return true;
    }

    private function fail(PaddleCancellation $row, Throwable $e): void
    {
        $row->attempts = $row->attempts + 1;
        $row->save();

        Log::warning('paddle.cancellation.failed', [
            'subscription_id' => $row->subscription_id,
            'attempts' => $row->attempts,
            'exception' => $e::class,
        ]);

        if ($row->attempts >= PaddleCancellation::ALARM_AFTER_ATTEMPTS) {
            PaddleAlarm::report('cancellation_not_done', [
                'subscription_id' => $row->subscription_id,
                'attempts' => $row->attempts,
            ]);
        }
    }
}
