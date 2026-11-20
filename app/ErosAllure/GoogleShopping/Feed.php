<?php

namespace App\ErosAllure\GoogleShopping;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Category\Repositories\CategoryRepository;
use Webkul\Core\Repositories\ChannelRepository;
use XMLWriter;

class Feed
{
    /**
     * Generate a complete temporary XML file with bounded diagnostic samples.
     */
    public function build(array $settings): array
    {
        $channel = app(ChannelRepository::class)->findOrFail($settings['channel_id']);
        abort_unless($channel->base_currency->code === 'USD' && $channel->locales->contains('code', $settings['locale']), 422, trans('erosallure-google.channel-error'));
        $previousChannel = core()->getCurrentChannel();
        $previousCurrency = core()->getCurrentCurrencyCode();
        $previousLocale = app()->getLocale();
        $path = tempnam(sys_get_temp_dir(), 'ea-feed-');
        $report = ['exported' => 0, 'skipped' => 0, 'warnings' => 0, 'issues' => [], 'path' => $path];

        try {
            core()->setCurrentChannel($channel);
            core()->setCurrentCurrency('USD');
            app()->setLocale($settings['locale']);
            $attributes = app(AttributeRepository::class)->with(['options.translations'])->all()->keyBy('code');
            $categories = app(CategoryRepository::class)->all();
            $catalog = app(CatalogRepository::class);
            $guestId = $catalog->guestGroupId();
            $seenGtins = [];
            $writer = new XMLWriter;
            $writer->openUri($path);
            $writer->startDocument('1.0', 'UTF-8');
            $writer->startElement('rss');
            $writer->writeAttribute('version', '2.0');
            $writer->writeAttribute('xmlns:g', 'http://base.google.com/ns/1.0');
            $writer->startElement('channel');
            $writer->writeElement('title', 'ErosAllure US product feed');
            $writer->writeElement('link', $settings['base_url']);
            $writer->writeElement('description', 'ErosAllure product availability and pricing in USD.');

            foreach ($catalog->batches($channel->id) as $parents) {
                $ids = $parents->pluck('id')->merge($parents->flatMap(fn ($parent) => $parent->variants->pluck('id')))->all();
                $records = app(ProductDataRepository::class)->records($ids);

                foreach ($parents as $parent) {
                    if (! $this->value($parent, 'status', $attributes, $settings) || ! $this->value($parent, 'visible_individually', $attributes, $settings)) {
                        continue;
                    }

                    foreach ($parent->type === 'configurable' ? $parent->variants : [$parent] as $product) {
                        $metadata = array_replace(app(ProductDataRepository::class)->defaults(), $records->get($product->id, []));

                        $metadata['parent_brand'] = $product->id === $parent->id ? '' : ($records->get($parent->id)['brand'] ?? '');
                        if ($metadata['excluded'] || ! empty($records->get($parent->id)['excluded'])) {
                            continue;
                        }

                        if (! $this->value($product, 'status', $attributes, $settings)) {
                            continue;
                        }

                        [$item, $errors, $warnings] = $this->item($product, $parent, $metadata, $attributes, $categories, $settings, $guestId);
                        $gtinKey = ! empty($item['gtin']) ? str_pad($item['gtin'], 14, '0', STR_PAD_LEFT) : '';

                        if ($gtinKey && isset($seenGtins[$gtinKey])) {
                            $errors[] = 'duplicate-gtin';
                        }
                        $report['warnings'] += count($warnings);

                        if ($errors || $warnings) {
                            if (count($report['issues']) < 200) {
                                $report['issues'][] = ['id' => $product->id, 'parent_id' => $parent->id, 'sku' => $product->sku, 'errors' => $errors, 'warnings' => $warnings];
                            }
                        }

                        if ($errors) {
                            $report['skipped']++;

                            continue;
                        }

                        if ($gtinKey) {
                            $seenGtins[$gtinKey] = true;
                        }

                        $writer->startElement('item');

                        foreach ($item as $field => $value) {
                            foreach (is_array($value) && array_is_list($value) ? $value : [$value] as $entry) {
                                $this->element($writer, $field, $entry);
                            }
                        }

                        $writer->endElement();
                        $report['exported']++;
                    }
                }
            }

            $writer->endElement();
            $writer->endElement();
            $writer->endDocument();
            $writer->flush();

            return $report;
        } catch (\Throwable $exception) {
            @unlink($path);

            throw $exception;
        } finally {
            core()->setCurrentChannel($previousChannel);
            core()->setCurrentCurrency($previousCurrency);
            app()->setLocale($previousLocale);
        }
    }

    /**
     * Compose one real purchasable unit without exposing private supplier information.
     */
    protected function item($product, $parent, array $metadata, Collection $attributes, Collection $categories, array $settings, int $guestId): array
    {
        $errors = [];
        $warnings = [];
        $variant = $product->id !== $parent->id;
        $mapped = function (string $field, bool $inherit = true) use ($product, $parent, $attributes, $settings, $metadata) {
            $code = $settings['attribute_map'][$field] ?? '';
            if ($field === 'gtin') {
                return ($metadata['gtin'] ?? '') ?: $this->firstValue($product, array_merge([$code], Gtin::ATTRIBUTES), $attributes, $settings);
            }

            $value = $code ? $this->value($product, $code, $attributes, $settings) : '';
            if ($field === 'brand' && $value === '') {
                $brand = (string) ($metadata['brand'] ?? '');
                if ($brand === '' || $brand === 'ErosAllure') {
                    $brand = $this->firstValue($product, ['brand', 'manufacturer'], $attributes, $settings) ?: $brand;
                }
                if ($brand === '' && $inherit && $product->id !== $parent->id) {
                    $brand = $this->firstValue($parent, [$code, 'brand', 'manufacturer'], $attributes, $settings) ?: $metadata['parent_brand'];
                }

                return $brand;
            }

            if ($value === '') {
                $value = (string) ($metadata[$field] ?? '');
            }

            return $value === '' && $inherit && $code ? $this->value($parent, $code, $attributes, $settings) : $value;
        };
        $title = $this->plain((string) $mapped('title'));
        $description = $this->plain((string) $mapped('description'));

        if ($variant) {
            $description = $this->plain($this->value($parent, $settings['attribute_map']['description'], $attributes, $settings)) ?: $description;
        }
        $key = $this->value($parent, 'url_key', $attributes, $settings);
        $item = [
            'id' => 'ea-'.$product->id, 'title' => mb_substr($title, 0, 150), 'description' => mb_substr($description, 0, 5000),
            'link' => rtrim($settings['base_url'], '/').'/'.rawurlencode($key).'?'.http_build_query(array_filter(['variant' => $variant ? $product->id : null, 'currency' => 'USD', 'locale' => $settings['locale']])),
            'condition' => $metadata['condition'], 'adult' => 'yes',
        ];

        if ($product->type !== 'simple' || $parent->customizable_options->isNotEmpty()) {
            $errors[] = 'unsupported-type';
        }

        if (
            ! $title
            || ! $description
            || ! $key
        ) {
            $errors[] = 'missing-content';
        }

        $images = $product->images->sortBy('position')->merge($parent->images->sortBy('position'))->unique('path');
        $imageUrls = $images->map(fn ($image) => $this->imageUrl($image->path, $settings['base_url']))->filter()->values()->all();

        if (! $imageUrls) {
            $errors[] = 'missing-image';
        } else {
            $item['image_link'] = $imageUrls[0];
            $item['additional_image_link'] = array_slice($imageUrls, 1, 10);
        }

        $priceIndex = $product->price_indices->where('channel_id', $settings['channel_id'])->where('customer_group_id', $guestId)->first();
        $regular = (float) $this->value($product, 'price', $attributes, $settings);
        $final = (float) ($priceIndex?->min_price ?? $regular);

        if ($regular <= 0 || $final <= 0) {
            $errors[] = 'invalid-price';
        }

        $item['price'] = number_format(max($regular, $final), 2, '.', '').' USD';

        if ($final < $regular) {
            $item['sale_price'] = number_format($final, 2, '.', '').' USD';
        }

        $stock = $product->inventory_indices->where('channel_id', $settings['channel_id'])->first()?->qty ?? 0;
        $managed = $this->value($product, 'manage_stock', $attributes, $settings);
        $item['availability'] = ! $managed || $stock > 0 ? 'in_stock' : 'out_of_stock';

        if (
            $managed
            && $stock < 1
            && core()->getConfigData('catalog.inventory.stock_options.back_orders')
        ) {
            $errors[] = 'backorder-date';
        }

        foreach (['brand', 'mpn', 'gtin', 'color', 'size', 'material', 'pattern', 'gender', 'age_group'] as $field) {
            $value = $this->plain((string) $mapped($field, ! in_array($field, ['gtin', 'mpn'], true)));

            if ($value !== '') {
                $item[$field] = $value;
            }
        }

        if ($variant) {
            $item['item_group_id'] = 'ea-group-'.$parent->id;
            $item['item_group_title'] = mb_substr($this->plain($this->value($parent, $settings['attribute_map']['title'], $attributes, $settings)), 0, 150);
            $item['variant_option'] = [];
            $suffix = [];

            foreach ($parent->super_attributes as $attribute) {
                $value = $this->plain($this->value($product, $attribute->code, $attributes, $settings));
                $label = $attribute->translate($settings['locale'])?->name ?: $attribute->admin_name;

                if (! $value) {
                    $errors[] = 'missing-variant';
                }

                $item['variant_option'][] = ['name' => mb_substr($label, 0, 250), 'value' => mb_substr($value, 0, 250)];
                $suffix[] = $value;
                $standard = strtolower(trim($attribute->admin_name));
                $standard = $standard === 'colour' ? 'color' : $standard;

                if (in_array($standard, ['color', 'size', 'material', 'pattern', 'gender', 'age_group'], true) && empty($item[$standard])) {
                    $item[$standard] = $value;
                }
            }

            if (! $item['variant_option']) {
                $errors[] = 'missing-variant';
            }

            $suffix = implode(' / ', $suffix);
            $item['title'] = mb_substr($item['item_group_title'], 0, max(1, 147 - mb_strlen($suffix))).' / '.mb_substr($suffix, 0, 146);
        }

        if (! empty($item['gtin'])) {
            $item['gtin'] = Gtin::normalize($item['gtin']);

            if (! Gtin::valid($item['gtin'])) {
                $errors[] = 'invalid-gtin';
            } elseif (! Gtin::merchantEligible($item['gtin'])) {
                $errors[] = 'restricted-gtin';
            }
        }

        $item['identifier_exists'] = $metadata['identifier_status'] === 'not_assigned' ? 'no' : 'yes';

        if (
            $item['identifier_exists'] === 'no'
            && (
                ! empty($item['gtin'])
                || ! empty($item['mpn'])
                || ! empty($item['brand'])
            )
        ) {
            $errors[] = 'identifier-conflict';
        } elseif ($item['identifier_exists'] === 'yes' && empty($item['gtin'])) {
            $warnings[] = 'missing-gtin';
        }

        if ($item['identifier_exists'] === 'yes' && empty($item['brand'])) {
            $warnings[] = 'missing-brand';
        }

        foreach (['brand' => 70, 'mpn' => 70, 'color' => 100, 'size' => 100, 'material' => 200, 'pattern' => 100] as $field => $limit) {
            if (isset($item[$field]) && mb_strlen($item[$field]) > $limit) {
                $errors[] = 'attribute-too-long';
            }
        }

        foreach (['gender' => ['male', 'female', 'unisex'], 'age_group' => ['newborn', 'infant', 'toddler', 'kids', 'adult']] as $field => $allowed) {
            if (isset($item[$field]) && ! in_array($item[$field], $allowed, true)) {
                $errors[] = 'attribute-value';
            }
        }

        $categoryId = $this->category($parent, $categories, $settings);

        if ($categoryId) {
            $item['google_product_category'] = $categoryId;
        } else {
            $warnings[] = 'missing-category';
        }

        if ($parent->categories->isNotEmpty()) {
            $item['product_type'] = mb_substr($parent->categories->first()->name, 0, 750);
        }

        foreach (['title', 'description'] as $field) {
            if ($metadata['ai_'.$field]) {
                $item['structured_'.$field] = ['digital_source_type' => 'trained_algorithmic_media', 'content' => $item[$field]];
                unset($item[$field]);
            }
        }

        return [$item, array_values(array_unique($errors)), array_values(array_unique($warnings))];
    }

    /** Read the first populated mapped or conventional attribute on this particular product. */
    private function firstValue($product, array $codes, Collection $attributes, array $settings): string
    {
        foreach (array_unique(array_filter($codes)) as $code) {
            $value = $this->value($product, $code, $attributes, $settings);
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    /**
     * Resolve localized EAV option labels rather than exporting internal option IDs.
     */
    protected function value($product, string $code, Collection $attributes, array $settings): string
    {
        $attribute = $attributes->get($code);

        if (! $attribute) {
            return '';
        }

        $channel = core()->getCurrentChannelCode();
        $value = $product->getCustomAttributeValueFor($attribute, $channel, $settings['locale']);

        if (in_array($attribute->type, ['select', 'multiselect'], true)) {
            return $attribute->options->whereIn('id', explode(',', (string) $value))->map(fn ($option) => $option->translate($settings['locale'])?->label ?: $option->admin_name)->implode('/');
        }

        return (string) ($value ?? '');
    }

    /**
     * Prefer the most specific mapped category ancestor before the optional fallback.
     */
    protected function category($product, Collection $categories, array $settings): string
    {
        $matches = $categories->filter(function ($category) use ($product, $settings) {
            return ! empty($settings['category_map'][$category->id])
                && $product->categories->contains(fn ($assigned) => $assigned->_lft >= $category->_lft && $assigned->_rgt <= $category->_rgt);
        })->sortBy(fn ($category) => $category->_rgt - $category->_lft);

        return (string) ($matches->isNotEmpty() ? $settings['category_map'][$matches->first()->id] : ($settings['default_category'] ?? ''));
    }

    /**
     * Export original product images in Google-supported formats.
     */
    protected function imageUrl(string $path, string $base): ?string
    {
        if (! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'tif', 'tiff'], true)) {
            return null;
        }

        $url = Storage::url($path);

        return preg_match('~^https?://~i', $url) ? $url : rtrim($base, '/').'/'.ltrim($url, '/');
    }

    /**
     * Remove markup and invalid XML characters while retaining readable word boundaries.
     */
    protected function plain(string $value): string
    {
        $value = preg_replace('~<(script|style)\b[^>]*>.*?</\1>~is', '', $value);
        $value = preg_replace('~</?(?:p|div|li|br|h[1-6])\b[^>]*>~i', ' ', $value);

        return trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
    }

    /**
     * Escape every XML value and support Google's nested attributes.
     */
    protected function element(XMLWriter $writer, string $name, mixed $value): void
    {
        if (is_array($value)) {
            $writer->startElement('g:'.$name);

            foreach ($value as $key => $text) {
                $writer->writeElement('g:'.$key, $this->plain((string) $text));
            }

            $writer->endElement();
        } else {
            $writer->writeElement('g:'.$name, $this->plain((string) $value));
        }
    }
}
