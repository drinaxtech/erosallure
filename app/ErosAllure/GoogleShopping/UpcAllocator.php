<?php

namespace App\ErosAllure\GoogleShopping;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Webkul\Product\Contracts\Product;

class UpcAllocator
{
    /** Check the licensed UPC prefix format and bounds of the unused block reserved by the merchant. */
    public function validateRange(array $settings): void
    {
        if (empty($settings['upc_enabled'])) {
            return;
        }

        $prefix = (string) ($settings['upc_prefix'] ?? '');
        $first = $settings['upc_first'] ?? null;
        $last = $settings['upc_last'] ?? null;

        if (! preg_match('/^[0-9]{6,10}$/D', $prefix)
            || ! Gtin::merchantEligible(Gtin::upc(str_pad($prefix, 11, '0')))
            || ! ctype_digit((string) $first) || ! ctype_digit((string) $last)
            || (int) $last < (int) $first || (int) $last >= 10 ** (11 - strlen($prefix))) {
            throw ValidationException::withMessages(['upc_prefix' => trans('erosallure-catalog.range-invalid')]);
        }
    }

    /** Count unused slots ahead of the cursor. Existing supplier barcodes may occupy some slots. */
    public function remainingReferences(array $settings): ?int
    {
        if (empty($settings['upc_enabled'])) {
            return null;
        }

        $next = DB::table('ea_upc_sequences')->where('prefix', $settings['upc_prefix'])->value('next_reference');

        return max(0, (int) $settings['upc_last'] - max((int) $next, (int) $settings['upc_first']) + 1);
    }

    /** Serialize per prefix, preserve leading zeros and never reissue retired assignments. */
    public function assign(Product $product, array $settings): ?string
    {
        if (empty($settings['upc_enabled'])) {
            return null;
        }

        $this->validateRange($settings);
        $prefix = (string) $settings['upc_prefix'];

        return DB::transaction(function () use ($product, $settings, $prefix) {
            DB::table('ea_upc_sequences')->insertOrIgnore(['prefix' => $prefix, 'next_reference' => $settings['upc_first']]);
            $sequence = DB::table('ea_upc_sequences')->where('prefix', $prefix)->lockForUpdate()->first();
            $existing = DB::table('ea_upc_assignments')->where('product_id', $product->id)->value('gtin');

            if ($existing) {
                return $existing;
            }

            $first = max($sequence->next_reference, (int) $settings['upc_first']);
            $last = (int) $settings['upc_last'];

            for ($reference = $first; $reference <= $last; $reference++) {
                $gtin = Gtin::upc($prefix.str_pad((string) $reference, 11 - strlen($prefix), '0', STR_PAD_LEFT));

                if ($this->inUse($gtin, $settings['attribute_map']['gtin'] ?? null)) {
                    continue;
                }

                DB::table('ea_upc_assignments')->insert(['gtin' => $gtin, 'product_id' => $product->id, 'sku' => $product->sku, 'created_at' => now()]);
                DB::table('ea_upc_sequences')->where('prefix', $prefix)->update(['next_reference' => $reference + 1]);

                return $gtin;
            }

            if ($first <= $last) {
                DB::table('ea_upc_sequences')->where('prefix', $prefix)->update(['next_reference' => $last + 1]);
            }

            return null;
        }, 3);
    }

    /** Check equivalent GTIN widths in local catalog data as well as the allocation ledger. */
    private function inUse(string $gtin, ?string $mapped): bool
    {
        $forms = [$gtin, '0'.$gtin, '00'.$gtin];
        if (str_starts_with($gtin, '0000')) {
            $forms[] = substr($gtin, 4);
        }

        return DB::table('ea_upc_assignments')->where('gtin', $gtin)->exists()
            || DB::table('ea_google_products')->whereIn('gtin', $forms)->exists()
            || DB::table('product_attribute_values as pav')->join('attributes as a', 'a.id', '=', 'pav.attribute_id')
                ->whereIn('a.code', array_filter(array_merge(Gtin::ATTRIBUTES, [$mapped])))
                ->where(function ($query) use ($forms) {
                    $query->whereIn(DB::raw("REPLACE(REPLACE(pav.text_value, '-', ''), ' ', '')"), $forms);
                    if ((int) $forms[0] <= 2147483647) {
                        $query->orWhere('pav.integer_value', (int) $forms[0]);
                    }
                })->exists();
    }
}
