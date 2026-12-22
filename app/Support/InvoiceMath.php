<?php

namespace App\Support;

/** Invoice sums, in whole paise so nothing is lost to rounding. proforma.js does the same sums in the form. */
class InvoiceMath
{
    /** Half up, for whole numbers. */
    private static function divide(int $a, int $b): int
    {
        return intdiv($a + intdiv($b, 2), $b);
    }

    private static function hundredths(string|float|int $value): int
    {
        return (int) round((float) $value * 100);
    }

    /**
     * One line. Within a state CGST and SGST are each rounded by themselves, so they are always equal.
     *
     * @return array{amount: int, tax: int} paise
     */
    public static function line(string|float|int $quantity, string|float|int $rate, string|float|int $taxRate, bool $interstate): array
    {
        $amount = self::divide(self::hundredths($quantity) * self::hundredths($rate), 100);
        $percent = self::hundredths($taxRate);

        return ['amount' => $amount, 'tax' => $interstate ? self::divide($amount * $percent, 10000) : 2 * self::divide($amount * $percent, 20000)];
    }

    /**
     * The whole invoice. The discount comes off after tax and the result is rounded to a full rupee.
     *
     * @param  list<array{amount: int, tax: int}>  $lines
     * @return array{amount: int, tax: int, discount: int, round_off: int, net: int} paise
     */
    public static function total(array $lines, string|float|int $discount): array
    {
        $amount = array_sum(array_column($lines, 'amount'));
        $tax = array_sum(array_column($lines, 'tax'));
        $discount = self::hundredths($discount);
        $due = $amount + $tax - $discount;
        $net = $due < 0 ? $due : self::divide($due, 100) * 100;

        return ['amount' => $amount, 'tax' => $tax, 'discount' => $discount, 'round_off' => $net - $due, 'net' => $net];
    }

    /** 708000 → "7080.00" */
    public static function rupees(int $paise): string
    {
        return ($paise < 0 ? '-' : '').intdiv(abs($paise), 100).'.'.str_pad((string) (abs($paise) % 100), 2, '0', STR_PAD_LEFT);
    }
}
