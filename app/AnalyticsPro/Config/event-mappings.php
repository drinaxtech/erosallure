<?php
// Reference mapping only. Not registered as live tags or network adapters.
// Null means no recommended direct standard mapping. API/SDK versions must be validated before use.
return [
 'view_item'=>['ga4'=>'view_item','meta'=>'ViewContent','tiktok'=>'ViewContent','snapchat'=>'VIEW_CONTENT','pinterest'=>'pagevisit','reddit'=>'ViewContent','x'=>null],
 'view_item_list'=>['ga4'=>'view_item_list','meta'=>null,'tiktok'=>null,'snapchat'=>null,'pinterest'=>'viewcategory','reddit'=>null,'x'=>null],
 'select_item'=>['ga4'=>'select_item','meta'=>null,'tiktok'=>null,'snapchat'=>null,'pinterest'=>null,'reddit'=>null,'x'=>null],
 'add_to_cart'=>['ga4'=>'add_to_cart','meta'=>'AddToCart','tiktok'=>'AddToCart','snapchat'=>'ADD_CART','pinterest'=>'addtocart','reddit'=>'AddToCart','x'=>'configured_cart_id'],
 'remove_from_cart'=>['ga4'=>'remove_from_cart','meta'=>null,'tiktok'=>null,'snapchat'=>null,'pinterest'=>null,'reddit'=>null,'x'=>null],
 'view_cart'=>['ga4'=>'view_cart','meta'=>null,'tiktok'=>null,'snapchat'=>null,'pinterest'=>null,'reddit'=>null,'x'=>null],
 'begin_checkout'=>['ga4'=>'begin_checkout','meta'=>'InitiateCheckout','tiktok'=>'InitiateCheckout','snapchat'=>'START_CHECKOUT','pinterest'=>null,'reddit'=>null,'x'=>null],
 'add_shipping_info'=>['ga4'=>'add_shipping_info','meta'=>null,'tiktok'=>null,'snapchat'=>null,'pinterest'=>null,'reddit'=>null,'x'=>null],
 'add_payment_info'=>['ga4'=>'add_payment_info','meta'=>'AddPaymentInfo','tiktok'=>'AddPaymentInfo','snapchat'=>'ADD_BILLING','pinterest'=>null,'reddit'=>null,'x'=>'configured_payment_id'],
 'purchase'=>['ga4'=>'purchase','meta'=>'Purchase','tiktok'=>'Purchase','snapchat'=>'PURCHASE','pinterest'=>'checkout','reddit'=>'Purchase','x'=>'configured_purchase_id'],
 'refund'=>['ga4'=>'refund','meta'=>null,'tiktok'=>null,'snapchat'=>null,'pinterest'=>null,'reddit'=>null,'x'=>null],
 'search'=>['ga4'=>'search','meta'=>'Search','tiktok'=>'Search','snapchat'=>'SEARCH','pinterest'=>'search','reddit'=>'Search','x'=>null],
 'add_to_wishlist'=>['ga4'=>'add_to_wishlist','meta'=>'AddToWishlist','tiktok'=>'AddToWishlist','snapchat'=>null,'pinterest'=>null,'reddit'=>'AddToWishlist','x'=>null],
];
