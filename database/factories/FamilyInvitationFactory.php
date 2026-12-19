<?php

namespace Database\Factories;

use App\Models\Account;
use App\Models\FamilyInvitation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Testverktyg för `family_invitation`. Standardtillståndet är en obesvarad
 * inbjudan som gäller i 14 dagar.
 *
 * @extends Factory<FamilyInvitation>
 */
class FamilyInvitationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'payer_account_id' => Account::factory(),
            'invited_by_user_id' => null,
            'email' => fake()->unique()->safeEmail(),
            'token_hash' => hash('sha256', Str::random(64)),
            'storage_cap_bytes' => null,
            'expires_at' => now()->addDays(14),
            'accepted_at' => null,
            'revoked_at' => null,
        ];
    }
}
