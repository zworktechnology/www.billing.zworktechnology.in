<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Party;

/** The copies of the branch and customer that an invoice or receipt keeps, so it never changes after it was sent. */
class Letterhead
{
    /** @return array<string, ?string> */
    public static function seller(Branch $branch, bool $withTax): array
    {
        return [
            'name' => config('invoice.company'),
            'address' => self::address([$branch->address, $branch->city, Gstin::stateCode((string) $branch->state) ? $branch->state : null, $branch->pincode]),
            'gstin' => $withTax ? $branch->gstin : null,
            'pan' => $withTax && $branch->gstin ? substr($branch->gstin, 2, 10) : null,
            'phone' => $branch->phone,
            'email' => $branch->email,
            'signature' => $branch->signature,
        ];
    }

    /** @return array<string, ?string> */
    public static function buyer(Party $customer): array
    {
        return [
            'name' => ($customer->company_name ? 'M/s. ' : '').$customer->displayName(),
            'address' => self::address([$customer->address, $customer->city, $customer->state, $customer->pincode, $customer->country]),
            'gstin' => $customer->gstin,
            'supply' => self::placeOfSupply($customer),
        ];
    }

    /** "Tamil Nadu (33)". GST needs it on a tax invoice. */
    private static function placeOfSupply(Party $customer): ?string
    {
        if ($customer->isOverseas()) {
            return 'Outside India';
        }

        $code = $customer->gstin ? substr($customer->gstin, 0, 2) : Gstin::stateCode((string) $customer->state);

        return isset(Gstin::STATES[$code]) ? Gstin::STATES[$code]." ({$code})" : null;
    }

    /** @param  list<?string>  $parts */
    private static function address(array $parts): string
    {
        return implode(', ', array_filter(array_map(fn ($p) => trim((string) $p, " ,\t\n"), $parts)));
    }
}
