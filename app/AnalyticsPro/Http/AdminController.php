<?php
namespace App\AnalyticsPro\Http;

use App\AnalyticsPro\Models\Credential;
use App\AnalyticsPro\Services\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Webkul\Core\Models\Channel;

final class AdminController
{
    private function authorizeAccess(string $permission): void
    {
        abort_unless(bouncer()->hasPermission($permission),403);
    }
    public function index(Request $request, Settings $settings)
    {
        $this->authorizeAccess('marketing.analytics_pro');
        $channels=Channel::query()->orderBy('code')->pluck('code')->all();
        $data=$request->validate(['channel'=>'nullable|in:'.implode(',',$channels),'days'=>'nullable|in:7,30,90']);
        $channel=$data['channel']??($channels[0]??$settings->channel());
        $days=(int)($data['days']??30);
        $since=now()->subDays($days-1)->startOfDay();
        $query=DB::table('analytics_pro_events')->where('channel_code',$channel)->where('occurred_at','>=',$since);
        $counts=(clone $query)->selectRaw('event_name, COUNT(*) AS total')->groupBy('event_name')->pluck('total','event_name');
        $revenue=(clone $query)->whereIn('event_name',['order_placed','purchase','refund'])->selectRaw('currency,event_name,COUNT(*) AS events,SUM(value) AS merchandise_value')->groupBy('currency','event_name')->get();
        $daily=(clone $query)->selectRaw('DATE(occurred_at) AS day,event_name,COUNT(*) AS total')->groupByRaw('DATE(occurred_at),event_name')->orderBy('day')->get();
        $pageViewEnabled=$settings->pageViewsEnabled($channel);
        $automaticBehavior=$settings->automaticBehavior($channel);
        if (\Illuminate\Support\Facades\Schema::hasTable('analytics_pro_daily_counts')) {
            $aggregate=DB::table('analytics_pro_daily_counts')->where('channel_code',$channel)
                ->where('day','>=',$since->toDateString())->select('day','event_name','total')->get();
            foreach ($aggregate as $row) $counts->put($row->event_name, (int)($counts[$row->event_name]??0)+(int)$row->total);
            $daily=$daily->concat($aggregate)->groupBy(fn ($row)=>$row->day.'|'.$row->event_name)
                ->map(fn ($rows)=>(object)['day'=>$rows->first()->day,'event_name'=>$rows->first()->event_name,'total'=>$rows->sum('total')])
                ->sortBy('day')->values();
        }
        $pageViews=(int)($counts['page_view']??0);
        $detailedProducts=DB::table('analytics_pro_event_items as i')
            ->join('analytics_pro_events as e','e.id','=','i.event_row_id')
            ->where('e.channel_code',$channel)->where('e.occurred_at','>=',$since)
            ->whereIn('e.event_name',['view_item','add_to_cart','purchase'])
            ->select('i.product_id')
            ->selectRaw('SUM(CASE WHEN '.$this->column('e','event_name')." = 'view_item' THEN 1 ELSE 0 END) AS views")
            ->selectRaw('SUM(CASE WHEN '.$this->column('e','event_name')." = 'add_to_cart' THEN ".$this->column('i','quantity')." ELSE 0 END) AS additions")
            ->selectRaw('SUM(CASE WHEN '.$this->column('e','event_name')." = 'purchase' THEN ".$this->column('i','quantity')." ELSE 0 END) AS purchased")
            ->groupBy('i.product_id');
        $combined=$detailedProducts;
        if (\Illuminate\Support\Facades\Schema::hasTable('analytics_pro_daily_products')) {
            $aggregateProducts=DB::table('analytics_pro_daily_products')->where('channel_code',$channel)
                ->where('day','>=',$since->toDateString())->whereIn('event_name',['view_item','add_to_cart'])
                ->select('product_id')
                ->selectRaw("SUM(CASE WHEN event_name = 'view_item' THEN occurrences ELSE 0 END) AS views")
                ->selectRaw("SUM(CASE WHEN event_name = 'add_to_cart' THEN quantity ELSE 0 END) AS additions")
                ->selectRaw('0 AS purchased')->groupBy('product_id');
            $combined=$detailedProducts->unionAll($aggregateProducts);
        }
        $products=DB::query()->fromSub($combined,'combined_products')->select('product_id')
            ->selectRaw('SUM(views) AS views,SUM(additions) AS additions,SUM(purchased) AS purchased')
            ->groupBy('product_id')->orderByDesc('views')->limit(100)->get();
        $names=DB::table('products')->whereIn('id',$products->pluck('product_id'))->pluck('sku','id');
        // Category totals use the complete filtered product aggregate, not the top-100 table.
        // Inherit parent categories for variants and use UNION DISTINCT to avoid double membership.
        $categories=null;
        $categoryNames=collect();
        try {
            $memberships=DB::table('product_categories')->select('product_id','category_id')
                ->union(DB::table('products as variant')->join('product_categories as pc','pc.product_id','=','variant.parent_id')
                    ->select('variant.id as product_id','pc.category_id'));
            $categories=DB::query()->fromSub(clone $combined,'category_products')
                ->joinSub($memberships,'membership','membership.product_id','=','category_products.product_id')
                ->select('membership.category_id')
                ->selectRaw('SUM(views) AS views,SUM(additions) AS additions,SUM(purchased) AS purchased')
                ->groupBy('membership.category_id')->orderByDesc('purchased')->orderByDesc('views')->get();
            $categoryNames=DB::table('category_translations')->whereIn('category_id',$categories->pluck('category_id'))
                ->where('locale',app()->getLocale())->orderBy('id')->pluck('name','category_id');
        } catch (\Throwable $e) {
            // An optional reporting query must never prevent the existing dashboard from opening.
            $categories=null;
            try { logger()->warning('AnalyticsPro category report unavailable',['exception'=>get_class($e)]); } catch (\Throwable) {}
        }
        $platforms=require __DIR__.'/../Config/platforms.php';
        $stored=Credential::query()->where('channel_code',$channel)->pluck('provider')->all();
        $mapping=app(\App\AnalyticsPro\Integrations\MappingPreview::class)->all();
        $active=$settings->enabled($channel);
        $behavior=$settings->behavior($channel);
        // Authoritative orders from core tables; not inferred from browser data.
        $channelId=Channel::query()->where('code',$channel)->value('id');
        $orders=DB::table('orders')->where('channel_id',$channelId)->where('created_at','>=',$since)
            ->whereNotIn('status',['canceled','fraud'])->selectRaw('order_currency_code AS currency,COUNT(*) AS orders,SUM(grand_total) AS total')->groupBy('order_currency_code')->get();
        return view('analytics-pro::dashboard',compact('channels','channel','days','counts','revenue','daily','platforms','stored','active','behavior','orders','products','names','mapping','pageViews','pageViewEnabled','automaticBehavior','categories','categoryNames')); 
    }
    private function column(string $alias,string $column): string
    {
        return DB::connection()->getQueryGrammar()->wrap($alias.'.'.$column);
    }
    public function credential(Request $request)
    {
        $this->authorizeAccess('marketing.analytics_pro.credentials');
        $platforms=require __DIR__.'/../Config/platforms.php';
        $allowed=array_keys(array_filter($platforms,fn($p)=>$p['secret']!==null));
        $validator=\Illuminate\Support\Facades\Validator::make($request->only(['channel','provider','secret','remove']),['channel'=>'required|exists:channels,code','provider'=>'required|in:'.implode(',',$allowed),'secret'=>'nullable|string|max:4096','remove'=>'nullable|boolean']);
        if ($validator->fails()) return redirect()->route('admin.marketing.analytics_pro.index')->withErrors($validator);
        $data=$validator->validated();
        $key=['channel_code'=>$data['channel'],'provider'=>$data['provider']];
        if ($request->boolean('remove')) Credential::query()->where($key)->delete();
        elseif (filled($data['secret']??null)) Credential::query()->updateOrCreate($key,['secret'=>$data['secret']]);
        // Do not flash credential values into the session.
        return redirect()->route('admin.marketing.analytics_pro.index',['channel'=>$data['channel']])->with('success','Credential updated. External delivery remains disabled.');
    }
}
