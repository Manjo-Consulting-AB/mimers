<?php

namespace Database\Factories;

use App\Models\Account;
use App\Models\TrustedContact;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Testverktyg för `trusted_contact`. Produktionen går alltid genom
 * App\Actions\TrustedContact\AddTrustedContact, som äger token, tak och
 * transferregel. Fabriken skapar därför en rad utan inbjudans token om inte
 * testet uttryckligen sätter ett.
 *
 * Standardtillståndet är en levande kontakt med `read` och omfånget `all`,
 * utan accepterad person — alltså en väntande inbjudan.
 *
 * @extends Factory<TrustedContact>
 */
class TrustedContactFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'account_id' => Account::factory(),
            'contact_user_id' => null,
            'email' => fake()->unique()->safeEmail(),
            'token_hash' => hash('sha256', Str::random(64)),
            'scope' => TrustedContact::SCOPE_ALL,
            'permission' => TrustedContact::PERMISSION_READ,
            'wait_days' => 30,
            'accepted_at' => null,
            'revoked_at' => null,
        ];
    }

    /**
     * En accepterad kontakt: personen finns och inbjudningsraderna är
     * nollade, precis som AcceptTrustedContactInvitation lämnar dem.
     */
    public function accepted(User $user): static
    {
        return $this->state(fn (array $attributes): array => [
            'contact_user_id' => $user->id,
            'email' => null,
            'token_hash' => null,
            'accepted_at' => now(),
        ]);
    }

    /**
     * En återkallad kontakt.
     */
    public function revoked(): static
    {
        return $this->state(fn (array $attributes): array => [
            'revoked_at' => now(),
        ]);
    }
}
