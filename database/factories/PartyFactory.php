<?php

namespace Database\Factories;

use App\Models\Party;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Party>
 */
class PartyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'type' => 'customer',
            'number' => fn (array $a) => Party::nextNumber($a['type']),
            'kind' => 'business',
            'name' => fake()->name(),
            'company_name' => fake()->company(),
            'mobile' => '9'.fake()->numerify('#########'),
            'gst_treatment' => 'unregistered',
            'state' => 'Tamil Nadu',
        ];
    }

    public function vendor(): static
    {
        return $this->state(['type' => 'vendor']);
    }
}
