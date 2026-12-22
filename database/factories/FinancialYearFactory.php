<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\FinancialYear;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FinancialYear>
 */
class FinancialYearFactory extends Factory
{
    public function definition(): array
    {
        return ['branch_id' => Branch::factory()] + $this->yearOf(2026);
    }

    /** The year starting on 1 April of $start. */
    public function starting(int $start): static
    {
        return $this->state($this->yearOf($start));
    }

    private function yearOf(int $start): array
    {
        return [
            'code' => $start.'-'.substr((string) ($start + 1), -2),
            'starts_on' => "{$start}-04-01",
            'ends_on' => ($start + 1).'-03-31',
            'gst_scheme' => 'regular',
            'gst_filing' => 'monthly',
            'proforma_code' => 'PI',
            'tax_code' => 'ZW',
            'non_tax_code' => 'NT',
            'receipt_code' => 'PR',
        ];
    }
}
