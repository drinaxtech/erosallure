<?php

namespace App\ErosAllure\Catalog;

use Webkul\Product\Services\Search\Engines\ElasticSearchEngine;

class DepartmentElasticSearch extends ElasticSearchEngine
{
    /** Match any visible descendant while retaining all native Elasticsearch filters. */
    public function getFilters(array $params): array
    {
        $ids = $params['ea_department_ids'] ?? [];
        unset($params['ea_department_ids']);
        $filters = parent::getFilters($params);

        if ($ids) {
            $filters['filter'][]['terms']['category_ids'] = $ids;
        }

        return $filters;
    }
}
