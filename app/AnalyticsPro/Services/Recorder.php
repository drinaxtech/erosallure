<?php
namespace App\AnalyticsPro\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Recorder
{
    public const EVENTS = ['view_item','view_item_list','select_item','add_to_cart','remove_from_cart','view_cart','begin_checkout','add_shipping_info','add_payment_info','purchase','refund','search','add_to_wishlist','order_placed'];

    public function record(string $name, string $channel, array $payload = [], ?string $currency = null, ?float $value = null, ?string $key = null, string $source = 'server', ?string $eventId = null): void
    {
        if (! in_array($name, self::EVENTS, true) || ! app(Settings::class)->enabled($channel)) return;
        if (in_array($name, AnonymousCounts::EVENTS, true)) {
            $settings = app(Settings::class);
            if ($settings->automaticBehavior($channel)) {
                app(AnonymousCounts::class)->record($name, $channel, $payload['items'] ?? []);
                $this->safe(fn () => app(GoogleJourney::class)->enqueue($name, $payload['items'] ?? [], $currency, $value, $payload));
                return;
            }
            if (! $settings->consented()) return;
        }
        $eventId ??= (string) Str::uuid();
        $key = hash('sha256', $channel.'|'.$name.'|'.($key ?? $eventId));
        $row = [
            'event_id'=>$eventId, 'deduplication_key'=>$key, 'event_name'=>$name,
            'channel_code'=>$channel, 'source'=>$source, 'currency'=>$currency,
            'value'=>$value, 'payload'=>json_encode($payload, JSON_THROW_ON_ERROR), 'occurred_at'=>now(),
        ];
        $inserted = DB::transaction(function () use ($name,$row,$payload,$key) {
            if (in_array($name,['purchase','refund','order_placed'],true) && ! DB::table('analytics_pro_transaction_keys')->insertOrIgnore(['deduplication_key'=>$key])) return false;
            if (! DB::table('analytics_pro_events')->insertOrIgnore($row)) return false;
            $eventRowId=DB::table('analytics_pro_events')->where('event_id',$row['event_id'])->value('id');
            $items=[];
            foreach ($payload['items']??[] as $item) {
                $productId=(int)($item['item_id']??0);
                $quantity=(int)($item['quantity']??0);
                if ($productId>0 && $quantity>0) $items[]=['event_row_id'=>$eventRowId,'product_id'=>$productId,'quantity'=>$quantity,'price'=>$item['price']??null];
            }
            if ($items) DB::table('analytics_pro_event_items')->insert($items);
            return true;
        });
        if ($inserted && in_array($name, GoogleJourney::EVENTS, true)) $this->safe(fn () => app(GoogleJourney::class)->enqueue($name, $payload['items'] ?? [], $currency, $value, $payload));
    }
    public function safe(callable $operation): void
    {
        try { $operation(); } catch (\Throwable $e) {
            try { logger()->warning('AnalyticsPro operation skipped', ['exception'=>get_class($e)]); } catch (\Throwable) {}
        }
    }
}
