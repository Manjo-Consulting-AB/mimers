<?php

namespace App\Support\Paddle;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Mimers tal med Paddles API ([[ADR-0139 Betalningen genom Paddle]]). Ett fel
 * blir PaddleException. Nyckeln, e-postadresser och svarets innehåll loggas
 * aldrig — bara metod, väg och statuskod.
 */
class PaddleClient
{
    private const TIMEOUT_SECONDS = 4;

    /** Bytet drar kortet innan Paddle svarar, och får därför vänta längre. */
    private const UPDATE_TIMEOUT_SECONDS = 30;

    /** @return array<string, mixed> */
    public function subscription(string $id): array
    {
        return $this->send('get', "/subscriptions/{$id}", ['include' => 'next_transaction']);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    public function updateSubscription(string $id, array $changes): array
    {
        return $this->send('patch', "/subscriptions/{$id}", $changes, self::UPDATE_TIMEOUT_SECONDS);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    public function previewSubscription(string $id, array $changes): array
    {
        return $this->send('patch', "/subscriptions/{$id}/preview", $changes);
    }

    /** @return array<string, mixed> */
    public function cancelSubscription(string $id, string $effectiveFrom = 'immediately'): array
    {
        return $this->send('post', "/subscriptions/{$id}/cancel", ['effective_from' => $effectiveFrom]);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function createTransaction(array $body): array
    {
        return $this->send('post', '/transactions', $body);
    }

    /** @return array<string, mixed> */
    public function transaction(string $id): array
    {
        return $this->send('get', "/transactions/{$id}");
    }

    /**
     * Justeringen (återbetalning, bestridning, kredit) med ett id, eller null
     * när ingen finns.
     *
     * @return array<string, mixed>|null
     */
    public function findAdjustment(string $id): ?array
    {
        $rows = $this->sendList('get', '/adjustments', ['id' => $id]);

        return $rows[0] ?? null;
    }

    /**
     * En transaktions justeringar, högst 50.
     *
     * @return list<array<string, mixed>>
     */
    public function adjustments(string $transactionId): array
    {
        return $this->sendList('get', '/adjustments', ['transaction_id' => $transactionId, 'per_page' => 50]);
    }

    /**
     * Kunden med en e-postadress, eller null när ingen finns.
     *
     * @return array<string, mixed>|null
     */
    public function findCustomer(string $email): ?array
    {
        $rows = $this->sendList('get', '/customers', ['email' => $email]);

        return $rows[0] ?? null;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function createCustomer(array $body): array
    {
        return $this->send('post', '/customers', $body);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function updateCustomer(string $id, array $body): array
    {
        return $this->send('patch', "/customers/{$id}", $body);
    }

    /**
     * @param  list<string>  $subscriptionIds
     * @return array<string, mixed>
     */
    public function createPortalSession(string $customerId, array $subscriptionIds = []): array
    {
        return $this->send('post', "/customers/{$customerId}/portal-sessions", [
            'subscription_ids' => $subscriptionIds,
        ]);
    }

    /**
     * Rabatten med en kod, eller null när ingen finns.
     *
     * @return array<string, mixed>|null
     */
    public function findDiscountByCode(string $code): ?array
    {
        $rows = $this->sendList('get', '/discounts', ['code' => $code]);

        return $rows[0] ?? null;
    }

    /**
     * Vad Paddle tar för priserna, med rabatt, utan att något skapas.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function pricingPreview(array $body): array
    {
        return $this->send('post', '/pricing-preview', $body);
    }

    /** @return array<string, mixed> */
    public function price(string $id): array
    {
        return $this->send('get', "/prices/{$id}");
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $data = [], int $timeout = self::TIMEOUT_SECONDS): array
    {
        $body = $this->response($method, $path, $data, $timeout);
        $result = $body['data'] ?? [];

        return is_array($result) ? $result : [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function sendList(string $method, string $path, array $data = []): array
    {
        $body = $this->response($method, $path, $data);
        $rows = $body['data'] ?? [];

        return is_array($rows) ? array_values($rows) : [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function response(string $method, string $path, array $data, int $timeout = self::TIMEOUT_SECONDS): array
    {
        try {
            $response = $this->request($timeout)->{$method}($path, $data === [] ? null : $data);
        } catch (ConnectionException) {
            Log::warning('paddle.unreachable', ['method' => $method, 'path' => $this->logPath($path)]);

            throw new PaddleException(0, 'unreachable');
        }

        if ($response->failed()) {
            $code = $response->json('error.code');
            $code = is_string($code) ? $code : null;

            Log::warning('paddle.error', [
                'method' => $method,
                'path' => $this->logPath($path),
                'status' => $response->status(),
                'code' => $code,
            ]);

            throw new PaddleException($response->status(), $code);
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    private function request(int $timeout): PendingRequest
    {
        return Http::baseUrl(PaddleConfig::baseUrl())
            ->withToken(PaddleConfig::apiKey())
            ->withHeaders(['Paddle-Version' => '1'])
            ->acceptJson()
            ->asJson()
            ->timeout($timeout);
    }

    /** Vägen utan id:n som kan peka ut en kund; id:n av Paddles slag är inte personuppgifter, men håll loggen kort. */
    private function logPath(string $path): string
    {
        return (string) preg_replace('/\/[a-z]{3,4}_[0-9a-z]+/', '/{id}', $path);
    }
}
