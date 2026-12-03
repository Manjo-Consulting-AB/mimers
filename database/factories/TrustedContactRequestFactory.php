<?php

namespace Database\Factories;

use App\Models\TrustedContact;
use App\Models\TrustedContactRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Testverktyg för `trusted_contact_request`. Produktionen går alltid genom
 * App\Actions\TrustedContact\RequestTrustedContactAccess, som äger
 * tvåfaktorskravet, cooldownen och den enda öppna begäran. Fabriken skapar
 * därför en rad utan de prövningarna.
 *
 * Standardtillståndet är en `pending` begäran som förfaller om 30 dagar.
 *
 * @extends Factory<TrustedContactRequest>
 */
class TrustedContactRequestFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'trusted_contact_id' => TrustedContact::factory(),
            'status' => TrustedContactRequest::STATUS_PENDING,
            'requested_at' => now(),
            'due_at' => now()->addDays(30),
            'last_reminded_at' => null,
            'decided_at' => null,
            'executed_at' => null,
        ];
    }

    /**
     * En begäran vars väntetid löpt ut.
     */
    public function due(): static
    {
        return $this->state(fn (array $attributes): array => [
            'requested_at' => now()->subDays(30),
            'due_at' => now()->subMinute(),
        ]);
    }

    /**
     * En nekad begäran, med beslutstiden satt.
     */
    public function rejected(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => TrustedContactRequest::STATUS_REJECTED,
            'decided_at' => now(),
        ]);
    }

    /**
     * En verkställd begäran.
     */
    public function executed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => TrustedContactRequest::STATUS_EXECUTED,
            'executed_at' => now(),
        ]);
    }

    /**
     * En begäran som fastnat på kontaktens kvot.
     */
    public function blocked(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => TrustedContactRequest::STATUS_BLOCKED_BY_QUOTA,
            'requested_at' => now()->subDays(30),
            'due_at' => now()->subMinute(),
        ]);
    }
}
