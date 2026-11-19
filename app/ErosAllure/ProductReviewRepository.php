<?php

namespace App\ErosAllure;

use Webkul\Product\Contracts\ProductReview;

class ProductReviewRepository extends \Webkul\Product\Repositories\ProductReviewRepository
{
    /**
     * Approve new reviews by default while preserving explicit moderation decisions.
     */
    public function create(array $attributes)
    {
        return parent::create($attributes + ['status' => 'approved']);
    }

    /**
     * Approve storefront submissions within the native attachment transaction.
     */
    public function createWithAttachments(array $data): ProductReview
    {
        $data['status'] = 'approved';

        return parent::createWithAttachments($data);
    }
}
