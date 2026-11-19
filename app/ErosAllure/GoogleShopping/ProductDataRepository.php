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
        return ['gtin' => '', 'brand' => '', 'mpn' => '', 'identifier_status' => 'unknown', 'condition' => 'new', 'excluded' => false, 'ai_description' => false, 'ai_title' => false];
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

    /**
     * Save admin fields only for this product and its surviving variants.
     */
    public function saved($product): void
    {
        if (request()->routeIs('admin.catalog.products.update') && request()->has('google_products')) {
            $ids = $this->model->where('parent_id', $product->id)->pluck('id')->push($product->id)->all();

            foreach ((array) request('google_products') as $id => $data) {
                if (in_array((int) $id, $ids, true)) {
                    $this->save((int) $id, $data);
                }
            }
        }

        $stored = $this->records([$product->id])->get($product->id, []);

        if (! empty($stored['gtin'])) {
            return;
        }

        $attributes = app(AttributeRepository::class)->findWhereIn('code', ['gtin', 'upc', 'ean', 'gtin12', 'gtin13', 'gtin14', 'gtin8']);

        foreach ($attributes as $attribute) {
            $value = $product->getCustomAttributeValue($attribute);

            if (Gtin::valid($value)) {
                $this->save($product->id, ['gtin' => Gtin::normalize($value)]);

                return;
            }
        }
    }
}
