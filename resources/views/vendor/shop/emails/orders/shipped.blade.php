@include('shop::emails.orders.receipt', ['kind' => 'shipped', 'order' => $shipment->order, 'document' => $shipment])
