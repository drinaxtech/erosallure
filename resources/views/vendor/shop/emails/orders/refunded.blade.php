@include('shop::emails.orders.receipt', ['kind' => 'refunded', 'order' => $refund->order, 'document' => $refund])
