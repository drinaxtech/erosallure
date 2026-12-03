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
            // Displayed one-unit prices, not a selected configurable variant or a cart quote.
            // Batch-load the product price indices; preserve impression counts if any price is unknown.
            if (in_array($event,['view_item','select_item','view_item_list'],true)) {
                try {
                    $code = core()->getCurrentCurrencyCode();
                    if (is_string($code) && preg_match('/\A[A-Z]{3}\z/',$code)) {
                        $products = \Webkul\Product\Models\Product::query()->with('price_indices')
                            ->whereIn('id',array_column($items,'item_id'))->get()->keyBy('id');
                        $priced = $items; $complete = true;
                        foreach ($priced as &$item) {
                            $product = $products->get((int)$item['item_id']);
                            if (!$product || !in_array($product->type,['simple','configurable'],true)) { $complete = false; break; }
                            $type = $product->getTypeInstance();
                            // Configurable product's displayed minimum is in base currency.
                            // Require an index: never interpret a missing variant price as zero.
                            if ($product->type === 'configurable' && !$type->getPriceIndex()) { $complete = false; break; }
                            $basePrice = $type->getMinimalPrice();
                            if (!is_numeric($basePrice) || !is_finite((float)$basePrice) || (float)$basePrice < 0) { $complete = false; break; }
                            $price = core()->convertPrice((float)$basePrice);
                            if (!is_numeric($price) || !is_finite((float)$price) || (float)$price < 0 || (float)$price > 100000000) { $complete = false; break; }
                            $item['price'] = round((float)$price,2);
                        }
                        unset($item);
                        if ($complete) { $items = $priced; $currency = $code; $value = Commerce::value($items); }
                    }
                } catch (\Throwable) { /* Missing price never suppresses a valid impression. */ }
            }
        }
        $recorder->safe(fn () => $recorder->record($event,$channel,['items'=>$items,'item_list_id'=>$data['list']??'other'],$currency,$value,null,'browser',$data['event_id']??null));
        return response()->noContent();
    }
}
