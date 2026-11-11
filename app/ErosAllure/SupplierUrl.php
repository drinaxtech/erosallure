<?php

namespace App\ErosAllure;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SupplierUrl implements ValidationRule
{
    /**
     * Accept an absolute HTTP or HTTPS supplier URL without embedded credentials.
     */
    public static function normalize(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);
        $parts = parse_url($value);

        if (
            strlen($value) > 2048
            || ! filter_var($value, FILTER_VALIDATE_URL)
            || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || preg_match('/[\x00-\x20\x7F]/', $value)
        ) {
            return null;
        }

        return $value;
    }

    /**
     * Validate a supplier URL before the product is persisted.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (self::normalize($value) === null) {
            $fail(trans('erosallure.invalid-supplier-url'));
        }
    }
}
