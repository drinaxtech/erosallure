<?php

return [
    'emails' => [
        'orders' => ['track-shipment' => '17TRACK හරහා නැව්ගත කිරීම නිරීක්ෂණය කරන්න'],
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
