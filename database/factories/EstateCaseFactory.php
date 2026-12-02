<?php

namespace Database\Factories;

use App\Models\EstateCase;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Testverktyg för estate_case — produktionen går ALLTID genom
 * App\Actions\Estate\OpenEstateCase, som sätter referens, status och
 * mottagningsdag. Ett test som skapar ett ärende med fabriken bevisar
 * ingenting om intaget; det bevisas genom att köra kommandot eller actionen.
 *
 * Fabriken finns för proven som behöver ett ärende att läsa, koppla eller
 * anteckna, och där vägen dit inte är det som prövas. Standardtillståndet är
 * ett mottaget ärende utan konto- och personkoppling.
 *
 * @extends Factory<EstateCase>
 */
class EstateCaseFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference' => EstateCase::newReference(),
            'account_id' => null,
            'user_id' => null,
            'status' => EstateCase::STATUS_RECEIVED,
            'requester_name' => fake()->name(),
            'requester_email' => fake()->safeEmail(),
            'jurisdiction' => null,
            'death_document' => null,
            'authority_document' => null,
            'death_verified_at' => null,
            'authority_verified_at' => null,
            'objection_at' => null,
            'received_at' => now(),
            'closed_at' => null,
        ];
    }
}
