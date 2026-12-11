<?php

use Dom\HTMLDocument;

use function Pest\Laravel\get;

// ============================================================================
// Homepage Structured Data And Social Metadata
// ============================================================================

it('renders a linked organization and website with literal JSON-LD keys', function () {
    config([
        'erosallure-storefront.instagram_url' => 'YOUR_INSTAGRAM_URL',
        'erosallure-storefront.support_email' => 'YOUR_SUPPORT_EMAIL',
    ]);

    $response = get(route('shop.home.index'))->assertOk();
    $page = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
    $script = $page->querySelector('script[type="application/ld+json"]');

    expect($script)->not->toBeNull();

    $schema = json_decode($script->textContent, true, flags: JSON_THROW_ON_ERROR);
    [$organization, $website] = $schema['@graph'];

    expect($schema['@context'])->toBe('https://schema.org')
        ->and($organization['@type'])->toBe('Organization')
        ->and($organization['areaServed']['@type'])->toBe('Country')
        ->and($organization['contactPoint']['@type'])->toBe('ContactPoint')
        ->and($organization['contactPoint']['url'])->toBe(route('shop.home.contact_us'))
        ->and($organization['contactPoint'])->not->toHaveKey('email')
        ->and($organization)->not->toHaveKey('sameAs')
        ->and($website['@type'])->toBe('WebSite')
        ->and($website['@id'])->toBe(route('shop.home.index').'#website')
        ->and($website['publisher']['@id'])->toBe($organization['@id']);

    foreach (['title', 'description', 'image'] as $field) {
        $openGraph = $page->querySelector('meta[property="og:'.$field.'"]')->getAttribute('content');
        $twitter = $page->querySelector('meta[name="twitter:'.$field.'"]')->getAttribute('content');

        expect($twitter)->toBe($openGraph)->not->toBe('');
    }
});
