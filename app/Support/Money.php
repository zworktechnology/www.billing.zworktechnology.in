<?php

namespace App\Support;

class Money
{
    /** 12345678.5 → "₹1,23,45,678.50" */
    public static function inr(string|float|int $amount): string
    {
        [$whole, $paise] = explode('.', number_format(abs((float) $amount), 2, '.', ''));
        $whole = preg_replace('/(?<=\d)(?=(\d{2})+\d{3}$)/', ',', $whole);
        $whole = preg_replace('/(?<=\d)(?=\d{3}$)/', ',', $whole);

        return ((float) $amount < 0 ? '-' : '').'₹'.$whole.'.'.$paise;
    }
}
