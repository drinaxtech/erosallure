<?php

namespace App\ErosAllure\GoogleShopping;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class Gtin implements ValidationRule
{
    public const ATTRIBUTES = ['gtin', 'upc', 'ean', 'gtin12', 'gtin13', 'gtin14', 'gtin8'];

    /** Append the GS1 modulo-10 check digit to an eleven-digit UPC body. */
    public static function upc(string $body): string
    {
        if (! preg_match('/^[0-9]{11}$/D', $body)) {
            throw new \InvalidArgumentException('A UPC body requires eleven digits.');
        }

        return $body.self::checkDigit($body);
    }

    /** Calculate the GS1 check digit from the rightmost body digit. */
    private static function checkDigit(string $body): int
    {
        $sum = 0;

        foreach (str_split(strrev($body)) as $index => $digit) {
            $sum += (int) $digit * ($index % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10;
    }

    /**
     * Preserve leading zeros while removing permitted barcode separators.
     */
    public static function normalize(mixed $value): string
    {
        if (! is_string($value) && ! is_int($value)) {
            return '';
        }

        return preg_replace('/[\s-]+/', '', (string) ($value ?? ''));
    }

    /**
     * Check GS1 lengths and check digits without claiming registry verification.
     */
    public static function valid(mixed $value): bool
    {
        $value = self::normalize($value);

        if (! preg_match('/^(?:\d{8}|\d{12}|\d{13}|\d{14})$/D', $value) || preg_match('/^0+$/', $value)) {
            return false;
        }

        return self::checkDigit(substr($value, 0, -1)) === (int) substr($value, -1);
    }

    /**
     * Reject invalid supplied identifiers without inventing replacements.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (filled($value) && ! self::valid($value)) {
            $fail(trans('erosallure-google.invalid-gtin'));
        }
    }

    /**
     * Exclude restricted-circulation and coupon ranges from Merchant Center submissions.
     */
    public static function merchantEligible(mixed $value): bool
    {
        $value = self::normalize($value);
        $prefix = strlen($value) === 14 ? substr($value, 1) : (strlen($value) === 12 ? '0'.$value : $value);

        return self::valid($value) && ! preg_match('/^(?:02|04|2|05|98|99)/', $prefix);
    }
}
