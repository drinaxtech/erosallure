<?php

return [
    [
        'key' => 'catalog.aliexpress', 'name' => 'erosallure-import.title', 'sort' => 5,
        'route' => array_map(fn ($action) => 'admin.catalog.aliexpress.'.$action, [
            'index', 'listing', 'show', 'sample', 'extension', 'upload', 'prices', 'rewrite', 'save', 'step', 'discard',
        ]),
    ],
    [
        'key' => 'catalog.aliexpress.settings', 'name' => 'erosallure-import.settings', 'sort' => 1,
        'route' => 'admin.catalog.aliexpress.settings',
    ],
];
