@include('shop::emails.orders.receipt', ['kind' => 'invoiced', 'order' => $invoice->order, 'document' => $invoice])
