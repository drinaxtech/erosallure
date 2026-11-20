<?php

namespace App\ErosAllure\GoogleShopping;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Core\Eloquent\Repository;
use Webkul\Product\Contracts\Product;

class ProductDataRepository extends Repository
{
    /**
     * Use the installed product contract for application integration data.
     */
    public function model(): string
    {
        return Product::class;
    }

    /**
     * Return neutral defaults without asserting that identifiers do not exist.
     */
    public function defaults(): array
    {
        return ['gtin' => '', 'brand' => '', 'mpn' => '', 'identifier_status' => 'unknown', 'condition' => 'new', 'excluded' => false, 'private_label' => false, 'ai_description' => false, 'ai_title' => false];
    }

    /**
     * Load metadata in a single query for a page or export batch.
     */
    public function records(array $ids): Collection
    {
        return DB::table('ea_google_products')->whereIn('product_id', $ids)->get()->keyBy('product_id')->map(fn ($row) => (array) $row);
    }

    /**
     * Persist manufacturer data without inheriting parent GTINs or supplier SKUs.
     */
    public function save(int $id, array $data): void
    {
        $values = array_intersect_key($data, $this->defaults());

        if (array_key_exists('gtin', $values)) {
            $values['gtin'] = Gtin::normalize($values['gtin']) ?: null;
        }

        DB::table('ea_google_products')->upsert([array_merge($this->defaults(), $this->records([$id])->get($id, []), $values, [
            'product_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ])], ['product_id'], array_merge(array_keys($values), ['updated_at']));
    }

    /** Reuse the same eligible defaults on individual edits, configurable families and backfill. */
    public function saved($product): void
    {
        DB::transaction(function () use ($product) {
            $parent = $this->model->newQuery()->lockForUpdate()->findOrFail($product->parent_id ?: $product->id);
            $family = $product->parent_id ? collect([$product]) : collect([$parent])->concat($parent->variants()->with('attribute_values')->get());
            $ids = $family->pluck('id')->push($parent->id)->all();
            $records = $this->records($ids);

            if (request()->routeIs('admin.catalog.products.update') && request()->has('google_products')) {
                $this->saveForm($family, $parent->id, $records);
                $records = $this->records($ids);
            }

            $settings = app(SettingsRepository::class)->settings();
            $codes = array_values(array_unique(array_filter(array_merge([$settings['attribute_map']['gtin'] ?? null], Gtin::ATTRIBUTES))));
            $brandCodes = $this->brandCodes($settings);
            $attributes = app(AttributeRepository::class)->findWhereIn('code', array_merge($codes, $brandCodes))->keyBy('code');
            $issued = DB::table('ea_upc_assignments')->whereIn('product_id', $ids)->pluck('gtin', 'product_id');
            $parentPrivate = ! empty($records->get($parent->id)['private_label']);
            $parentBrand = $this->manufacturer($parent, $brandCodes, $attributes);
            $familyBrand = $parentBrand ?: trim((string) ($records->get($parent->id)['brand'] ?? ''));

            foreach ($family as $member) {
                $row = $records->get($member->id, []);
                $manufacturer = $member->id === $parent->id ? $parentBrand : ($this->manufacturer($member, $brandCodes, $attributes) ?: $familyBrand);
                $this->syncItem($member, $row, $parentPrivate || ! empty($row['private_label']), $manufacturer, $issued->get($member->id), $codes, $attributes, $settings);
            }
        }, 3);
    }

    /** Persist inputs for surviving family members and distinguish a brand suggestion from confirmed ownership. */
    private function saveForm(Collection $family, int $parentId, Collection $records): void
    {
        $parentOwned = (bool) request('google_products.'.$parentId.'.private_label', $records->get($parentId)['private_label'] ?? false);
        foreach ($family as $member) {
            $data = request('google_products.'.$member->id);
            if (! is_array($data)) {
                continue;
            }

            $previous = $records->get($member->id, []);
            if (! $parentOwned && empty($data['private_label']) && ($data['brand'] ?? '') === 'ErosAllure'
                && (($previous['brand'] ?? '') !== 'ErosAllure' || ! empty($previous['private_label']) || ! empty($records->get($parentId)['private_label']))) {
                $data['brand'] = '';
            }
            $this->save($member->id, $data);
        }
    }

    /** Display the manufacturer already on file before suggesting the store brand. */
    public function brandSuggestions(Collection $family, Collection $records): array
    {
        $parent = $family->first();
        $parent->newCollection($family->all())->loadMissing('attribute_values');
        $codes = $this->brandCodes(app(SettingsRepository::class)->settings());
        $attributes = app(AttributeRepository::class)->with(['options.translations'])->findWhereIn('code', $codes)->keyBy('code');
        $brands = [];
        foreach ($family as $member) {
            $stored = trim((string) ($records->get($member->id)['brand'] ?? ''));
            $brands[$member->id] = $stored !== '' && $stored !== 'ErosAllure' ? $stored
                : ($this->manufacturer($member, $codes, $attributes) ?: $stored ?: ($brands[$parent->id] ?? 'ErosAllure'));
        }

        return $brands;
    }

    /** Check the configured mapping before the conventional Bagisto manufacturer fields. */
    private function brandCodes(array $settings): array
    {
        return array_values(array_unique(array_filter([$settings['attribute_map']['brand'] ?? null, 'brand', 'manufacturer'])));
    }

    /** Resolve a real manufacturer from native text or translated dropdown attributes. */
    private function manufacturer(Product $product, array $codes, Collection $attributes): string
    {
        foreach ($codes as $code) {
            if (! $attribute = $attributes->get($code)) {
                continue;
            }
            $value = $product->getCustomAttributeValue($attribute);
            if ($attribute->type === 'select' && filled($value)) {
                $option = $attribute->options->firstWhere('id', $value);
                $value = $option?->label ?: $option?->admin_name;
            }
            if (is_scalar($value) && trim((string) $value) !== '') {
                return trim((string) $value);
            }
        }

        return '';
    }

    /** Prefer a supplied barcode and allocate only when the shop owns this actual sellable unit. */
    private function syncItem(Product $product, array $row, bool $owned, string $manufacturer, ?string $issued, array $codes, Collection $attributes, array $settings): void
    {
        $brand = trim((string) ($row['brand'] ?? ''));
        if ($manufacturer !== '' && ($brand === '' || ($brand === 'ErosAllure' && $manufacturer !== $brand))) {
            $brand = $manufacturer;
            $this->save($product->id, ['brand' => $brand]);
        } elseif ($owned && $brand === '') {
            $brand = 'ErosAllure';
            $this->save($product->id, ['brand' => $brand]);
        }

        if (! empty($row['gtin']) && $row['gtin'] !== $issued) {
            return;
        }

        foreach ($codes as $code) {
            $value = $attributes->has($code) ? $product->getCustomAttributeValue($attributes->get($code)) : null;
            if ($value !== null && $value !== '') {
                if (Gtin::valid($value)) {
                    $this->save($product->id, ['gtin' => Gtin::normalize($value)]);
                } elseif ($issued && ($row['gtin'] ?? null) === $issued) {
                    $this->save($product->id, ['gtin' => null]);
                }

                return;
            }
        }

        if (! $owned || $brand !== 'ErosAllure' || $product->type !== 'simple' || ($row['identifier_status'] ?? 'unknown') === 'not_assigned') {
            if ($issued && ($row['gtin'] ?? null) === $issued) {
                $this->save($product->id, ['gtin' => null]);
            }

            return;
        }

        $gtin = $issued ?: app(UpcAllocator::class)->assign($product, $settings);
        if ($gtin && ($row['gtin'] ?? null) !== $gtin) {
            $this->save($product->id, ['gtin' => $gtin]);
        }
    }
}
