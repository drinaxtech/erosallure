<?php
namespace App\AnalyticsPro\Services;

use Illuminate\Support\Facades\DB;

/** Only daily aggregate counts; no event, session, customer, cart, URL or search IDs. */
final class AnonymousCounts
{
    public const EVENTS = ['view_item','view_item_list','select_item','add_to_cart','remove_from_cart','view_cart','begin_checkout','add_shipping_info','add_payment_info','search','add_to_wishlist'];

    public static function quantities(array $items): array
    {
        $result = [];
        foreach ($items as $item) {
            $id = filter_var($item['item_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            $qty = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if ($id !== false && $qty !== false) $result[$id] = ($result[$id] ?? 0) + $qty;
        }
        ksort($result, SORT_NUMERIC);
        return $result;
    }

    public function record(string $name, string $channel, array $items = []): void
    {
        if (! in_array($name, self::EVENTS, true) || ! app(Settings::class)->automaticBehavior($channel)) return;
        $day = now()->toDateString();
        $quantities = self::quantities($items);
        $operation = function () use ($name, $channel, $day, $quantities) {
            app(Recorder::class)->safe(function () use ($name, $channel, $day, $quantities) {
                if (! app(Settings::class)->automaticBehavior($channel)) return;
                DB::transaction(function () use ($name, $channel, $day, $quantities) {
                    $key = ['channel_code'=>$channel,'day'=>$day,'event_name'=>$name];
                    DB::table('analytics_pro_daily_counts')->insertOrIgnore($key + ['total'=>0]);
                    DB::table('analytics_pro_daily_counts')->where($key)->increment('total');
                    if ($quantities) {
                        $rows = [];
                        $groups = [];
                        foreach ($quantities as $id=>$qty) {
                            $rows[] = $key + ['product_id'=>$id,'occurrences'=>0,'quantity'=>0];
                            $groups[$qty][] = $id;
                        }
                        // Typical list impressions have one quantity group, not a query per product.
                        DB::table('analytics_pro_daily_products')->insertOrIgnore($rows);
                        foreach ($groups as $qty=>$ids) {
                            DB::table('analytics_pro_daily_products')->where($key)->whereIn('product_id',$ids)
                                ->incrementEach(['occurrences'=>1,'quantity'=>$qty]);
                        }
                    }
                }, 3);
            });
        };
        // Never risk rolling back an enclosing checkout transaction due to analytics failures.
        if (DB::transactionLevel() > 0) DB::afterCommit($operation); else $operation();
    }
}
