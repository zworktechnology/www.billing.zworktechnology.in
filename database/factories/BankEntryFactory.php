<?php

namespace Database\Factories;

use App\Models\BankAccount;
use App\Models\BankEntry;
use App\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BankEntry>
 */
class BankEntryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'bank_account_id' => BankAccount::factory(),
            'branch_id' => Branch::factory(),
            'entry_date' => today(),
            'direction' => 'in',
            'amount' => 1000,
            'category' => 'other',
        ];
    }

    public function out(): static
    {
        return $this->state(['direction' => 'out']);
    }
}
