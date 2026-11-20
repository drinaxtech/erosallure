<?php

namespace App\ErosAllure\Catalog;

use Illuminate\Support\Facades\DB;
use Webkul\Customer\Repositories\CustomerRepository;
use Webkul\Product\Enums\SearchContextEnum;
use Webkul\Product\Enums\SearchEngineEnum;
use Webkul\Product\Repositories\ProductRepository;

class StoreProductRepository extends ProductRepository
{
    /** Use Bagisto's own sorting, pagination, filters and channel visibility for department listings. */
    public function getAll(array $params = [])
    {
        unset($params['ea_department_ids']);
        $ids = $this->departmentIds($params);

        if ($ids) {
            if ($this->searchEngineManager->resolveDriver($this->searchContext) === SearchEngineEnum::DATABASE) {
                $params['category_id'] = implode(',', $ids);
            } else {
                unset($params['category_id']);
                $params['ea_department_ids'] = $ids;
            }
        }

        return parent::getAll($params);
    }

    /** Keep the parent's price slider consistent with products in its subcategories. */
    public function getMaxPrice($params = [])
    {
        unset($params['ea_department_ids']);
        $ids = $this->departmentIds($params);

        if (! $ids) {
            return parent::getMaxPrice($params);
        }

        if ($this->searchEngineManager->resolveDriver($this->searchContext) !== SearchEngineEnum::DATABASE) {
            unset($params['category_id']);
            $params['ea_department_ids'] = $ids;

            return parent::getMaxPrice($params);
        }

        if (($params['attribute_code'] ?? 'price') === 'price') {
            return DB::table('product_price_indices AS prices')
                ->join('product_categories AS categories', 'categories.product_id', '=', 'prices.product_id')
                ->where('prices.customer_group_id', app(CustomerRepository::class)->getCurrentGroup()->id)
                ->whereIn('categories.category_id', $ids)->max('prices.min_price') ?? 0;
        }

        $maximum = 0;

        foreach ($ids as $id) {
            $maximum = max($maximum, parent::getMaxPrice(array_replace($params, ['category_id' => $id])));
        }

        return $maximum;
    }

    /** Scope aggregation to storefront requests for a single real category. */
    private function departmentIds(array $params): array
    {
        return $this->searchContext === SearchContextEnum::STOREFRONT && ! empty($params['category_id'])
            ? app(CategoryChoices::class)->listingIds($params['category_id']) : [];
    }
}
