<?php

namespace App\Support;

/** 125000 → "One Lakh Twenty Five Thousand" */
class AmountInWords
{
    private const ONES = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];

    private const TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    /** "250.50" → "Two Hundred Fifty Rupees and Fifty Paise Only" */
    public static function money(string $amount): string
    {
        [$rupees, $paise] = array_map(intval(...), explode('.', $amount) + [1 => '0']);

        return self::of($rupees).' Rupees'.($paise ? ' and '.self::of($paise).' Paise' : '').' Only';
    }

    public static function of(int $number): string
    {
        if ($number === 0) {
            return 'Zero';
        }

        $words = [];

        foreach (['Crore' => 10000000, 'Lakh' => 100000, 'Thousand' => 1000, 'Hundred' => 100] as $name => $size) {
            if ($number >= $size) {
                $words[] = self::of(intdiv($number, $size)).' '.$name;
                $number %= $size;
            }
        }

        if ($number >= 20) {
            $words[] = self::TENS[intdiv($number, 10)];
            $number %= 10;
        }

        if ($number > 0) {
            $words[] = self::ONES[$number];
        }

        return implode(' ', $words);
    }
}
