<?php

namespace App\Actions\Billing;

use App\Exceptions\Api\ApiException;
use App\Models\Account;
use App\Models\User;
use App\Support\Paddle\PaddleClient;
use App\Support\Paddle\PaddleException;

/**
 * Skapar en portalsession hos Paddle för kontots egen kund — [[ADR-0139
 * Betalningen genom Paddle]] § Byten och avslut. Adressen returneras och
 * sparas eller loggas aldrig.
 */
class CreatePaddlePortalSession
{
    public function __construct(
        private readonly PaddleClient $client,
        private readonly ReadBillingState $state,
    ) {}

    public function handle(Account $account, User $user): string
    {
        if (! $this->state->canOpenPortal($user, $account)) {
            throw ApiException::make('billing.not_available', [], 403);
        }

        $subscription = $account->subscription;
        $ids = $subscription !== null && $subscription->source === 'paid'
            && $subscription->isCurrent() && is_string($subscription->external_ref)
            ? [$subscription->external_ref] : [];

        try {
            $session = $this->client->createPortalSession((string) $account->paddle_customer_id, $ids);
        } catch (PaddleException) {
            throw ApiException::make('billing.unavailable', [], 503);
        }

        $url = data_get($session, 'urls.general.overview');
        $host = is_string($url) ? parse_url($url, PHP_URL_HOST) : null;

        if (! is_string($host) || ! str_starts_with((string) $url, 'https://')
            || ! ($host === 'paddle.com' || str_ends_with($host, '.paddle.com'))) {
            throw ApiException::make('billing.unavailable', [], 503);
        }

        return $url;
    }
}
