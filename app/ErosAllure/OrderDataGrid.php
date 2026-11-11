<?php

namespace App\ErosAllure;

class OrderDataGrid extends \Webkul\Admin\DataGrids\Sales\OrderDataGrid
{
    /**
     * Load all source links for the current sales page in a single query.
     */
    protected function formatRecords($records): mixed
    {
        $records = parent::formatRecords($records);
        $sources = app(SupplierRepository::class)->orderSources(collect($records)->pluck('id')->all());

        foreach ($records as $record) {
            $record->supplier_sources = $sources->get($record->id, collect())->values()->all();
        }

        return $records;
    }
}
