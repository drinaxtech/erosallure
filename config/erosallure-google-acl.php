<?php

return [
    ['key' => 'marketing.google_shopping', 'name' => 'erosallure-google.title', 'sort' => 10, 'route' => 'admin.marketing.google_shopping.index'],
    ['key' => 'marketing.google_shopping.save', 'name' => 'erosallure-google.save', 'sort' => 1, 'route' => 'admin.marketing.google_shopping.save'],
    ['key' => 'marketing.google_shopping.export', 'name' => 'erosallure-google.export', 'sort' => 2, 'route' => ['admin.marketing.google_shopping.validate', 'admin.marketing.google_shopping.download']],
];
