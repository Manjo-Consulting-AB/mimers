<?php

namespace App\Actions\Billing;

use App\Exceptions\Api\ApiException;
use App\Models\Account;
use App\Models\Plan;
use App\Models\User;
use App\Support\Paddle\PaddleClient;
use App\Support\Paddle\PaddleConfig;
use App\Support\Paddle\PaddleException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;
use Throwable;

/**
 * Pro till Pro+ genom Paddle — [[ADR-0139 Betalningen genom Paddle]]
 * § Byten och avslut. Förhandsvisningen hämtar beloppet från Paddle; bytet
 * debiteras direkt och ändras inget om betalningen nekas. Slaget av pris
 * behålls: `pro_founder` blir `pro_plus_founder`.
 *
 * Uteblir svaret på bytet, eller blir det 5xx, kan betalningen ändå ha gått
 * igenom. Då avgör abonnemanget hos Paddle; bytet skickas aldrig om.
 */
class ChangePaddlePlan
{
    public function __construct(
        private readonly PaddleClient $client,
        private readonly ReadBillingState $state,
        private readonly SyncPaddleSubscription $sync,
    ) {}

    /**
     * @return array{amount: string, date: string, price: string}
     */
    public function preview(Account $account, User $user): array
    {
        [$target, $priceId, $subscriptionId] = $this->target($account, $user);

        try {
            $remote = $this->client->previewSubscription($subscriptionId, $this->changes($priceId));
        } catch (PaddleException) {
            throw ApiException::make('billing.unavailable', [], 503);
        }

        $locale = app()->getLocale();
        $currency = (string) (data_get($remote, 'update_summary.result.currency_code')
            ?? data_get($remote, 'currency_code') ?? $target->price_currency);
        $minor = data_get($remote, 'update_summary.result.amount')
            ?? data_get($remote, 'immediate_transaction.details.totals.grand_total')
            ?? '0';

        $endsAt = data_get($remote, 'current_billing_period.ends_at') ?? data_get($remote, 'next_billed_at');
        $date = is_string($endsAt) ? Carbon::parse($endsAt) : $account->subscription->current_period_end;

        return [
            'amount' => (string) Number::currency(((int) $minor) / 100, $currency, $locale),
            'date' => $date->copy()->locale($locale)->isoFormat('LL'),
            'price' => $this->yearlyPrice($account, $target, $remote, $locale),
        ];
    }

    /**
     * Priset för kommande år ([[ADR-0141 Priser i kronor och dollar]]): ur
     * Paddles svar, annars planens belopp i abonnemangets valuta, annars euro.
     *
     * @param  array<string, mixed>  $remote
     */
    private function yearlyPrice(Account $account, Plan $target, array $remote, string $locale): string
    {
        $total = data_get($remote, 'recurring_transaction_details.totals.total');
        $currency = data_get($remote, 'recurring_transaction_details.totals.currency_code')
            ?? data_get($remote, 'currency_code')
            ?? data_get($remote, 'update_summary.result.currency_code');

        if (is_numeric($total) && is_string($currency) && $currency !== '') {
            return (string) Number::currency(((int) $total) / 100, $currency, $locale);
        }

        $currency = (string) ($account->subscription->price_currency ?? $target->price_currency);
        $amount = $target->priceIn($currency);

        if ($amount === null) {
            $amount = (int) $target->price_amount;
            $currency = (string) $target->price_currency;
        }

        return (string) Number::currency($amount / 100, $currency, $locale);
    }

    public function handle(Account $account, User $user): void
    {
        [, $priceId, $subscriptionId] = $this->target($account, $user);

        try {
            $this->client->updateSubscription($subscriptionId, $this->changes($priceId));
        } catch (PaddleException $exception) {
            $status = $exception->status;

            if ($status >= 400 && $status < 500 && ! in_array($status, [401, 403, 404, 429], true)) {
                throw ApiException::make('billing.change_failed', [], 422);
            }

            $unknown = $status === 0 || $status >= 500;

            if (! $unknown || ! $this->hasPrice($subscriptionId, $priceId)) {
                throw ApiException::make('billing.unavailable', [], 503);
            }
        }

        try {
            $this->sync->handle($subscriptionId);
        } catch (Throwable) {
            // Betalningen har gått igenom; händelsen från Paddle och nattens
            // avstämning skriver planen om synken inte nådde fram nu.
        }
    }

    /** Har abonnemanget priset? Går det inte att hämta vet Mimers inte, och svaret är nej. */
    private function hasPrice(string $subscriptionId, string $priceId): bool
    {
        try {
            $remote = $this->client->subscription($subscriptionId);
        } catch (PaddleException) {
            return false;
        }

        return in_array($priceId, (array) data_get($remote, 'items.*.price.id'), true);
    }

    /**
     * @return array{0: Plan, 1: string, 2: string}
     */
    private function target(Account $account, User $user): array
    {
        $code = $this->state->changeTarget($user, $account);
        $plan = $code === null ? null : Plan::query()->where('code', $code)->first();
        $priceId = $code === null ? null : PaddleConfig::priceIdFor($code);
        $subscriptionId = $account->subscription?->external_ref;

        if ($plan === null || $priceId === null || ! is_string($subscriptionId)) {
            throw ApiException::make('billing.not_available', [], 403);
        }

        return [$plan, $priceId, $subscriptionId];
    }

    /**
     * @return array<string, mixed>
     */
    private function changes(string $priceId): array
    {
        return [
            'items' => [['price_id' => $priceId, 'quantity' => 1]],
            'proration_billing_mode' => 'prorated_immediately',
            'on_payment_failure' => 'prevent_change',
        ];
    }
}
