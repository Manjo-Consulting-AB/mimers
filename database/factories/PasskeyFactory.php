<?php

namespace Database\Factories;

use App\Models\Passkey;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Passkey>
 */
class PasskeyFactory extends Factory
{
    protected $model = Passkey::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => 'Passkey '.fake()->unique()->numberBetween(1, 99999),
            'credential_id' => rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='),
            'public_key' => random_bytes(77),
            'sign_count' => 0,
            'transports' => ['internal'],
            'aaguid' => (string) Str::uuid(),
            'backup_eligible' => false,
            'last_used_at' => null,
        ];
    }
}
