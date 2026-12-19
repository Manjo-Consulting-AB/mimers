<?php

namespace Database\Factories;

use App\Models\Account;
use App\Models\FamilyMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Testverktyg för `family_member`.
 *
 * @extends Factory<FamilyMember>
 */
class FamilyMemberFactory extends Factory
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
            'account_id' => Account::factory(),
            'storage_cap_bytes' => null,
            'joined_at' => now(),
        ];
    }
}
