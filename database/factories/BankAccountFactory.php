<?php

namespace Database\Factories;

use App\Models\BankAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BankAccount>
 */
class BankAccountFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'type' => 'current',
            'bank_name' => 'HDFC Bank',
            'opening_balance' => 0,
            'opening_date' => today()->subYear(),
        ];
    }
}
