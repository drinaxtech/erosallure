<?php
namespace App\AnalyticsPro\Services;

use Illuminate\Support\Facades\DB;
use Webkul\Checkout\Facades\Cart;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Models\Refund;

/** Request-scoped snapshots: no shared state across Octane requests. */
final class Commerce
{
    private array $before = [];
    private array $removing = [];
    private array $updating = [];
    private bool $buyNowRecorded = false;

    public function __construct(private Recorder $recorder, private Settings $settings) {}

    private function behavioral(): bool
    {
        return request()->routeIs('shop.*') && $this->settings->canCollect();
    }
    public static function item($item, int $quantity, ?float $discount = null): array
    {
        $variant = $item->type === 'configurable' ? $item->child : null;
        $price = (float) $item->price;
        $originalQty = max(1, (int) ($item->quantity ?? $item->qty_ordered ?? $item->qty ?? 1));
        $unitDiscount = max(0, ($discount ?? (float) ($item->discount_amount ?? 0)) / $originalQty);
        return [
            'item_id'=>(string) ($variant?->product_id ?? $item->product_id ?? $item->order_item?->product_id ?? 0),
            'price'=>round(max(0, $price-$unitDiscount), 4),
            'quantity'=>$quantity,
        ];
    }
    public static function value(array $items): float
    {
        return round(array_sum(array_map(fn ($i) => $i['price']*$i['quantity'], $items)),4);
    }
    public function snapshot($cart): array
    {
        $items = [];
        if ($cart) foreach ($cart->items()->get() as $item) {
            $items[$item->id] = self::item($item, (int) $item->quantity);
        }
        return $items;
    }
    public static function delta(array $before, array $after): array
    {
        $added=[]; $removed=[];
        foreach (array_unique(array_merge(array_keys($before),array_keys($after))) as $id) {
            $difference=($after[$id]['quantity']??0)-($before[$id]['quantity']??0);
            if ($difference>0) $added[]=array_replace($after[$id], ['quantity'=>$difference]);
            if ($difference<0) $removed[]=array_replace($before[$id], ['quantity'=>-$difference]);
        }
        return [$added,$removed];
    }
    private function cartEvent(string $name, array $items, $cart, array $extra=[]): void
    {
        if (! $items || ! $cart) return;
        $currency=(string) ($cart->cart_currency_code ?? $cart->base_currency_code);
        $payload=['items'=>array_values($items)]+$extra;
        $this->recorder->record($name, $this->settings->channel(), $payload, $currency, self::value($items));
    }
    public function beforeAdd(): void
    {
        if (! $this->behavioral()) return;
        $cart=Cart::getCart();
        $this->before=$this->snapshot($cart);
    }
    public function afterAdd($cart): void
    {
        if (! $this->behavioral()) return;
        // Count the successful basket addition, not the temporary isolated-cart addition.
        if (request()->boolean('is_buy_now')) {
            if ($this->buyNowRecorded || $cart->is_buy_now) return;
            $this->buyNowRecorded=true;
        }
        [$added]=self::delta($this->before,$this->snapshot($cart));
        $this->cartEvent('add_to_cart',$added,$cart);
    }
    public function beforeRemove($id): void
    {
        if (! $this->behavioral()) return;
        $cart=Cart::getCart();
        if ($item=$cart?->items()->find($id)) $this->removing[$id]=[$cart,self::item($item,(int) $item->quantity)];
    }
    public function afterRemove($id): void
    {
        if (! isset($this->removing[$id]) || ! $this->behavioral()) return;
        [$cart,$before]=$this->removing[$id]; unset($this->removing[$id]);
        $remaining=(int) ($cart->items()->find($id)?->quantity ?? 0);
        $before['quantity']-= $remaining;
        if ($before['quantity']>0) $this->cartEvent('remove_from_cart',[$before],$cart);
    }
    public function beforeUpdate($item): void
    {
        if (! $this->behavioral()) return;
        // Core mutates the in-memory quantity before firing this event: reload persisted state.
        $persisted=Cart::getCart()?->items()->find($item->id);
        if ($persisted) $this->updating[$item->id]=self::item($persisted,(int) $persisted->quantity);
    }
    public function afterUpdate($item): void
    {
        if (! isset($this->updating[$item->id]) || ! $this->behavioral()) return;
        $before=$this->updating[$item->id]; unset($this->updating[$item->id]);
        [$added,$removed]=self::delta([$item->id=>$before],[$item->id=>self::item($item,(int) $item->quantity)]);
        $cart=Cart::getCart();
        $this->cartEvent('add_to_cart',$added,$cart);
        $this->cartEvent('remove_from_cart',$removed,$cart);
    }
    public function wishlist($wishlist): void
    {
        if ($this->behavioral() && $wishlist->product_id) $this->recorder->record('add_to_wishlist',$this->settings->channel(),['items'=>[['item_id'=>(string)$wishlist->product_id,'quantity'=>1]]]);
    }
    public function checkoutStep(string $event): void
    {
        if (! $this->behavioral()) return;
        $cart=Cart::getCart();
        if (! $cart) return;
        if ($event==='begin_checkout') {
            // Aggregate mode counts successful checkout HTML requests, not repeated summary AJAX calls.
            if ($this->settings->automaticBehavior()) return;
            $key='analytics_pro.checkout.'.$cart->id;
            if (request()->session()->get($key)) return;
            $this->cartEvent($event,$this->snapshot($cart),$cart);
            request()->session()->put($key,true);
            return;
        }
        $extra=match($event){'add_shipping_info'=>['shipping_tier'=>(string)$cart->shipping_method], 'add_payment_info'=>['payment_type'=>(string)$cart->payment?->method], default=>[]};
        $this->cartEvent($event,$this->snapshot($cart),$cart,$extra);
    }
    public function order(int $id): void
    {
        $order=Order::query()->with(['items.child','payment','channel'])->find($id);
        if (! $order || ! $order->channel?->code) return;
        $channel=$order->channel->code;
        if (! $this->settings->enabled($channel)) return;
        $items=$order->items->map(fn ($i)=>self::item($i,(int)$i->qty_ordered))->all();
        $payload=['transaction_id'=>(string)$order->increment_id,'items'=>$items,'shipping'=>(float)$order->shipping_amount,'tax'=>(float)$order->tax_amount,'grand_total'=>(float)$order->grand_total];
        $this->recorder->record('order_placed',$channel,$payload,$order->order_currency_code,self::value($items),'order:'.$id);
        // The "paid" rule is conservative: full paid invoices, excluding cancelled/closed orders.
        $eligible=! in_array($order->status,['canceled','cancelled','closed','fraud'],true) && (
            ((float)$order->grand_total>0 && (float)$order->grand_total_invoiced >= (float)$order->grand_total && ! $order->invoices()->where('state','!=','paid')->exists()) ||
            ($order->payment?->method==='cashondelivery' && $this->settings->get('offline_purchase',$channel))
        );
        if ($eligible) $this->recorder->record('purchase',$channel,$payload,$order->order_currency_code,self::value($items),'order:'.$id);
    }
    public function refund(int $id): void
    {
        $refund=Refund::query()->with(['order.channel','items.order_item.child'])->find($id);
        if (! $refund || ! $refund->order?->channel?->code) return;
        $order=$refund->order;
        $items=$refund->items->map(function ($i) {
            $quantity=(int)$i->qty;
            $oi=$i->order_item;
            $variant=$oi?->type==='configurable' ? $oi->child : null;
            return ['item_id'=>(string)($variant?->product_id ?? $oi?->product_id ?? 0),'price'=>round(max(0,((float)$i->total-(float)$i->discount_amount)/max(1,$quantity)),4),'quantity'=>$quantity];
        })->all();
        $payload=['transaction_id'=>(string)$order->increment_id,'refund_id'=>(string)$refund->id,'items'=>$items,'grand_total'=>(float)$refund->grand_total];
        $this->recorder->record('refund',$order->channel->code,$payload,$refund->order_currency_code ?? $order->order_currency_code,self::value($items),'refund:'.$id);
    }
}
