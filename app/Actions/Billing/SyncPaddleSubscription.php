<?php

namespace App\Actions\Billing;

use App\Models\Account;
use App\Models\PaddleCheckout;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\UsageCounter;
use App\Support\Paddle\PaddleAlarm;
use App\Support\Paddle\PaddleClient;
use App\Support\Paddle\PaddleConfig;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Hämtar ett abonnemang från Paddle och skriver svaret på kontots rad — se
 * [[ADR-0139 Betalningen genom Paddle]] § Sanningen om abonnemanget. En
 * händelse är en signal, svaret från Paddle är facit; därför läser
 * actionen aldrig innehållet i en händelse, och samma kod körs av
 * avstämningen varje natt.
 *
 * Ett Paddle-fel (PaddleException) kastas vidare: anroparen avgör om det är
 * ett nytt försök eller ett larm.
 *
 * Kontot hittas på ett av två sätt, aldrig genom `custom_data`: raden har
 * redan abonnemangets id som `external_ref`, eller transaktionen står i
 * `paddle_checkout` (ett köp Mimers själv startat). Finns inget av dem
 * loggas id:t och inget skrivs.
 *
 * Skrivningen sker i en transaktion med kontots rad låst, så två samtidiga
 * synkar av samma konto ger en skrivning i taget.
 */
class SyncPaddleSubscription
{
    /** Hur Paddles status blir `subscription.status`. */
    private const STATUS_MAP = [
        'active' => 'active',
        'trialing' => 'active',
        'past_due' => 'past_due',
        'canceled' => 'cancelled',
        'paused' => 'cancelled',
    ];

    public function __construct(
        private readonly PaddleClient $client,
        private readonly NotifySubscriptionPayment $notify,
    ) {}

    public function handle(string $subscriptionId, ?string $transactionId = null): void
    {
        $account = $this->findAccount($subscriptionId, $transactionId);

        if ($account === null) {
            Log::info('paddle.sync.unknown_purchase', [
                'subscription_id' => $subscriptionId,
                'transaction_id' => $transactionId,
            ]);

            return;
        }

        $remote = $this->client->subscription($subscriptionId);

        DB::transaction(function () use ($account, $subscriptionId, $remote): void {
            $this->write($account, $subscriptionId, $remote);
        });
    }

    private function findAccount(string $subscriptionId, ?string $transactionId): ?Account
    {
        $row = Subscription::query()->where('external_ref', $subscriptionId)->first();

        if ($row !== null) {
            return Account::query()->find($row->account_id);
        }

        if ($transactionId === null) {
            return null;
        }

        $checkout = PaddleCheckout::query()->where('transaction_id', $transactionId)->first();

        return $checkout === null ? null : Account::query()->find($checkout->account_id);
    }

    /**
     * @param  array<string, mixed>  $remote
     */
    private function write(Account $account, string $subscriptionId, array $remote): void
    {
        $locked = Account::query()->whereKey($account->getKey())->lockForUpdate()->first();

        if ($locked === null) {
            return;
        }

        $ids = ['subscription_id' => $subscriptionId];

        // Kunden i svaret måste vara den Mimers skapade åt kontot.
        $customer = $remote['customer_id'] ?? null;

        if (! is_string($customer) || $locked->paddle_customer_id === null
            || ! hash_equals($locked->paddle_customer_id, $customer)) {
            PaddleAlarm::report('customer_mismatch', $ids);

            return;
        }

        $plan = $this->planFor($remote);

        if ($plan === null) {
            PaddleAlarm::report('unknown_price', $ids);

            return;
        }

        $status = self::STATUS_MAP[(string) ($remote['status'] ?? '')] ?? null;

        if ($status === null) {
            PaddleAlarm::report('unknown_status', $ids);

            return;
        }

        // En uppsägning som Mimers köat (radering, dödsfall, återbetalning)
        // går före Paddles svar tills Paddle hunnit avsluta: synken skriver
        // bara `cancelled` och väcker aldrig raden.
        $queued = $status !== 'cancelled' && QueuePaddleCancellation::exists($subscriptionId);

        if ($queued) {
            $status = 'cancelled';
        }

        $updatedAt = $this->time($remote['updated_at'] ?? null);

        if ($updatedAt === null) {
            PaddleAlarm::report('missing_updated_at', $ids);

            return;
        }

        $subscription = Subscription::query()
            ->where('account_id', $locked->getKey())
            ->lockForUpdate()
            ->first() ?? new Subscription;

        // Ett äldre svar skrivs aldrig över ett nyare.
        if ($subscription->paddle_updated_at !== null
            && $updatedAt->lt($subscription->paddle_updated_at)) {
            return;
        }

        // Ett avslutat abonnemang rör bara sin egen rad; en kod eller bonus
        // som kommit efteråt står kvar.
        if ($status === 'cancelled' && $subscription->exists && $subscription->external_ref !== $subscriptionId) {
            return;
        }

        $periodEnd = $queued
            ? Carbon::now()
            : ($status === 'cancelled'
            ? ($this->time($remote['canceled_at'] ?? null) ?? $this->time($remote['paused_at'] ?? null) ?? Carbon::now())
            : ($this->time(data_get($remote, 'current_billing_period.ends_at')) ?? Carbon::now()));

        $cancelsAt = ! $queued && data_get($remote, 'scheduled_change.action') === 'cancel'
            ? $this->time(data_get($remote, 'scheduled_change.effective_at'))
            : null;

        $wasPastDue = $subscription->exists && $subscription->status === 'past_due';

        $subscription->account_id = $locked->getKey();
        $subscription->plan_id = $plan->getKey();
        $subscription->status = $status;
        $subscription->current_period_end = $periodEnd;
        $subscription->cancels_at = $cancelsAt;
        $subscription->source = 'paid';
        $subscription->external_ref = $subscriptionId;
        $subscription->paddle_updated_at = $updatedAt;

        // ADR-0141: ett svar utan valuta lämnar kolumnen orörd.
        $currency = $remote['currency_code'] ?? null;

        if (is_string($currency) && strlen($currency) === 3) {
            $subscription->price_currency = strtoupper($currency);
        }

        $subscription->save();

        // Issue 2815: betalningen gick inte igenom — ett besked när statusen
        // går till `past_due`; avdubblingen tar fler händelser i samma period.
        if ($status === 'past_due' && ! $wasPastDue) {
            $subscription->setRelation('plan', $plan);
            $this->notify->paymentFailed($locked, $subscription);
        }

        if ($status === 'active') {
            // Rabattkoden gäller tills kontot har betalat en gång
            // (ADR-0086 § Tillägg 2026-12-30).
            $locked->discount_code = null;
            $locked->save();

            $this->wake($locked, $subscription, $plan);
        }

        if ($status === 'cancelled' && str_ends_with((string) $plan->code, '_founder')) {
            $locked->founder_price_until = $periodEnd->copy()->addMonths(3);
            $locked->save();
        }
    }

    /**
     * Ett skrivskyddat konto som betalar och ryms i planen öppnas. Ryms det
     * inte förblir det skrivskyddat och nedgraderingen går vidare.
     */
    private function wake(Account $account, Subscription $subscription, Plan $plan): void
    {
        if ($account->status !== 'read_only'
            || ! in_array($account->read_only_reason, ['payment_failed', 'over_quota'], true)) {
            return;
        }

        $limit = $plan->planLimit('storage_bytes');

        if (is_int($limit) && UsageCounter::usedBytes((int) $account->getKey()) > $limit) {
            return;
        }

        $account->status = 'active';
        $account->read_only_reason = null;
        $account->save();

        $subscription->grace_until = null;
        $subscription->save();
    }

    /**
     * Planen ur pris-id:t — första raden i abonnemanget som är ett av våra
     * priser. Okänt pris ger null.
     *
     * @param  array<string, mixed>  $remote
     */
    private function planFor(array $remote): ?Plan
    {
        $items = $remote['items'] ?? [];

        foreach (is_array($items) ? $items : [] as $item) {
            $priceId = data_get($item, 'price.id');
            $code = is_string($priceId) ? PaddleConfig::planCodeFor($priceId) : null;

            if ($code !== null) {
                return Plan::query()->where('code', $code)->first();
            }
        }

        return null;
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
