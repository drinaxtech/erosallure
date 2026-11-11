<?php

namespace App\ErosAllure;

class ProductDataGrid extends \Webkul\Admin\DataGrids\Catalog\ProductDataGrid
{
    /**
     * Add private source URLs after normal formatting without changing filtering or pagination.
     */
    protected function formatRecords($records): mixed
    {
        $records = parent::formatRecords($records);
        $links = app(SupplierRepository::class)->productLinks(collect($records)->pluck('product_id')->all());

        foreach ($records as $record) {
            $record->supplier_url = $links->get($record->product_id);
        }

        return $records;
    }
}
