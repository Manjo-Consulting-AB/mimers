<?php

namespace App\Actions\Billing;

use App\Actions\Notification\CreateNotification;
use App\Models\Account;
use App\Models\Notification;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Besked om betalningen till kontots ägare och administratörer — issue 2815 ·
 * [[ADR-0139 Betalningen genom Paddle]]. Två typer: `subscription.renewing`
 * (minst en månad före förnyelsen, Villkoren § 7) och
 * `subscription.payment_failed` (när synken sätter `past_due`).
 *
 * Båda går i appen och som mejl och går inte att stänga av
 * (App\Support\Notification\NotificationPreferences). **Avdubblingen bär
 * abonnemangets ulid, mottagaren och periodens slut**: ett tillfälle ger ett
 * besked per person, hur många gånger jobbet eller synken än körs.
 */
class NotifySubscriptionPayment
{
    public function __construct(private readonly CreateNotification $createNotification) {}

    /**
     * Har alla mottagare redan fått förnyelsemejlet för den här perioden?
     * Jobbet frågar före det ringer Paddle.
     */
    public function renewalSent(Account $account, Subscription $subscription): bool
    {
        $recipients = $this->recipients($account);

        if ($recipients->isEmpty()) {
            return true;
        }

        foreach ($recipients as $recipient) {
            $key = $this->key(Notification::TYPE_SUBSCRIPTION_RENEWING, $subscription, $recipient);

            if (! Notification::query()->where('dedupe_key', $key)->exists()) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  int  $total  beloppet i minsta valutaenhet, inklusive skatt
     * @return int antalet notiser som skapades
     */
    public function renewing(Account $account, Subscription $subscription, int $total, string $currency): int
    {
        return $this->send(Notification::TYPE_SUBSCRIPTION_RENEWING, $account, $subscription, [
            'plan' => (string) $subscription->plan?->name,
            'renews_on' => $subscription->current_period_end->toDateString(),
            'total' => $total,
            'currency' => strtoupper($currency),
        ]);
    }

    /** @return int antalet notiser som skapades */
    public function paymentFailed(Account $account, Subscription $subscription): int
    {
        return $this->send(Notification::TYPE_SUBSCRIPTION_PAYMENT_FAILED, $account, $subscription, [
            'plan' => (string) $subscription->plan?->name,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function send(string $type, Account $account, Subscription $subscription, array $payload): int
    {
        $created = 0;

        foreach ($this->recipients($account) as $recipient) {
            $key = $this->key($type, $subscription, $recipient);
            $before = Notification::query()->where('dedupe_key', $key)->exists();

            $this->createNotification->handle(
                type: $type,
                account: $account,
                user: $recipient,
                payload: $payload,
                dedupeKey: $key,
            );

            if (! $before) {
                $created++;
            }
        }

        return $created;
    }

    private function key(string $type, Subscription $subscription, User $recipient): string
    {
        return "{$type}:{$subscription->ulid}:{$recipient->ulid}:{$subscription->current_period_end->getTimestamp()}";
    }

    /** @return Collection<int, User> */
    private function recipients(Account $account): Collection
    {
        return $account->users()->wherePivotIn('role', ['owner', 'admin'])->get();
    }
}
