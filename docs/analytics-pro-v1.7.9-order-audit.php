<?php
/** Local CLI only. Read real order line snapshots without customer fields. No tracking calls/writes. */
if (PHP_SAPI !== 'cli') exit(1);
if ($argc !== 2 || trim($argv[1]) === '') {
    fwrite(STDERR, "Usage: php docs/analytics-pro-v1.7.9-order-audit.php ORDER_NUMBER\n");
    exit(1);
}
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
    $order = \Webkul\Sales\Models\Order::query()->with(['items.child','channel','payment'])->where('increment_id',$argv[1])->first();
    if (!$order || !$order->channel?->code) {fwrite(STDERR,"Order or channel not found. Use the order number shown in Admin.\n");exit(2);}
    $rows=[];$privateLines=[];$quantity=0;$sum=0.0;
    foreach ($order->items as $line) {
        $variant=$line->type==='configurable'?$line->child:null;
        $qty=(int)$line->qty_ordered;
        $price=(float)$line->price;$discount=(float)$line->discount_amount;
        $net=$price*$qty-$discount;
        $quantity+=$qty;$sum+=$net;
        $rows[]=['sku'=>(string)($variant?->sku??$line->sku),'catalog_name'=>(string)($variant?->name??$line->name),'quantity'=>$qty,
            'order_unit_price'=>round($price,4),'line_discount'=>round($discount,4),'net_line_total'=>round($net,4)];
        if ($qty>0) $privateLines[]=['quantity'=>$qty,'price'=>$net/$qty];
    }
    $shipping=(float)$order->shipping_amount-(float)($order->shipping_discount_amount??0);
    $tax=(float)$order->tax_amount;$total=(float)$order->grand_total;$value=round($total-$shipping-$tax,2);
    $exportLines=\App\AnalyticsPro\Services\GoogleJourney::lines($privateLines,['quantity'=>$quantity,'currency'=>$order->order_currency_code,'value'=>$value]);
    $transaction=hash_hmac('sha256','analytics-pro|'.$order->channel->code.'|'.$order->increment_id,(string)config('app.key'));
    $ack=fn($dest)=>\Illuminate\Support\Facades\DB::table('analytics_pro_transaction_keys')->where('deduplication_key',hash('sha256','analytics-pro-google-dispatched|'.$dest.'|'.$transaction))->exists();
    echo json_encode(['order_number'=>$order->increment_id,'status'=>$order->status,'currency'=>$order->order_currency_code,'items'=>$rows,
        'quantity'=>$quantity,'merchandise_from_lines'=>round($sum,2),'shipping_net'=>round($shipping,2),'tax'=>round($tax,2),'grand_total'=>round($total,2),
        'ga4_and_ads_merchandise_value'=>$value,'line_totals_reconcile'=>round($sum,2)===$value,
        'anonymous_export_lines'=>$exportLines,'transaction_id'=>$transaction,'ga4_previously_queued'=>$ack('ga4'),'ads_previously_queued'=>$ack('ads'),
        'note'=>'Local merchant diagnostic. Contains catalog selections; keep output private. A local acknowledgment is not Google receipt. No records changed.'],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),PHP_EOL;
} catch (\Throwable $e) {fwrite(STDERR,'Diagnostic failed: '.get_class($e).PHP_EOL);exit(3);}
