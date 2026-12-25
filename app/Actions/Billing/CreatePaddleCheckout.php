<?php

namespace App\Actions\Billing;

use App\Exceptions\Api\ApiException;
use App\Models\Account;
use App\Models\PaddleCheckout;
use App\Models\Plan;
use App\Models\User;
use App\Support\Paddle\PaddleClient;
use App\Support\Paddle\PaddleConfig;
use App\Support\Paddle\PaddleException;
use App\Support\Plan\FounderPrice;
use Illuminate\Support\Facades\DB;

/**
 * Skapar köpet hos Paddle — [[ADR-0139 Betalningen genom Paddle]] § Köpet.
 * Servern väljer pris, kund och konto; det enda som kommer utifrån är planens
 * kod och en rabattkod. Webbläsaren får bara transaktionens id.
 *
 * Ett Paddle-fel blir `billing.unavailable` (503) och ingenting sparas:
 * kundens id och `paddle_checkout` skrivs först när transaktionen finns.
 */
class CreatePaddleCheckout
{
    public function __construct(
        private readonly PaddleClient $client,
        private readonly ReadUpgradeOffer $offer,
    ) {}

    /**
     * @return array{transactionId: string, discountUnknown: bool}
     */
    public function handle(Account $account, User $user, string $planCode, ?string $discountCode): array
    {
        if (! in_array($planCode, ReadUpgradeOffer::PLAN_CODES, true) || ! $this->offer->canPurchase($user, $account)) {
            throw ApiException::make('billing.not_available', [], 403);
        }

        if ($user->email_verified_at === null) {
            throw ApiException::make('billing.not_available', [], 403);
        }

        $purchased = FounderPrice::appliesTo($account) ? $planCode.'_founder' : $planCode;
        $priceId = PaddleConfig::priceIdFor($purchased);
        $plan = Plan::query()->where('code', $purchased)->first();

        if ($priceId === null || $plan === null) {
            throw ApiException::make('billing.unavailable', [], 503);
        }

        try {
            $customerId = $account->paddle_customer_id ?? $this->resolveCustomer($account, $user);
            [$discountId, $discountUnknown] = $this->resolveDiscount($discountCode);

            $body = [
                'items' => [['price_id' => $priceId, 'quantity' => 1]],
                'customer_id' => $customerId,
                'custom_data' => ['mimers_account_ulid' => $account->ulid],
            ];

            if ($discountId !== null) {
                $body['discount_id'] = $discountId;
            }

            try {
                $transaction = $this->client->createTransaction($body);
            } catch (PaddleException $e) {
                if ($discountId === null || ! $this->mayBeTheDiscount($e)) {
                    throw $e;
                }

                // Ett enda nytt försök, utan rabatten.
                unset($body['discount_id']);
                $discountUnknown = true;
                $transaction = $this->client->createTransaction($body);
            }
        } catch (PaddleException) {
            throw ApiException::make('billing.unavailable', [], 503);
        }

        $transactionId = $transaction['id'] ?? null;

        if (! is_string($transactionId) || $transactionId === '') {
            throw ApiException::make('billing.unavailable', [], 503);
        }

        DB::transaction(function () use ($account, $user, $plan, $customerId, $transactionId): void {
            if ($account->paddle_customer_id === null) {
                $account->paddle_customer_id = $customerId;
                $account->save();
            }

            PaddleCheckout::query()->create([
                'account_id' => $account->id,
                'plan_id' => $plan->id,
                'user_id' => $user->id,
                'transaction_id' => $transactionId,
            ]);
        });

        return ['transactionId' => $transactionId, 'discountUnknown' => $discountUnknown];
    }

    /**
     * Kunden hos Paddle för användarens bekräftade adress. Hör kunden redan
     * till ett annat Mimers-konto nekas köpet; annan `custom_data` behålls.
     *
     * @throws PaddleException
     */
    private function resolveCustomer(Account $account, User $user): string
    {
        $customer = $this->client->findCustomer((string) $user->email);

        if ($customer === null) {
            $created = $this->client->createCustomer([
                'email' => (string) $user->email,
                'custom_data' => ['mimers_account_ulid' => $account->ulid],
            ]);

            return $this->customerId($created);
        }

        $id = $this->customerId($customer);

        $custom = $customer['custom_data'] ?? null;
        $custom = is_array($custom) ? $custom : [];
        $owner = $custom['mimers_account_ulid'] ?? null;

        $takenByOther = Account::query()
            ->where('paddle_customer_id', $id)
            ->whereKeyNot($account->getKey())
            ->exists();

        if ($takenByOther || (is_string($owner) && $owner !== '' && $owner !== $account->ulid)) {
            throw ApiException::make('billing.customer_conflict', [], 409);
        }

        if ($owner !== $account->ulid) {
            $this->client->updateCustomer($id, [
                'custom_data' => [...$custom, 'mimers_account_ulid' => $account->ulid],
            ]);
        }

        return $id;
    }

    /**
     * @param  array<string, mixed>  $customer
     */
    private function customerId(array $customer): string
    {
        $id = $customer['id'] ?? null;

        if (! is_string($id) || $id === '') {
            throw new PaddleException(0, 'invalid_customer');
        }

        return $id;
    }

    /**
     * En utgången kod, eller en som inte gäller planen, är fortfarande `active`
     * hos Paddle och nekas först av transaktionen. Statusen avgör, inte en
     * lista med felkoder. 401, 403 och 429 handlar om Mimers, inte om koden.
     */
    private function mayBeTheDiscount(PaddleException $e): bool
    {
        return $e->status >= 400 && $e->status < 500 && ! in_array($e->status, [401, 403, 429], true);
    }

    /**
     * En kod Paddle inte känner till nekas inte: köpet öppnas utan den.
     *
     * @return array{0: string|null, 1: bool}
     *
     * @throws PaddleException
     */
    private function resolveDiscount(?string $code): array
    {
        if ($code === null || trim($code) === '') {
            return [null, false];
        }

        $discount = $this->client->findDiscountByCode(trim($code));
        $id = $discount['id'] ?? null;

        if ($discount === null || ! is_string($id) || ($discount['status'] ?? 'active') !== 'active') {
            return [null, true];
        }

        return [$id, false];
    }
}
