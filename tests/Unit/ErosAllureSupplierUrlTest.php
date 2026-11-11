<?php

use App\ErosAllure\SupplierUrl;

// ==== Supplier URL Validation ====

it('keeps complete supplier links including variant and campaign parameters', function () {
    $url = 'https://supplier.example/item/123?variant=blue&warehouse=US#details';

    expect(SupplierUrl::normalize('  '.$url.'  '))->toBe($url);
});

it('rejects unsafe or invalid supplier destinations', function ($value) {
    expect(SupplierUrl::normalize($value))->toBeNull();
})->with([
    'script' => 'javascript:alert(1)',
    'data' => 'data:text/html,test',
    'relative' => '/supplier/item',
    'protocol relative' => '//supplier.example/item',
    'credentials' => 'https://name:password@supplier.example/item',
    'username' => 'https://name@supplier.example/item',
    'line break' => "https://supplier.example/\nitem",
    'oversized' => 'https://supplier.example/'.str_repeat('a', 2048),
    'array' => [['https://supplier.example/item']],
    'empty' => '',
]);
