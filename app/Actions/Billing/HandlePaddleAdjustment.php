<?php

namespace App\Actions\Billing;

use App\Models\PaddleCancellation;
use App\Models\Subscription;
use App\Support\Paddle\PaddleAlarm;
use App\Support\Paddle\PaddleClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * En justering från Paddle (`adjustment.created` och `adjustment.updated`) —
 * [[ADR-0139 Betalningen genom Paddle]] § Byten och avslut. Händelsen är bara
 * en signal; justeringen hämtas från Paddle och prövas.
 *
 * En full, godkänd återbetalning eller bestridning av den transaktion som
 * betalade den pågående perioden köar en uppsägning och synkar kontot, som
 * då går till Free med samma regler som när ett abonnemang tar slut. Full är
 * den när `type` är `full`, eller när transaktionens godkända återbetalningar
 * och bestridningar tillsammans når hela beloppet — Paddles panel märker en
 * återbetalning av allt som `partial`. En delvis återbetalning, en kredit, en
 * väntande justering och en äldre period ändrar inget. En
 * `chargeback_warning` larmar men ändrar inget.
 *
 * Paddle-fel kastas vidare: ProcessPaddleEvent räknar ett nytt försök.
 */
class HandlePaddleAdjustment
{
    public function __construct(
        private readonly PaddleClient $client,
        private readonly QueuePaddleCancellation $queue,
        private readonly SyncPaddleSubscription $sync,
    ) {}

    public function handle(string $adjustmentId): void
    {
        $adjustment = $this->client->findAdjustment($adjustmentId);

        if ($adjustment === null) {
            return;
        }

        $action = (string) ($adjustment['action'] ?? '');
        $transactionId = $this->id($adjustment['transaction_id'] ?? null);

        if ($action === 'chargeback_warning') {
            PaddleAlarm::report('chargeback_warning', [
                'adjustment_id' => $adjustmentId,
                'transaction_id' => $transactionId,
            ]);

            return;
        }

        if (! in_array($action, ['refund', 'chargeback'], true)
            || ($adjustment['status'] ?? null) !== 'approved'
            || $transactionId === null) {
            return;
        }

        $transaction = $this->client->transaction($transactionId);

        if (($adjustment['type'] ?? null) !== 'full'
            && ! $this->refundsWholeTransaction($transaction, $transactionId)) {
            return;
        }

        $subscriptionId = $this->id($transaction['subscription_id'] ?? null)
            ?? $this->id($adjustment['subscription_id'] ?? null);

        if ($subscriptionId === null) {
            return;
        }

        $remote = $this->client->subscription($subscriptionId);

        if (! $this->paysCurrentPeriod($transaction, $remote)) {
            return;
        }

        // Bara en rad Mimers känner till köas; en okänd prenumeration är inte vår.
        if (! Subscription::query()->where('external_ref', $subscriptionId)->exists()) {
            return;
        }

        DB::transaction(function () use ($subscriptionId): void {
            $this->queue->handle($subscriptionId, PaddleCancellation::REASON_REFUND);
        });

        $this->sync->handle($subscriptionId, $transactionId);
    }

    /**
     * Summan av transaktionens godkända återbetalningar och bestridningar når
     * hela beloppet. Ett belopp som inte går att läsa gör att svaret är nej:
     * hellre en kvarvarande plan än en avslutad på en gissning.
     *
     * @param  array<string, mixed>  $transaction
     */
    private function refundsWholeTransaction(array $transaction, string $transactionId): bool
    {
        $total = $this->amount(data_get($transaction, 'details.totals.total'));

        if ($total === null || $total === 0) {
            return false;
        }

        $refunded = 0;

        foreach ($this->client->adjustments($transactionId) as $row) {
            if (! in_array($row['action'] ?? null, ['refund', 'chargeback'], true)
                || ($row['status'] ?? null) !== 'approved') {
                continue;
            }

            $amount = $this->amount(data_get($row, 'totals.total'));

            if ($amount === null) {
                return false;
            }

            $refunded += $amount;
        }

        return $refunded >= $total;
    }

    /** Paddle skickar belopp som strängar med heltal i minsta valutaenhet. */
    private function amount(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }

        return is_string($value) && ctype_digit($value) ? (int) $value : null;
    }

    /**
     * @param  array<string, mixed>  $transaction
     * @param  array<string, mixed>  $remote
     */
    private function paysCurrentPeriod(array $transaction, array $remote): bool
    {
        $paid = $this->time(data_get($transaction, 'billing_period.starts_at'));
        $current = $this->time(data_get($remote, 'current_billing_period.starts_at'));

        return $paid !== null && $current !== null && $paid->equalTo($current);
    }

    private function id(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[a-z]{3,4}_[0-9A-Za-z]{1,35}$/', $value) === 1 ? $value : null;
    }

    private function time(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->utc();
        } catch (Throwable) {
            return null;
        }
    }
}
