<?php

namespace App\Actions\Billing;

use App\Models\Account;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Paddle\PaddleConfig;

/**
 * Avsnittet *Billing* på plansidan och länken på profilsidan —
 * [[ADR-0139 Betalningen genom Paddle]] § Byten och avslut. Ren läsning.
 *
 * Portalen visas för den som får hantera betalningen när kontot har en kund,
 * också efter att abonnemanget tagit slut (kvittona). Bytesknappen kräver ett
 * `active` abonnemang på Pro som inte är uppsagt.
 */
class ReadBillingState
{
    /** Pro blir Pro+ med samma slags pris. */
    public const UPGRADE_TARGETS = ['pro' => 'pro_plus', 'pro_founder' => 'pro_plus_founder'];

    /** Får användaren öppna portalen för kontot? */
    public function canOpenPortal(User $user, Account $account): bool
    {
        return PaddleConfig::enabled()
            && $account->paddle_customer_id !== null
            && $user->can('manageBilling', $account);
    }

    /** Plankoden Pro+ som abonnemanget kan bytas till, eller null. */
    public function changeTarget(User $user, Account $account): ?string
    {
        if (! PaddleConfig::enabled() || ! $user->can('manageBilling', $account)) {
            return null;
        }

        $subscription = $this->paidSubscription($account);

        if ($subscription === null || $subscription->status !== 'active' || $subscription->cancels_at !== null) {
            return null;
        }

        return self::UPGRADE_TARGETS[(string) $subscription->plan?->code] ?? null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function handle(User $user, Account $account): ?array
    {
        $portal = $this->canOpenPortal($user, $account);
        $subscription = $this->paidSubscription($account);

        if (! $portal && ! ($subscription !== null && $this->changeTarget($user, $account) !== null)) {
            return null;
        }

        $state = null;
        $date = null;

        if ($subscription !== null && $subscription->isCurrent()) {
            if ($subscription->status === 'past_due') {
                $state = 'past_due';
            } elseif ($subscription->cancels_at !== null) {
                $state = 'ends';
                $date = $subscription->cancels_at;
            } else {
                $state = 'renews';
                $date = $subscription->current_period_end;
            }
        }

        $code = (string) $subscription?->plan?->code;

        return [
            'portal' => $portal,
            'state' => $state,
            'planCode' => $code,
            'dateLabel' => $date?->copy()->locale(app()->getLocale())->isoFormat('LL'),
            'canChange' => $this->changeTarget($user, $account) !== null,
            'downgradeHint' => str_starts_with($code, 'pro_plus') && $state !== null,
        ];
    }

    private function paidSubscription(Account $account): ?Subscription
    {
        $subscription = $account->subscription;

        if ($subscription === null || $subscription->source !== 'paid'
            || ! is_string($subscription->external_ref) || ! str_starts_with($subscription->external_ref, 'sub_')) {
            return null;
        }

        return $subscription;
    }
}
