<?php

namespace App\ErosAllure\Import;

use App\ErosAllure\Catalog\CategoryChoices;
use App\ErosAllure\GoogleShopping\Gtin;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Webkul\Core\Repositories\ChannelRepository;

class Payload
{
    /**
     * Normalize one portable capture without guessing unknown prices, stock or variant combinations.
     */
    public function normalize(array $input): array
    {
        Validator::make($input, [
            'gtin' => 'nullable|string', 'upc' => 'nullable|string', 'ean' => 'nullable|string',
            'variants' => 'sometimes|array', 'variants.*' => 'array',
            'variants.*.gtin' => 'nullable|string', 'variants.*.upc' => 'nullable|string', 'variants.*.ean' => 'nullable|string',
        ])->validate();
        $input['gtin'] = $this->barcode($input);

        foreach (($input['variants'] ?? []) as $index => $variant) {
            if (is_array($variant)) {
                $input['variants'][$index]['gtin'] = $this->barcode($variant);
            }
        }

        $url = $input['source_url'] ?? '';
        $parts = is_string($url) ? parse_url($url) : [];

        if (
            ! preg_match('/(?:^|\.)aliexpress\.(com|us)$/i', $parts['host'] ?? '')
            || ! preg_match('~/item/(\d{5,25})\.html~', $parts['path'] ?? '', $match)
            || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || isset($parts['user'])
            || isset($parts['port'])
        ) {
            throw ValidationException::withMessages(['source_url' => trans('erosallure-import.invalid-source')]);
        }

        $data = array_replace([
            'gtin' => '', 'brand' => '', 'mpn' => '', 'ai_description' => false, 'ai_title' => false,
            'name' => '', 'sku' => 'EA-AE-'.$match[1], 'currency' => '',
            'cost' => null, 'quantity' => null, 'shipping_cost' => 0, 'rate' => 1, 'weight' => 0,
            'description' => '', 'short_description' => '', 'meta_title' => '', 'meta_keywords' => '', 'meta_description' => '',
            'images' => [], 'options' => [], 'variants' => [], 'reviews' => [], 'specifications' => [],
            'reviewed' => false, 'formula' => '(cost + shipping) * rate * 2', 'rounding' => 'cent',
            'channel_id' => core()->getDefaultChannel()->id, 'locale' => core()->getDefaultLocaleCodeFromDefaultChannel(),
            'inventory_source_id' => null, 'attribute_family_id' => null, 'categories' => [], 'publish' => false,
        ], array_intersect_key($input, array_flip([
            'gtin', 'brand', 'mpn', 'ai_description', 'ai_title',
            'name', 'sku', 'currency', 'cost', 'quantity', 'shipping_cost', 'rate', 'weight', 'description', 'short_description',
            'meta_title', 'meta_keywords', 'meta_description', 'images', 'options', 'variants', 'reviews', 'specifications',
            'reviewed', 'formula', 'rounding', 'channel_id', 'locale', 'inventory_source_id', 'attribute_family_id', 'categories', 'publish',
        ])));
        $data['source_id'] = $match[1];
        $data['source_url'] = 'https://www.aliexpress.com/item/'.$match[1].'.html';
        $data['currency'] = strtoupper((string) $data['currency']);
        $data = Validator::make($data, $this->rules())->validate();
        $data['source_id'] = $match[1];
        $data['source_url'] = 'https://www.aliexpress.com/item/'.$match[1].'.html';
        $content = app(Content::class);
        $data['description'] = $content->sanitize($data['description']);
        $data['short_description'] = $content->sanitize($data['short_description']);

        foreach (['name', 'sku', 'meta_title', 'meta_keywords', 'meta_description'] as $field) {
            $data[$field] = trim(strip_tags($data[$field] ?? ''));
        }

        foreach ($data['options'] as $name) {
            if (in_array($name, ['__proto__', 'constructor', 'prototype'], true)) {
                throw ValidationException::withMessages(['options' => trans('erosallure-import.invalid-variants')]);
            }
        }

        $data['images'] = array_values(array_unique(array_map(function ($url) {
            if (! $safe = ImageFetcher::url($url)) {
                throw ValidationException::withMessages(['images' => trans('erosallure-import.image-host')]);
            }

            return $safe;
        }, $data['images'])));

        $combinations = [];
        $skus = [strtolower($data['sku'])];

        foreach ($data['variants'] as $index => &$variant) {
            $variant = array_replace(['shipping_cost' => $data['shipping_cost'], 'weight' => $data['weight'], 'image' => null, 'source_id' => '', 'sku' => $data['sku'].'-'.($index + 1)], $variant);
            $variant['attributes'] = array_map(fn ($value) => trim(strip_tags($value)), $variant['attributes']);
            $keys = array_keys($variant['attributes']);
            sort($keys);
            $expected = $data['options'];
            sort($expected);
            $canonical = $variant['attributes'];
            ksort($canonical);
            $combination = json_encode($canonical);

            if (
                $keys !== $expected
                || in_array($combination, $combinations, true)
                || in_array(strtolower($variant['sku']), $skus, true)
                || in_array('', $variant['attributes'], true)
            ) {
                throw ValidationException::withMessages(['variants' => trans('erosallure-import.invalid-variants')]);
            }

            if (! empty($variant['image']) && ! ImageFetcher::url($variant['image'])) {
                throw ValidationException::withMessages(['variants' => trans('erosallure-import.image-host')]);
            }

            $variant['image'] = empty($variant['image']) ? null : ImageFetcher::url($variant['image']);
            $combinations[] = $combination;
            $skus[] = strtolower($variant['sku']);
        }

        unset($variant);

        if ($data['variants'] && ! $data['options']) {
            throw ValidationException::withMessages(['options' => trans('erosallure-import.invalid-variants')]);
        }

        if (count($this->media($data)) > 60) {
            throw ValidationException::withMessages(['images' => trans('erosallure-import.image-limit')]);
        }

        return $data;
    }

    /**
     * Validate catalog readiness separately from editable incomplete captures.
     */
    public function ready(array $data): array
    {
        Validator::make($data, [
            'name' => 'required|string|max:255', 'currency' => 'required|regex:/^[A-Z]{3}$/',
            'reviewed' => 'accepted', 'inventory_source_id' => 'required|integer|exists:inventory_sources,id',
            'attribute_family_id' => 'required|integer|exists:attribute_families,id',
            'channel_id' => 'required|integer|exists:channels,id', 'locale' => 'required|exists:locales,code',
            'categories.*' => 'integer|exists:categories,id',
            'cost' => $data['options'] ? 'nullable|numeric|min:0' : 'required|numeric|min:0',
            'quantity' => $data['options'] ? 'nullable|integer|min:0' : 'required|integer|min:0',
            'variants' => $data['options'] ? 'required|array|min:1|max:200' : 'array|size:0',
            'variants.*.cost' => 'required|numeric|min:0', 'variants.*.quantity' => 'required|integer|min:0',
        ])->validate();

        $root = app(ChannelRepository::class)->findOrFail($data['channel_id'])->root_category_id;
        app(CategoryChoices::class)->validateSelection($data['categories'], $root, [], true);
        $prices = [];

        foreach ($data['variants'] ?: [$data] as $row) {
            $prices[] = app(PriceFormula::class)->calculate($data['formula'], [
                'cost' => $row['cost'], 'shipping' => $row['shipping_cost'], 'rate' => $data['rate'],
            ], $data['rounding']);
        }

        return $prices;
    }

    /**
     * Collect all gallery, description and variant images for resumable downloads.
     */
    public function media(array $data): array
    {
        return array_values(array_unique(array_filter(array_merge(
            $data['images'], array_column($data['variants'], 'image'),
            app(Content::class)->images($data['description']), app(Content::class)->images($data['short_description'])
        ))));
    }

    /**
     * Read the portable JSON envelope or a quoted CSV with JSON cells for nested data.
     */
    public function file(string $path, string $extension): array
    {
        if ($extension === 'json') {
            try {
                $decoded = json_decode(file_get_contents($path), true, 40, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw ValidationException::withMessages(['file' => trans('erosallure-import.invalid-file')]);
            }

            $rows = $decoded['products'] ?? (isset($decoded['source_url']) ? [$decoded] : $decoded);
        } else {
            $handle = fopen($path, 'r');
            $header = fgetcsv($handle, 0, ',', '"', '') ?: [];
            $header[0] = ltrim($header[0] ?? '', "\xEF\xBB\xBF");
            $rows = [];

            try {
                while (($line = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                    if ($line === [null]) {
                        continue;
                    }

                    if (count($line) !== count($header) || count($rows) >= 50) {
                        throw ValidationException::withMessages(['file' => trans('erosallure-import.invalid-file')]);
                    }

                    $row = array_combine($header, $line);

                    foreach (['images', 'options', 'variants', 'reviews', 'specifications', 'categories'] as $key) {
                        if (isset($row[$key])) {
                            $row[$key] = $row[$key] === '' ? [] : json_decode($row[$key], true, 30, JSON_THROW_ON_ERROR);
                        }
                    }

                    $row = array_filter($row, fn ($value) => $value !== '');
                    $rows[] = $row;
                }
            } catch (\JsonException) {
                throw ValidationException::withMessages(['file' => trans('erosallure-import.invalid-file')]);
            } finally {
                fclose($handle);
            }
        }

        if (
            ! is_array($rows)
            || count($rows) < 1
            || count($rows) > 50
        ) {
            throw ValidationException::withMessages(['file' => trans('erosallure-import.invalid-file')]);
        }

        return array_map(function ($row) {
            if (! is_array($row)) {
                throw ValidationException::withMessages(['file' => trans('erosallure-import.invalid-file')]);
            }

            $row['reviewed'] = false;
            $row['publish'] = false;

            return $this->normalize($row);
        }, $rows);
    }

    /**
     * Define strict size and type limits for untrusted supplier data.
     */
    protected function rules(): array
    {
        return [
            'gtin' => ['nullable', 'string', 'max:30', new Gtin], 'brand' => 'nullable|string|max:70', 'mpn' => 'nullable|string|max:70',
            'ai_description' => 'boolean', 'ai_title' => 'boolean',
            'variants.*.gtin' => ['nullable', 'string', 'max:30', new Gtin], 'variants.*.brand' => 'nullable|string|max:70', 'variants.*.mpn' => 'nullable|string|max:70',
            'name' => 'present|nullable|string|max:255', 'sku' => ['required', 'string', 'max:150', 'regex:/^[a-zA-Z0-9_.-]+$/'],
            'currency' => 'present|nullable|string|max:3', 'cost' => 'nullable|numeric|min:0|max:99999999',
            'quantity' => 'nullable|integer|min:0|max:1000000', 'shipping_cost' => 'numeric|min:0|max:999999',
            'rate' => 'numeric|min:0.000001|max:1000000', 'weight' => 'numeric|min:0|max:100000',
            'description' => 'present|nullable|string|max:200000', 'short_description' => 'present|nullable|string|max:5000',
            'meta_title' => 'present|nullable|string|max:255', 'meta_keywords' => 'present|nullable|string|max:255', 'meta_description' => 'present|nullable|string|max:500',
            'images' => 'array|max:20', 'images.*' => 'string|max:2048', 'options' => 'array|max:5', 'options.*' => 'string|distinct|min:1|max:80',
            'variants' => 'array|max:200', 'variants.*.source_id' => 'nullable|string|max:80',
            'variants.*.sku' => ['sometimes', 'required', 'string', 'max:180', 'regex:/^[a-zA-Z0-9_.-]+$/'],
            'variants.*.attributes' => 'required|array|min:1|max:5', 'variants.*.attributes.*' => 'required|string|max:150',
            'variants.*.cost' => 'present|nullable|numeric|min:0|max:99999999', 'variants.*.quantity' => 'present|nullable|integer|min:0|max:1000000',
            'variants.*.shipping_cost' => 'sometimes|numeric|min:0|max:999999', 'variants.*.weight' => 'sometimes|numeric|min:0|max:100000',
            'variants.*.image' => 'nullable|string|max:2048',
            'reviews' => 'array|max:100', 'reviews.*.name' => 'required|string|max:100', 'reviews.*.rating' => 'required|integer|min:1|max:5',
            'reviews.*.comment' => 'required|string|max:5000', 'reviews.*.title' => 'nullable|string|max:180',
            'specifications' => 'array|max:60', 'specifications.*' => 'string|max:500',
            'reviewed' => 'boolean', 'publish' => 'boolean', 'formula' => 'required|string|max:200', 'rounding' => 'in:cent,99',
            'channel_id' => 'integer', 'locale' => 'string|max:10', 'inventory_source_id' => 'nullable|integer', 'attribute_family_id' => 'nullable|integer',
            'categories' => 'array|max:30', 'categories.*' => 'integer',
        ];
    }

    /** Read the first supplied barcode, including CSV rows with an empty GTIN column. */
    private function barcode(array $row): string
    {
        foreach (['gtin', 'upc', 'ean'] as $field) {
            if (filled($row[$field] ?? null)) {
                return Gtin::normalize($row[$field]);
            }
        }

        return '';
    }
}
