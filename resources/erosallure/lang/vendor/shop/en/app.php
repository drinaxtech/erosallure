<?php

return [
    'emails' => [
        'thanks' => 'Questions? Contact <a href=":link" style=":style">:email</a>.',
        'orders' => [
            'created' => [
                'greeting' => 'Thank you for your order :order_id, placed on :created_at.',
                'summary' => 'Order summary',
                'title' => 'Your order is confirmed',
            ],
            'invoiced' => [
                'greeting' => 'Invoice #:invoice_id is for order :order_id, placed on :created_at.',
                'summary' => 'Invoice summary',
                'title' => 'Your invoice is ready',
            ],
            'shipped' => [
                'greeting' => 'The items below have shipped from order :order_id, placed on :created_at.',
                'summary' => 'Items in this shipment',
                'title' => 'Your shipment is on its way',
            ],
            'refunded' => [
                'greeting' => 'We’ve initiated a refund for the items below from order :order_id, placed on :created_at.',
                'summary' => 'Refund summary',
                'title' => 'Your refund has been initiated',
            ],
            'canceled' => [
                'greeting' => 'Order :order_id, placed on :created_at, has been canceled.',
                'summary' => 'Order summary',
                'title' => 'Your order has been canceled',
            ],
            'commented' => [
                'title' => 'You have a new message about order :order_id, placed on :created_at.',
            ],
            'name' => 'Item',
            'shipping-handling' => 'Shipping & handling',
            'track-shipment' => 'Track shipment on 17TRACK',
        ],
    ],
    'customers' => [
        'forgot-password' => ['bagisto' => 'ErosAllure', 'footer' => '© :current_year ErosAllure. All rights reserved.'],
        'reset-password' => ['bagisto' => 'ErosAllure', 'footer' => '© :current_year ErosAllure. All rights reserved.'],
        'login-form' => ['bagisto' => 'ErosAllure', 'footer' => '© :current_year ErosAllure. All rights reserved.'],
        'signup-form' => ['bagisto' => 'ErosAllure', 'footer' => '© :current_year ErosAllure. All rights reserved.'],
    ],
    'components' => [
        'layouts' => [
            'header' => [
                'desktop' => ['bottom' => ['bagisto' => 'ErosAllure', 'search-text' => 'Find your next favorite']],
                'mobile' => ['bagisto' => 'ErosAllure', 'search-text' => 'Search ErosAllure'],
            ],
            'footer' => [
                'footer-text' => '© :current_year ErosAllure. All rights reserved.',
                'footer-content' => 'Customer care & information',
                'newsletter-text' => 'A little more ErosAllure.',
                'subscribe-stay-touch' => 'New discoveries and thoughtful offers, in your inbox.',
                'subscribe' => 'Count me in',
            ],
        ],
    ],
    'checkout' => ['cart' => [
        'index' => ['bagisto' => 'ErosAllure'],
        'mini-cart' => ['offer-on-orders' => 'Discreet packaging · United States delivery'],
    ]],
    'home' => [
        'contact' => [
            'title' => 'Contact ErosAllure',
            'about' => 'Tell us how we can help. Include your order number if your message concerns a purchase.',
            'desc' => 'We are here to help with product questions, discreet delivery and order support.',
        ],
        'index' => ['offer' => 'Adult essentials. Discreet delivery. Explore ErosAllure.'],
    ],
    'rma' => ['customer' => ['offer' => 'Personal support for your ErosAllure order']],
];
