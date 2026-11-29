<?php
namespace App\AnalyticsPro\Services;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Webkul\Core\Models\Channel;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Models\Refund;

final class Maintain extends Command
{
    protected $signature='analytics-pro:maintain {--reconcile-hours=0 : Reconcile recent sales (explicitly opt in)}';
    protected $description='Prune expired AnalyticsPro records and optionally reconcile recent transactions';
    public function handle(Settings $settings,Commerce $commerce): int
    {
        foreach (Channel::query()->pluck('code') as $channel) {
            $days=max(7,min(90,(int)($settings->get('retention_days',$channel) ?: 30)));
            DB::table('analytics_pro_events')->where('channel_code',$channel)->where('occurred_at','<',now()->subDays($days))->delete();
            if (\Illuminate\Support\Facades\Schema::hasTable('analytics_pro_daily_counts')) {
                DB::table('analytics_pro_daily_counts')->where('channel_code',$channel)->where('day','<',now()->subDays($days-1)->toDateString())->delete();
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('analytics_pro_daily_products')) {
                DB::table('analytics_pro_daily_products')->where('channel_code',$channel)->where('day','<',now()->subDays($days-1)->toDateString())->delete();
            }
        }
        DB::table('analytics_pro_consent')->where('expires_at','<',now())->delete();
        DB::table('analytics_pro_deliveries')->where('updated_at','<',now()->subDays(90))->delete();
        $hours=min(168,max(0,(int)$this->option('reconcile-hours')));
        if ($hours) {
            $since=now()->subHours($hours);
            Order::query()->where('updated_at','>=',$since)->select('id')->chunkById(100,fn($orders)=>$orders->each(fn($order)=>$commerce->order($order->id)));
            Refund::query()->where('created_at','>=',$since)->select('id')->chunkById(100,fn($refunds)=>$refunds->each(fn($refund)=>$commerce->refund($refund->id)));
        }
        $this->info('AnalyticsPro maintenance completed.');
        return self::SUCCESS;
    }
}
