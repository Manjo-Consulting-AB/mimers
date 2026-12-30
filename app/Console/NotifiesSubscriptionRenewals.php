<?php

namespace App\Console;

use App\Actions\Billing\NotifySubscriptionPayment;
use App\Models\Account;
use App\Models\Plan;
use App\Models\Subscription;
use App\Support\Paddle\PaddleClient;
use App\Support\Paddle\PaddleConfig;
use App\Support\Paddle\PaddleException;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mejlet före förnyelsen — issue 2815 · [[ADR-0139 Betalningen genom
 * Paddle]]. Villkoren § 7 lovar ett mejl minst en månad före varje
 * förnyelse.
 *
 * **Fönstret.** Ett `active` betalt abonnemang som inte är uppsagt och vars
 * `current_period_end` ligger högst 38 dagar bort. Beloppet hämtas ur
 * `next_transaction` hos Paddle, så att en rabatt syns. Svarar Paddle inte
 * försöker jobbet igen nästa natt; när 33 dagar återstår går mejlet ändå,
 * med planens pris i abonnemangets
 * valuta — då återstår fortfarande mer än en månad.
 *
 * En kod, en bonus och en intern plan har aldrig `source = 'paid'` och ger
 * inget mejl. Ett fel för ett abonnemang stoppar inte de andra.
 *
 * Schemaläggs i routes/console.php med `Schedule::call`, aldrig
 * `Schedule::command` — se AGENTS.md § Subprocesser i driftmiljön.
 */
class NotifiesSubscriptionRenewals
{
    /** Hur många dagar före förnyelsen jobbet börjar försöka. */
    public const WINDOW_DAYS = 38;

    /** Då går mejlet med planens pris även om Paddle inte svarar. */
    public const FALLBACK_DAYS = 33;

    public function __construct(
        private readonly NotifySubscriptionPayment $notify,
        private readonly PaddleClient $client,
    ) {}

    /** @return int antalet abonnemang som fick ett besked */
    public function handle(): int
    {
        $sent = 0;

        Subscription::query()
            ->where('source', 'paid')
            ->where('status', 'active')
            ->whereNull('cancels_at')
            ->whereRaw('SUBSTR(external_ref, 1, 4) = ?', ['sub_'])
            ->where('current_period_end', '>', now())
            ->where('current_period_end', '<=', now()->addDays(self::WINDOW_DAYS))
            ->with(['plan', 'account'])
            ->orderBy('id')
            ->each(function (Subscription $subscription) use (&$sent): void {
                try {
                    if ($this->process($subscription)) {
                        $sent++;
                    }
                } catch (Throwable $e) {
                    Log::warning('subscription_renewal.notify_failed', [
                        'subscription_ulid' => $subscription->ulid,
                        'exception' => $e->getMessage(),
                    ]);
                }
            });

        return $sent;
    }

    private function process(Subscription $subscription): bool
    {
        $account = $subscription->account;

        if (! $account instanceof Account || $subscription->plan === null) {
            return false;
        }

        if ($this->notify->renewalSent($account, $subscription)) {
            return false;
        }

        $price = $this->paddlePrice($subscription);

        if ($price === false) {
            return false;
        }

        if ($price === null) {
            if ($subscription->current_period_end->greaterThan(now()->addDays(self::FALLBACK_DAYS))) {
                return false;
            }

            $price = $this->planPrice($subscription->plan, $subscription);
        }

        return $this->notify->renewing($account, $subscription, $price['total'], $price['currency']) > 0;
    }

    /**
     * Planens pris i abonnemangets valuta, och i euro när beloppet saknas
     * ([[ADR-0141 Priser i kronor och dollar]]).
     *
     * @return array{total: int, currency: string}
     */
    private function planPrice(Plan $plan, Subscription $subscription): array
    {
        $currency = $subscription->price_currency ?? (string) $plan->price_currency;
        $total = $plan->priceIn($currency);

        return $total === null
            ? ['total' => (int) $plan->price_amount, 'currency' => (string) $plan->price_currency]
            : ['total' => $total, 'currency' => $currency];
    }

    /**
     * Beloppet Paddle drar vid nästa förnyelse. `null` när Paddle inte svarar
     * eller saknar nästa transaktion; `false` när Paddle säger att
     * abonnemanget inte förnyas.
     *
     * @return array{total: int, currency: string}|null|false
     */
    private function paddlePrice(Subscription $subscription): array|null|false
    {
        if (! PaddleConfig::enabled()) {
            return null;
        }

        try {
            $remote = $this->client->subscription((string) $subscription->external_ref);
        } catch (PaddleException) {
            return null;
        }

        if (data_get($remote, 'scheduled_change.action') === 'cancel'
            || ! in_array($remote['status'] ?? null, ['active', 'trialing'], true)) {
            return false;
        }

        $totals = data_get($remote, 'next_transaction.details.totals');
        $total = is_array($totals) ? ($totals['grand_total'] ?? $totals['total'] ?? null) : null;
        $currency = is_array($totals) ? ($totals['currency_code'] ?? null) : null;
        $currency ??= data_get($remote, 'next_transaction.currency_code') ?? data_get($remote, 'currency_code');

        if (! is_numeric($total) || ! is_string($currency) || $currency === '') {
            return null;
        }

        return ['total' => (int) $total, 'currency' => $currency];
    }
}
