<?php
namespace App\AnalyticsPro\Http;
use App\AnalyticsPro\Services\Commerce;
use App\AnalyticsPro\Services\Recorder;
use App\AnalyticsPro\Services\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\Checkout\Facades\Cart;

final class ShopController
{
    public function state(Request $request, Settings $settings)
    {
        $enabled=$settings->trackingAvailable();
        return response()->json(['enabled'=>$enabled,'allowed'=>$enabled && $settings->canCollect(),'anonymousBehavior'=>$settings->automaticBehavior(),'csrf'=>$request->session()->token(),'externalAllowed'=>false,'moduleEnabled'=>$settings->enabled(),'pageViewEnabled'=>$settings->pageViewsEnabled()])->header('Cache-Control','private, no-store');
    }
    public function consent(Request $request, Settings $settings)
    {
        $request->validate(['analytics'=>'required|boolean']);
        abort_unless($settings->behavior(),403);
        $channel=$settings->channel(); $key='analytics_pro.consent.'.$channel;
        $old=$request->session()->get($key);
        $receipt=(string) Str::uuid();
        DB::transaction(function () use ($old,$receipt,$request,$channel) {
            if (is_string($old)) DB::table('analytics_pro_consent')->where('receipt',$old)->where('channel_code',$channel)->update(['analytics'=>false,'expires_at'=>now()]);
            DB::table('analytics_pro_consent')->insert(['receipt'=>$receipt,'channel_code'=>$channel,'analytics'=>$request->boolean('analytics'),'decided_at'=>now(),'expires_at'=>now()->addDays(90)]);
        });
        $request->session()->put($key,$receipt);
        return response()->json(['allowed'=>$request->boolean('analytics')])->header('Cache-Control','private, no-store');
    }
    public function collect(Request $request, Settings $settings, Recorder $recorder, Commerce $commerce)
    {
        if (! $settings->canCollect()) return response()->noContent();
        $data=$request->validate([
            'event_id'=>$settings->automaticBehavior() ? 'sometimes|uuid' : 'required|uuid',
            'event'=>'required|in:view_item,view_item_list,select_item,search,view_cart',
            'items'=>'sometimes|array|max:100','items.*'=>'integer|min:1',
            'list'=>'sometimes|in:category,search,other',
        ]);
        $event=$data['event']; $channel=$settings->channel();
        $items=[]; $currency=null; $value=null;
        if ($event==='view_cart') {
            $cart=Cart::getCart();
            $items=array_values($commerce->snapshot($cart));
            $currency=$cart?->cart_currency_code;
            $value=Commerce::value($items);
        } elseif ($event!=='search') {
            $ids=array_values(array_unique($data['items']??[]));
            // Only existing, visible products assigned to the active channel.
            $valid=DB::table('product_flat')->whereIn('product_id',$ids)->where('channel',$channel)
                ->where('status',1)->where('visible_individually',1)->distinct()->pluck('product_id')->map(fn($id)=>(int)$id)->all();
            foreach ($ids as $id) if (in_array((int)$id,$valid,true)) $items[]=['item_id'=>(string)$id,'quantity'=>1];
            if (! $items) return response()->noContent();
            // A simple product's one-unit final display price is available from the same
            // type API used by the storefront ProductResource. Do not guess a selected
            // variant price for configurable products or query the entire impression list.
            if (in_array($event,['view_item','select_item'],true) && count($items) === 1) {
                try {
                    $product = \Webkul\Product\Models\Product::query()->find((int)$items[0]['item_id']);
                    if ($product && $product->type === 'simple') {
                        $prices = $product->getTypeInstance()->getProductPrices();
                        $price = $prices['final']['price'] ?? null;
                        $code = core()->getCurrentCurrencyCode();
                        if (is_numeric($price) && is_finite((float)$price) && (float)$price >= 0 && is_string($code) && preg_match('/\A[A-Z]{3}\z/',$code)) {
                            $items[0]['price'] = round((float)$price,2);
                            $currency = $code; $value = $items[0]['price'];
                        }
                    }
                } catch (\Throwable) { /* The existing impression still counts if a price cannot be resolved. */ }
            }
        }
        $recorder->safe(fn () => $recorder->record($event,$channel,['items'=>$items,'item_list_id'=>$data['list']??'other'],$currency,$value,null,'browser',$data['event_id']??null));
        return response()->noContent();
    }
}
