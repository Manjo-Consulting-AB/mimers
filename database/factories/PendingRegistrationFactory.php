<?php

namespace Database\Factories;

use App\Models\PendingRegistration;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<PendingRegistration>
 */
class PendingRegistrationFactory extends Factory
{
    /**
     * Koden är 123456 och tokenet är en färsk slump vars hash lagras; hjälparen
     * i proven känner till klartexten genom att sätta `token_hash` själv.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'email' => mb_strtolower(fake()->unique()->safeEmail()),
            'name' => fake()->name(),
            'password_hash' => Hash::make('giltigt-losenord'),
            'voucher_code' => null,
            'invitation_token' => null,
            'terms_accepted_at' => now(),
            'registration_ip' => '203.0.113.7',
            'locale' => null,
            'token_hash' => hash('sha256', Str::random(64)),
            'code_hash' => Hash::make('123456'),
            'attempts' => 0,
            'sent_count' => 1,
            'last_sent_at' => now(),
            'expires_at' => now()->addHour(),
        ];
    }
}
