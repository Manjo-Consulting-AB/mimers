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
 * Svarar Paddle att abonnemanget redan är avslutat är raden klar.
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

    /** Paddles felkoder för ett abonnemang som redan är avslutat. */
    private const ALREADY_CANCELLED_CODES = [
        'subscription_update_when_canceled',
        'subscription_already_canceled',
        'subscription_not_active',
    ];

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
            if (in_array($e->paddleCode, self::ALREADY_CANCELLED_CODES, true)) {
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
