<?php

namespace App\Support;

/**
 * GST identification numbers: 2-digit state code, 10-character PAN,
 * registration number, "Z" and a check character.
 */
class Gstin
{
    /** GST state codes. */
    public const STATES = [
        '01' => 'Jammu and Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh',
        '05' => 'Uttarakhand', '06' => 'Haryana', '07' => 'Delhi', '08' => 'Rajasthan', '09' => 'Uttar Pradesh',
        '10' => 'Bihar', '11' => 'Sikkim', '12' => 'Arunachal Pradesh', '13' => 'Nagaland', '14' => 'Manipur',
        '15' => 'Mizoram', '16' => 'Tripura', '17' => 'Meghalaya', '18' => 'Assam', '19' => 'West Bengal',
        '20' => 'Jharkhand', '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh', '24' => 'Gujarat',
        '26' => 'Dadra and Nagar Haveli and Daman and Diu', '27' => 'Maharashtra', '29' => 'Karnataka', '30' => 'Goa',
        '31' => 'Lakshadweep', '32' => 'Kerala', '33' => 'Tamil Nadu', '34' => 'Puducherry',
        '35' => 'Andaman and Nicobar Islands', '36' => 'Telangana', '37' => 'Andhra Pradesh', '38' => 'Ladakh',
        '97' => 'Other Territory',
    ];

    private const CHARS = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    /** Right shape, a real state and a correct check character. It does not prove the number is registered. */
    public static function isValid(string $gstin): bool
    {
        return preg_match('/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/D', $gstin) === 1
            && self::state($gstin) !== null
            && self::checkCharacter(substr($gstin, 0, 14)) === $gstin[14];
    }

    public static function state(string $gstin): ?string
    {
        return self::STATES[substr($gstin, 0, 2)] ?? null;
    }

    /** The GST code for a state name, ignoring case, spaces and "&". Null when the name isn't recognised. */
    public static function stateCode(string $name): ?string
    {
        $plain = fn (string $s) => preg_replace('/[^a-z]/', '', str_replace('&', 'and', mb_strtolower($s)));

        foreach (self::STATES as $code => $state) {
            if ($plain($state) === $plain($name)) {
                return (string) $code;
            }
        }

        return null;
    }

    private static function checkCharacter(string $first14): string
    {
        $sum = 0;

        foreach (str_split($first14) as $i => $char) {
            $product = strpos(self::CHARS, $char) * ($i % 2 === 0 ? 1 : 2);
            $sum += intdiv($product, 36) + $product % 36;
        }

        return self::CHARS[(36 - $sum % 36) % 36];
    }
}
