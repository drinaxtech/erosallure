@php
    $order = $comment->order;
    $orderLink = '<a style="color:#911345;font-weight:bold;" href="' . e(route('shop.customers.account.orders.view', $order->id)) . '">#' . e($order->increment_id) . '</a>';
@endphp
@component('shop::emails.layout')
    <p style="margin:0 0 6px;">{{ __('shop::app.emails.dear', ['customer_name' => $order->customer_full_name]) }},</p>
    <p style="margin:0 0 16px;">
        @lang('shop::app.emails.orders.commented.title', [
            'order_id' => $orderLink,
            'created_at' => e(core()->formatDate($order->created_at)),
        ])
    </p>
    <div style="background-color:#f7f4f5;padding:16px;font:15px/23px Arial,Helvetica,sans-serif;overflow-wrap:anywhere;">{!! nl2br(e($comment->comment)) !!}</div>
@endcomponent
