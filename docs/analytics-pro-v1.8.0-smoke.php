<?php
// Offline unit-style contract checks. No real Laravel application, DB or Google network calls.
namespace Illuminate\Http {
    class Request {
        public $headers;
        public $receipt=null; public array $cookies=[]; public function cookie($key){return $this->cookies[$key]??null;} public function boolean($key){return filter_var($this->input[$key]??false,FILTER_VALIDATE_BOOLEAN);}
        public array $stored=[]; public array $input=[]; public int $orderId=42; public function validate($rules){return $this->input;}
        public function __construct(public string $page='other',public string $id='session-a') { $this->headers=new class {public array $values=[];public function get($key){return $this->values[$key]??null;}}; }
        public function hasSession(){return true;} public function getSchemeAndHttpHost(){return "https://example.test";}
        public string $routeName='shop.checkout.onepage.success'; public function routeIs(...$routes){return in_array($this->routeName,$routes,true) || (in_array('shop.*',$routes,true) && str_starts_with($this->routeName,'shop.'));}
        public function session(){return new class($this) {public function __construct(public $request){}public function get($key,$default=null){return $key==='order_id'?$this->request->orderId:($this->request->stored[$key]??(str_contains($key,'consent')?$this->request->receipt:$default));}public function keep($keys){$this->request->stored['_flash.new']=array_values(array_unique(array_merge($this->request->stored['_flash.new']??[], $keys)));$this->request->stored['_flash.old']=array_values(array_diff($this->request->stored['_flash.old']??[], $keys));}public function put($key,$value){$this->request->stored[$key]=$value;}public function token(){return 'test';}public function getId(){return $this->request->id;}};}
        public function query($key){return $this->page;} public function route(){return new class($this->routeName){public function __construct(private $name){} public function getName(){return $this->name;}};}
    }
}
namespace Illuminate\Support\Facades {
    // Test double only: production uses Laravel authenticated encryption.
    class Crypt {public static array $tokens=[];public static function encryptString($value){$token=bin2hex(random_bytes(16));self::$tokens[$token]=$value;return $token;}public static function decryptString($token){return self::$tokens[$token]??throw new \RuntimeException('invalid token');}}
    class Cache {
        public static array $data=[]; public static bool $lockFails=false; public static bool $addFails=false;
        public static function get($key,$default=null){$v=self::$data[$key]??$default;if(str_starts_with($key,'ap:google-dispatch:') && is_array($v) && ($v['expires']??0)<=microtime(true)){unset(self::$data[$key]);return $default;}return $v;}
        public static function add($key,$value,$ttl){if(self::$addFails)throw new \RuntimeException('cache unavailable');if(self::get($key)!==null)return false;self::$data[$key]=$value;return true;}
        public static function put($key,$value,$ttl){self::$data[$key]=$value;}
        public static function lock($key,$seconds){if(self::$lockFails)throw new \RuntimeException("cache lock unavailable");return new class {public function block($seconds,$fn){return $fn();}};}
    }
    class DB { public static array $keys=[]; public static function transactionLevel(){return 0;} public static function table($table){if($table!=='analytics_pro_transaction_keys')throw new \RuntimeException('unexpected table');return new class {private $key; public function where($field,$value){$this->key=$value;return $this;}public function exists(){return isset(DB::$keys[$this->key]);}public function insertOrIgnore($row){DB::$keys[$row['deduplication_key']]=true;}};} }
}
namespace Illuminate\Support {class Str {public static function uuid(){static $n=0;return sprintf('12345678-0000-4000-8000-%012d',++$n);}}}
namespace App\AnalyticsPro\Services {
    final class Settings {public function channel():string{return 'default';}public function enabled(?string $channel=null):bool{return $GLOBALS['module'];}public function get($key){return $key === 'offline_purchase' && !empty($GLOBALS['localCodOnPlacement']);}}
    final class Recorder {public function safe($fn){$fn();}}
}
namespace Webkul\Sales\Models {class Order {public static $order; public static function query(){return new class {public function with($items){return $this;} public function find($id){return $id===42?Order::$order:null;}};}}}
namespace {
    use App\AnalyticsPro\Services\GoogleTagPolicy;
    use App\AnalyticsPro\Services\GoogleJourney;
    use App\AnalyticsPro\Services\GooglePurchase;
    use App\AnalyticsPro\Http\GoogleTagController;
    use App\AnalyticsPro\Http\CheckoutObservation;
    use Illuminate\Http\Request;
    use Webkul\Sales\Models\Order;
    function core(){return new class {public function getConfigData($key,$channel){return $GLOBALS['cfg'][$key]??null;}};}
    function config($key,$default=null){return ['app.key'=>'test-key-only','analytics_pro_google.trusted_country_header'=>'CF-IPCountry'][$key]??$default;}
    function route($name,$params=[],$absolute=true){return match($name){'shop.home.index'=>'/','shop.checkout.onepage.success'=>'/checkout/onepage/success',default=>'/contact-us'};}
    function request(){return $GLOBALS['request'];}
    function abort_unless($condition,$code){if(!$condition)throw new \RuntimeException('HTTP '.$code);}
    function app($class){return $GLOBALS['instances'][$class]??new $class;}
    function response(){return new class {public function json($data,$status=200){return new class($data){public function __construct(public $data){}public function cookie(...$args){$GLOBALS['testCookie']=$args;return $this;}public function header($key,$value){if($value!=='private, no-store')throw new \RuntimeException('Unsafe cache');return $this->data;}};}};}
    function check($ok,$label){if(!$ok)throw new \RuntimeException($label);echo "PASS $label\n";}
    foreach(['Services/GoogleTagPolicy.php','Services/GoogleJourney.php','Services/GooglePurchase.php','Http/GoogleTagController.php','Http/CheckoutObservation.php','Http/PreserveCheckoutFlash.php'] as $file) require __DIR__.'/../app/AnalyticsPro/'.$file;
    $cfg=[];$module=true;$request=new Request;
    function setting($provider,$key,$val){$GLOBALS['cfg']['analytics_pro.integrations.'.$provider.'.'.$key]=$val;}
    setting('gtm','live_enabled','1');setting('gtm','container_id','GTM-TEST');setting('gtm','journey_enabled','1');
    $settings=new \App\AnalyticsPro\Services\Settings;
    $policy=new GoogleTagPolicy($settings);$journey=new GoogleJourney($policy,$settings);$purchase=new GooglePurchase($settings,$journey,$policy);$controller=new GoogleTagController;
    $state=$controller->state($request,$policy,$purchase);
    check($state['mayLoad'] && $state['worldwide'] && $state['container']==='GTM-TEST','worldwide GTM works without US header');
    check($state['journeyEnabled'] && !$state['commerceDelivery'],'journey enabled; Ads disabled by default');
    check($state['adsReason']==='ads-switch-disabled' && !$state['adsSwitchEnabled'],'missing Ads switch distinguished');
    setting('google_ads','standard_purchase_enabled','1');
    $state=$controller->state($request,$policy,$purchase);check($state['adsReason']==='ads-conversion-id-invalid' && !$state['adsIdValid'],'invalid Ads ID distinguished');
    setting('google_ads','conversion_id','AW-123');
    $state=$controller->state($request,$policy,$purchase);check($state['adsReason']==='ads-purchase-label-invalid' && !$state['adsLabelValid'],'invalid Ads label distinguished');
    setting('google_ads','purchase_label','testLabel');
    $state=$controller->state($request,$policy,$purchase);check($state['commerceDelivery'] && $state['adsIdValid'] && $state['adsLabelValid'],'valid configuration ready');
    setting('google_ads','standard_purchase_enabled','0');setting('google_ads','conversion_id',null);setting('google_ads','purchase_label',null);
    setting('gtm','direct_google','1');setting('ga4','measurement_id','G-TEST');
    $state=$controller->state($request,$policy,$purchase);check($state['directGoogle'] && $state['measurementId']==='G-TEST' && $state['container']===null,'direct mode mutually exclusive with GTM');
    setting('ga4','measurement_id','invalid');check(!$controller->state($request,$policy,$purchase)['mayLoad'],'invalid direct measurement ID fails closed');setting('ga4','measurement_id','G-TEST');
    foreach(['Sec-GPC','DNT'] as $signal){$request->headers->values=[$signal=>'1'];check(!$journey->allowed($request) && !$controller->state($request,$policy,$purchase)['mayLoad'],'honor '.$signal);}
    $request->headers->values=[];$request->receipt=['granted'=>false,'expires'=>time()+3600];check(!$journey->allowed($request),'saved opt-out preserved');$request->receipt=null;
    setting('gtm','journey_enabled','0');check(!$journey->allowed($request),'new journey switch disables buffer');setting('gtm','journey_enabled','1');
    $journey->enqueue('view_item');$journey->enqueue('add_to_cart', [['item_id'=>'SECRET','quantity'=>2]], 'USD', 24.50);$journey->enqueue('purchase');
    $entries=$journey->pending($request,[]);check(array_column($entries,'name')===['view_item','add_to_cart'],'only allowed behavior event names queued');
    check(array_keys($entries[0])===['id','name','expires'],'unknown quantity not fabricated');
    check($entries[1]['quantity']===2 && $entries[1]['currency']==='USD' && $entries[1]['value']===24.5 && !str_contains(json_encode($entries),'SECRET'),'aggregate quantities and totals, no real SKU');
    check(GoogleJourney::aggregate([['quantity'=>3]], 'BAD!', 5)===['quantity'=>3],'invalid currency omitted');
    check(count($journey->pending(new Request('other','session-b'),[]))===0,'different session cannot read queue');
    $entries=$journey->pending($request,[$entries[0]['id']]);check(count($entries)===1 && $entries[0]['name']==='add_to_cart','ack removes one event and preserves others');
    $proceed='shop.erosallure.checkout.proceed';$shipping='shop.erosallure.checkout.shipping';
    check(CheckoutObservation::steps($proceed,['step'=>'review'],true,true)===['add_shipping_info','add_payment_info'],'automatic shipping and automatic payment');
    check(CheckoutObservation::steps($proceed,['step'=>'payment'],true,false)===['add_shipping_info'],'automatic shipping only');
    check(CheckoutObservation::steps($proceed,['step'=>'shipping'],false,false)===[],'shipping selection still pending');
    check(CheckoutObservation::steps($shipping,['step'=>'review'],true,true)===['add_shipping_info','add_payment_info'],'manual shipping and automatic payment');
    check(CheckoutObservation::steps('shop.checkout.onepage.payment_methods.store',['cart'=>[]],true,true)===['add_payment_info'],'manual payment');
    check(CheckoutObservation::steps($proceed,['redirect_url'=>'/cart','step'=>'review'],true,true)===[],'redirect not a successful checkout transition');
    $order=new class {public $id=42,$status='processing',$grand_total=59.99,$grand_total_invoiced=59.99,$shipping_amount=0,$shipping_discount_amount=0,$tax_amount=4.00,$items,$order_currency_code='USD',$increment_id='ORDER-42',$paid=true,$exists=true,$payment,$channel;public function __construct(){$this->items=[(object)['qty_ordered'=>2]];$this->payment=(object)['method'=>'paypal_smart_button'];$this->channel=(object)['code'=>'default'];}public function invoices(){return new class($this->paid,$this->exists){public function __construct(public $paid,public $exists){}public function exists(){return $this->exists;}public function where($a,$b,$c){$this->exists=!$this->paid && $this->exists;return $this;}public function whereNull($field){$this->exists=false;return $this;}};}};
    Order::$order=$order;
    check(GooglePurchase::eligible($order,false),'fully invoiced paid order eligible');
    $order->paid=false;check(!GooglePurchase::eligible($order,false),'unpaid invoice rejected');$order->paid=true;
    $order->grand_total_invoiced=20;check(!GooglePurchase::eligible($order,false),'partially paid rejected');$order->grand_total_invoiced=59.99;
    $order->status='canceled';check(!GooglePurchase::eligible($order,false),'cancelled rejected');$order->status='processing';
    $order->exists=false;check(!GooglePurchase::eligible($order,false),'invoice must exist');$order->exists=true;
    $order->grand_total_invoiced=0;$order->payment->method='cashondelivery';check(!GooglePurchase::eligible($order,false) && !GooglePurchase::eligible($order,true),'unpaid COD excluded regardless of local placement setting');$order->grand_total_invoiced=59.99;$order->payment->method='paypal_smart_button';
    check($purchase->inspect($request)['reason']==='no-authorized-order-context','missing success context diagnosed');
    $token=$purchase->contextToken($request,$order);
    check(is_string($token) && $token!=='' ,'authorized success creates token');
    check($purchase->inspect($request,$token)['reason']==='eligible-pending','token restores missing session and cache context');
    check($purchase->inspect(new Request('other','session-b'),$token)['reason']==='invalid-success-context','token rejected in another session');
    check($purchase->inspect($request,'invalid')['reason']==='invalid-success-context','tampered token rejected');
    $order->grand_total_invoiced=59.98999999999999;
    check(GooglePurchase::eligible($order,false),'4-decimal total handles binary rounding');
    $order->grand_total_invoiced=59.9899;
    check(GooglePurchase::eligibilityReason($order,false)==='invoice-total-below-order-total','real underpayment still rejected');
    $order->grand_total_invoiced=59.99;
    $order->exists=false;check(GooglePurchase::eligibilityReason($order,false)==='no-invoice','missing invoice distinct diagnosis');$order->exists=true;
    $purchase->remember($request,$order);
    \Illuminate\Support\Facades\Cache::$data=[];
    $p=$purchase->pending($request);
    check($p!==null,'authorized session fallback survives cache eviction');
    $localCodOnPlacement = true;
    $order->payment->method = 'cashondelivery';
    $order->exists = false;
    $order->grand_total_invoiced = 0;
    $unpaid = $purchase->inspect($request);
    check($unpaid['reason'] === 'cod-awaiting-payment' && $unpaid['purchase'] === null, 'Google excludes uninvoiced COD with local placement counting enabled');
    $order->exists = true;
    $order->paid = false;
    check($purchase->inspect($request)['purchase'] === null, 'Google excludes a pending COD invoice');
    $order->paid = true;
    $order->grand_total_invoiced = 20;
    check($purchase->inspect($request)['purchase'] === null, 'Google excludes partly paid COD');
    $order->grand_total = $order->grand_total_invoiced = 0;
    check($purchase->inspect($request)['reason'] === 'zero-order-total', 'Google excludes zero-value COD');
    $order->grand_total = $order->grand_total_invoiced = 59.99;
    check($purchase->inspect($request)['purchase']['value'] === 55.99, 'Google accepts paid COD at its real merchandise value');
    $order->payment->method = 'paypal_smart_button';
    $localCodOnPlacement = false;
    $order->paid=false;check($purchase->inspect($request)['reason']==='invoice-not-paid','unpaid reason diagnosed');$order->paid=true;
    check($p['ga4'] && !$p['ads'] && $p['value']===55.99 && $p['ads_value']===55.99 && $p['quantity']===2 && $p['tax']===4.0 && $p['currency']==='USD' && preg_match('/^[a-f0-9]{64}$/',$p['transaction_id']),'server order value and opaque purchase identity');
    check($purchase->pending(new Request('other','session-b'))===null,'purchase isolated by session');
    $purchase->acknowledge($request,$p['transaction_id'],['ga4']);check(!$purchase->pending($request)['ga4'],'repeat acknowledged GA4 purchase suppressed');
    setting('gtm','us_sitewide','1');setting('google_ads','standard_purchase_enabled','1');setting('google_ads','conversion_id','AW-123');setting('google_ads','purchase_label','testLabel');
    check($purchase->pending($request)['ads'],'worldwide Ads eligible without any country header');
    foreach ([[], ['CF-IPCountry'=>'AL'], ['CF-IPCountry'=>'DE'], ['CF-IPCountry'=>'US'], ['CF-IPCountry'=>'XX']] as $headers) {
        $request->headers->values=$headers;
        $state=$controller->state($request,$policy,$purchase);
        check($state['commerceDelivery'] && $state['adsReason']==='ready' && $state['adsScope']==='worldwide' && $purchase->pending($request)['ads'], 'worldwide state/purchase parity '.json_encode($headers));
    }
    setting('gtm','us_sitewide','0');$request->headers->values=[];
    check($controller->state($request,$policy,$purchase)['commerceDelivery'] && $purchase->pending($request)['ads'],'worldwide independent of US mode');
    setting('gtm','us_sitewide','1');setting('gtm','worldwide_sitewide','0');
    check(!$controller->state($request,$policy,$purchase)['commerceDelivery'] && $purchase->pending($request)===null,'optional US-only fails closed without header');
    $request->headers->values=['CF-IPCountry'=>'AL'];check(!$controller->state($request,$policy,$purchase)['commerceDelivery'],'optional US-only rejects non-US');
    $request->headers->values=['CF-IPCountry'=>'US'];check($controller->state($request,$policy,$purchase)['commerceDelivery'] && $purchase->pending($request)['ads'],'optional US-only accepts US');
    setting('gtm','worldwide_sitewide','1');setting('gtm','us_sitewide','0');$request->headers->values=[];
    setting('google_ads','standard_purchase_enabled','0');check(!$controller->state($request,$policy,$purchase)['commerceDelivery'] && !$purchase->pending($request)['ads'],'explicit Ads off honored worldwide');
    setting('google_ads','standard_purchase_enabled','1');setting('google_ads','conversion_id','123');check(!$controller->state($request,$policy,$purchase)['commerceDelivery'] && !$purchase->pending($request)['ads'],'invalid Ads ID rejected worldwide');setting('google_ads','conversion_id','AW-123');
    $request->headers->values=['Sec-GPC'=>'1'];check(!$controller->state($request,$policy,$purchase)['commerceDelivery'] && $purchase->pending($request)===null,'worldwide Ads honors opt-out');$request->headers->values=[];
    setting('gtm','us_sitewide','1');
    $request->headers->values=['CF-IPCountry'=>'US'];$p=$purchase->pending($request);check($p['ads'] && !$p['ga4'],'separate Ads acknowledgment');
    $purchase->acknowledge($request,$p['transaction_id'],['ads']);check(!$purchase->pending($request)['ads'],'repeat Ads purchase suppressed');
    check($purchase->inspect($request)['reason']==='already-dispatched','dispatch status diagnosed');
    // Regression: a freshly authorized paid order can be prepared even when the behavioral cache lock fails.
    \Illuminate\Support\Facades\DB::$keys=[];
    \Illuminate\Support\Facades\Cache::$data=[];
    \Illuminate\Support\Facades\Cache::$lockFails=true;
    $request->stored=[];
    $snapshot=$purchase->prepareSuccess($request,$order);
    check($snapshot['reason']==='eligible-pending' && is_string($snapshot['context']) && $snapshot['purchase']['ga4'],'controller success snapshot independent of behavioral cache lock');
    $request->input=['success_context'=>$snapshot['context'],'delivery_owner'=>$snapshot['deliveryOwner']];
    $result=$controller->purchase($request,$journey,$purchase);
    check($result['purchase']['value']===55.99 && $result['purchase']['ads_value']===55.99,'separate purchase endpoint returns verified amounts despite failed cache lock');
    $request->input=['behavior_only'=>true];
    $behavior=$controller->journey($request,$journey,$purchase);
    check(($behavior['retry']??false)===true,'behavioral cache failure remains isolated');
    $request->input=['success_context'=>$snapshot['context'],'purchase_transaction'=>$snapshot['purchase']['transaction_id'],'destinations'=>['ga4','ads']];
    $result=$controller->purchase($request,$journey,$purchase);
    check($result['purchaseReason']==='already-dispatched','independent acknowledgment preserves persistent dedup');
    $request->input=['success_context'=>'tampered'];
    check($controller->purchase($request,$journey,$purchase)['purchaseReason']==='invalid-success-context','invalid supplied token cannot fall back to stale order');
    $request->orderId=43;
    check($purchase->prepareSuccess($request,$order)['reason']==='no-authorized-order-context','controller cannot prepare unrelated order');
    $request->orderId=42;
    $order->exists=false;
    check($purchase->prepareSuccess($request,$order)['reason']==='no-invoice','success page does not turn unpaid order into purchase');
    $order->exists=true;
    $request->headers->values=['Sec-GPC'=>'1'];
    check($purchase->prepareSuccess($request,$order)['purchase']===null,'success snapshot honors opt-out');
    $request->headers->values=[];
    \Illuminate\Support\Facades\DB::$keys=[];\Illuminate\Support\Facades\Cache::$data=[];
    $request->stored=['_flash.new'=>['order_id']];$request->routeName='shop.checkout.onepage.orders.store';
    $purchase->rememberPlacement($request,$order);
    check($purchase->contextRevision($request)!==null && $purchase->pending($request)['ga4'] && $purchase->pending($request)['ads'],'confirmed placement authorizes both destinations before success navigation');
    $request->stored=[];
    check($purchase->pending($request)['ga4'],'placement cache survives session context loss');
    check($controller->state($request,$policy,$purchase)['purchaseContextAvailable'],'state sees cache-only placement context');
    check($purchase->contextRevision(new Request('other','session-b'))===null,'placement context cannot cross sessions');
    \Illuminate\Support\Facades\Cache::$data=[];
    $purchase->rememberPlacement($request,$order);
    check($purchase->contextRevision($request)===null,'old or missing flash does not authorize placement');
    $request->stored=['_flash.new'=>['order_id']];$request->routeName='shop.checkout.onepage.summary';
    $purchase->rememberPlacement($request,$order);
    check($purchase->contextRevision($request)===null,'unrelated route cannot authorize placement');
    $request->routeName='paypal.smart_button.capture_order';
    $purchase->rememberPlacement($request,$order);
    check($purchase->contextRevision($request)!==null,'confirmed PayPal placement authorized');
    $request->stored=['_flash.old'=>['order_id','warning']];
    $guard=new \App\AnalyticsPro\Http\PreserveCheckoutFlash;
    check($guard->handle($request,fn()=> 'response')==='response' && $request->stored['_flash.new']===['order_id'] && $request->stored['_flash.old']===['warning'],'analytics preserves only order flash and response');
    $success='/checkout/onepage/success';
    check(CheckoutObservation::placementConfirmed('shop.checkout.onepage.orders.store',200,['redirect'=>true,'redirect_url'=>$success],null,$success),'order API success recognized');
    check(!CheckoutObservation::placementConfirmed('shop.checkout.onepage.orders.store',200,['redirect'=>true,'redirect_url'=>'/cart'],null,$success),'cart redirect is not a purchase');
    check(!CheckoutObservation::placementConfirmed('paypal.smart_button.capture_order',400,['success'=>true],null,$success),'failed capture rejected');
    check(CheckoutObservation::placementConfirmed('paypal.smart_button.capture_order',200,['success'=>true],null,$success),'successful capture recognized');
    check(CheckoutObservation::placementConfirmed('paypal.standard.success',302,[],$success,$success),'standard payment success redirect recognized');
    check(!CheckoutObservation::placementConfirmed('paypal.standard.success',302,[],'/cart',$success),'standard cancel redirect rejected');
    setting('google_ads','conversion_id','AW-987654');setting('google_ads','purchase_label','AnotherLabel');setting('ga4','measurement_id','G-OTHER123');
    $state=$controller->state($request,$policy,$purchase);
    check($state['adsId']==='AW-987654' && $state['adsLabel']==='AnotherLabel' && $state['measurementId']==='G-OTHER123','arbitrary admin-provided destinations are used dynamically');
    // Exercise the real observation middleware, not just its predicates.
    $instances=[GooglePurchase::class=>$purchase];
    $observer=new CheckoutObservation;
    $fakeResponse=new class {public $headers;public function __construct(){$this->headers=new class {public function get($key){return null;}};} public function getStatusCode(){return 200;}public function getContent(){return json_encode(['redirect'=>true,'redirect_url'=>'/checkout/onepage/success']);}};
    \Illuminate\Support\Facades\Cache::$data=[];$request->stored=['_flash.new'=>['order_id']];$request->routeName='shop.checkout.onepage.orders.store';
    check($observer->handle($request,fn()=> $fakeResponse)===$fakeResponse && $purchase->contextRevision($request)!==null,'actual observer preserves placement response and stores authorized order');
    \Illuminate\Support\Facades\Cache::$data=[];$request->stored=['_flash.old'=>['order_id']];
    check($observer->handle($request,fn()=> $fakeResponse)===$fakeResponse && $purchase->contextRevision($request)===null,'actual observer does not reuse stale flash');
    // New server dispatch arbitration tests use real production policy and purchase service.
    \Illuminate\Support\Facades\DB::$keys=[];\Illuminate\Support\Facades\Cache::$data=[];
    $request->routeName='shop.checkout.onepage.orders.store';$request->stored=['_flash.new'=>['order_id']];
    $purchase->rememberPlacement($request,$order);
    $request->input=['delivery_page'=>'checkout'];
    $hold=$controller->purchase($request,$journey,$purchase);
    check($hold['purchaseReason']==='awaiting-success-page' && $hold['purchase']===null && $hold['retryAfterMs']>0,'checkout waits for success page after confirmed placement');
    $request->input=['delivery_page'=>'other'];
    check($controller->purchase($request,$journey,$purchase)['purchaseReason']==='awaiting-success-page','other page also honors success priority');
    $request->input=['delivery_page'=>'success'];
    check($controller->purchase($request,$journey,$purchase)['purchaseReason']==='awaiting-success-page','success hint alone cannot bypass priority for placement context');
    $request->routeName='shop.checkout.onepage.success';
    $snapshot=$purchase->prepareSuccess($request,$order);
    check($snapshot['reason']==='eligible-pending' && $snapshot['purchase']['ga4'] && $snapshot['purchase']['ads'] && strlen($snapshot['deliveryOwner'])===32,'success snapshot gets immediate exclusive dispatch lease');
    $competing=$purchase->prepareSuccess($request,$order);
    check($competing['reason']==='dispatch-in-progress' && $competing['purchase']===null,'second success document cannot dispatch same pending transaction');
    $request->input=['success_context'=>$snapshot['context'],'delivery_owner'=>$snapshot['deliveryOwner'],'delivery_page'=>'success'];
    $r=$controller->purchase($request,$journey,$purchase);
    check($r['purchase']['ga4'] && $r['purchase']['ads'] && $r['deliveryOwner']===$snapshot['deliveryOwner'],'same owner recovers pending dispatch through independent endpoint');
    $request->input=['success_context'=>$snapshot['context'],'delivery_owner'=>$snapshot['deliveryOwner'],'purchase_transaction'=>$snapshot['purchase']['transaction_id'],'destinations'=>['ga4'],'ack_only'=>true];
    $r=$controller->purchase($request,$journey,$purchase);
    check($r['purchaseReason']==='ack-only' && $r['purchase']===null && !$purchase->pending($request)['ga4'] && $purchase->pending($request)['ads'],'unload acknowledgment is receipt-only and preserves pending Ads');
    $request->input=['success_context'=>$snapshot['context'],'delivery_owner'=>$snapshot['deliveryOwner']];
    $r=$controller->purchase($request,$journey,$purchase);
    check(!$r['purchase']['ga4'] && $r['purchase']['ads'],'partial acknowledgment suppresses GA4 only');
    $request->input=['success_context'=>$snapshot['context'],'delivery_owner'=>$snapshot['deliveryOwner'],'purchase_transaction'=>$snapshot['purchase']['transaction_id'],'destinations'=>['ads']];
    check($controller->purchase($request,$journey,$purchase)['purchaseReason']==='already-dispatched','both acknowledged destinations cannot be resent');
    // New transaction, delayed navigation: fallback remains available and lease can recover from abandonment.
    $order->increment_id='new-order-test';
    $request->routeName='shop.checkout.onepage.orders.store';$request->stored=['_flash.new'=>['order_id']];
    $purchase->rememberPlacement($request,$order);
    foreach (\Illuminate\Support\Facades\Cache::$data as $k=>&$v) if(str_starts_with($k,'ap:purchase:') && is_array($v)) $v['created_at']-=20; unset($v);
    $request->stored['analytics_pro.google_purchase.default']['created_at']-=20;
    $request->input=['delivery_page'=>'checkout'];$fallback=$controller->purchase($request,$journey,$purchase);
    check($fallback['purchaseReason']==='eligible-pending' && $fallback['purchase']['ga4'] && $fallback['purchase']['ads'],'stalled navigation recovers both destinations after priority window');
    $request->routeName='shop.checkout.onepage.success';$other=$purchase->prepareSuccess($request,$order);
    check($other['reason']==='dispatch-in-progress','late success waits for outstanding recovery lease');
    foreach (\Illuminate\Support\Facades\Cache::$data as $k=>&$v) if(str_starts_with($k,'ap:google-dispatch:') && is_array($v)) $v['expires']-=30; unset($v);
    $request->input=['success_context'=>$other['context'],'delivery_page'=>'success'];$retry=$controller->purchase($request,$journey,$purchase);
    check($retry['purchaseReason']==='eligible-pending' && $retry['purchase']['ga4'] && $retry['purchase']['ads'] && $retry['deliveryOwner']!==$fallback['deliveryOwner'],'abandoned lease expires and permits later success recovery');
    // If cache cannot reserve, preserve existing delivery rather than lose purchases.
    $order->increment_id='cache-failure-order';\Illuminate\Support\Facades\Cache::$addFails=true;
    $degraded=$purchase->prepareSuccess($request,$order);
    check($degraded['deliveryProtection']==='unavailable' && $degraded['purchase']['ga4'] && $degraded['purchase']['ads'],'cache reservation failure retains existing success snapshot delivery');
    \Illuminate\Support\Facades\Cache::$addFails=false;
    $request->headers->values=['Sec-GPC'=>'1'];
    check($purchase->prepareSuccess($request,$order)['purchase']===null,'new dispatch protection does not override opt-out');
    // Storage consent is a separate explicit choice; no changes to purchase eligibility.
    $request=new Request('other','storage-session');
    setting('gtm','live_enabled','1');setting('gtm','worldwide_sitewide','1');setting('gtm','direct_google','1');setting('gtm','journey_enabled','1');
    setting('ga4','measurement_id','G-TEST');setting('google_ads','standard_purchase_enabled','1');setting('google_ads','conversion_id','AW-123');setting('google_ads','purchase_label','testLabel');
    setting('gtm','storage_consent_controls','0');setting('gtm','ads_storage_choice','0');setting('gtm','relax_rdp_on_consent','0');
    $state=$controller->state($request,$policy,$purchase);
    check(!$state['storageControls'] && $state['storageConsent']===null && $state['mayLoad'] && $state['commerceDelivery'],'default cookieless journey and Ads preserved');
    $request->input=['storage_preferences'=>true,'analytics'=>true,'ads'=>true];
    try {$controller->consent($request,$policy);$blocked=false;}catch(\RuntimeException $e){$blocked=$e->getMessage()==='HTTP 403';}
    check($blocked,'disabled preference control rejects grant');
    setting('gtm','storage_consent_controls','1');$state=$controller->state($request,$policy,$purchase);
    check($state['storageControls'] && $state['storageConsent']===null,'enabled controls still default to denied');
    $result=$controller->consent($request,$policy);$args=$GLOBALS['testCookie'];
    check($result['storageConsent']===['analytics'=>true,'ads'=>false],'server rejects Ads storage when admin has not enabled it');
    check($args[0]===$policy->storageCookieName() && $args[2]===90*1440 && $args[5]===true && $args[6]===true && $args[8]==='lax','preference cookie secure HttpOnly SameSite Lax');
    $request->cookies[$args[0]]=$args[1];
    check($controller->state($request,$policy,$purchase)['storageConsent']===['analytics'=>true,'ads'=>false],'explicit analytics preference persists across page requests');
    setting('gtm','ads_storage_choice','1');
    check($controller->state($request,$policy,$purchase)['storageConsent']===null,'new Ads option invalidates old preference scope');
    $result=$controller->consent($request,$policy);$args=$GLOBALS['testCookie'];$request->cookies[$args[0]]=$args[1];
    check($result['storageConsent']===['analytics'=>true,'ads'=>true] && $controller->state($request,$policy,$purchase)['storageConsent']===$result['storageConsent'],'separate Ads storage choice persists only when authorized');
    $request->headers->values=['Sec-GPC'=>'1'];
    check($controller->state($request,$policy,$purchase)['storageConsent']===null && !$controller->state($request,$policy,$purchase)['mayLoad'],'GPC overrides saved grant');
    try {$controller->consent($request,$policy);$blocked=false;}catch(\RuntimeException $e){$blocked=$e->getMessage()==='HTTP 403';}check($blocked,'GPC rejects consent write');
    $request->headers->values=[];setting('ga4','measurement_id','G-NEW');
    check($controller->state($request,$policy,$purchase)['storageConsent']===null,'changed destination invalidates previous preference');
    setting('ga4','measurement_id','G-TEST');$request->cookies[$args[0]]='tampered';
    check($controller->state($request,$policy,$purchase)['storageConsent']===null,'tampered preference fails closed');
    $request->input=['storage_preferences'=>true,'analytics'=>false,'ads'=>false];$result=$controller->consent($request,$policy);$args=$GLOBALS['testCookie'];$request->cookies[$args[0]]=$args[1];
    check($controller->state($request,$policy,$purchase)['storageConsent']===['analytics'=>false,'ads'=>false] && $controller->state($request,$policy,$purchase)['commerceDelivery'],'withdrawal retains existing cookieless delivery');
    setting('gtm','direct_google','0');check(!$controller->state($request,$policy,$purchase)['storageControls'],'GTM mode unchanged; its consent managed separately');
    echo "All offline PHP checks passed.\n";

    // v1.7.9: anonymous line prices are real, not computed as an average of the cart.
    $a=[['item_id'=>'private-a','quantity'=>1,'price'=>18.30],['item_id'=>'private-b','quantity'=>1,'price'=>35.39]];
    $ag=GoogleJourney::aggregate($a,'USD',53.69);
    $lines=GoogleJourney::lines($a,$ag);
    check(count($lines)===2 && $lines[0]['price']===18.30 && $lines[1]['price']===35.39 && !str_contains(json_encode($lines),'private'),'two real net price lines, no sensitive identifier');
    check(GoogleJourney::lines($a,['quantity'=>2,'currency'=>'USD','value'=>36.60])===[['quantity'=>1],['quantity'=>1]],'mismatching prices omitted, never averaged');
    check(GoogleJourney::lines([['quantity'=>3]],['quantity'=>3])===[['quantity'=>3]],'unpriced list does not fabricate a price');
    check(GoogleJourney::lines([['quantity'=>2,'price'=>12.345]],['quantity'=>2,'currency'=>'USD','value'=>24.69])===[['quantity'=>2]],'discount rounding mismatch does not invent a cent');
    check(GoogleJourney::sourceGroup('https://example.test/search?q=private','https://example.test')==='search','safe source group strips search terms');
    check(GoogleJourney::sourceGroup('https://other.test/checkout/onepage','https://example.test')===null,'cross-origin referrer not accepted');
    check(GoogleJourney::sourceGroup('https://example.test/private-slug','https://example.test')===null,'unknown product paths not transmitted');
    \Illuminate\Support\Facades\Cache::$data=[];\Illuminate\Support\Facades\Cache::$lockFails=false;\Illuminate\Support\Facades\Cache::$addFails=false;$request->routeName='shop.checkout.onepage.index';$request->headers->values=[];$request->receipt=null;
    $journey->enqueue('begin_checkout',$a,'USD',53.69,[],'cart-1');
    $pending=$journey->pending($request,[]);check(count($pending)===1 && count($pending[0]['lines'])===2,'checkout queues real line quantities');
    $journey->pending($request,[$pending[0]['id']]);
    $journey->enqueue('begin_checkout',$a,'USD',53.69,[],'cart-1');
    check($journey->pending($request,[])===[],'checkout refresh after ack does not queue duplicate');
    $journey->enqueue('begin_checkout',$a,'USD',53.69,[],'cart-2');
    check(count($journey->pending($request,[]))===1,'new cart still creates begin checkout');
    $request->routeName='shop.api.checkout.cart.store';$request->headers->values=['Referer'=>'https://example.test/'];
    $journey->enqueue('add_to_cart',$a,'USD',53.69);
    $pending=$journey->pending($request,[]);check($pending[1]['sourceGroup']==='home','cart action retains originating page group');
    $journey->enqueue('add_shipping_info',$a,'USD',53.69,['shipping_tier'=>'free_free','private'=>'SECRET']);
    $journey->enqueue('add_payment_info',$a,'USD',53.69,['payment_type'=>'paypal_smart_button','email'=>'secret@example.test']);
    $pending=$journey->pending($request,[]);check($pending[2]['shippingTier']==='Free shipping' && $pending[3]['paymentType']==='paypal_smart_button' && !str_contains(json_encode($pending),'secret'),'shipping and payment labels limited to known codes');
    // Independently inspect an actual-shaped paid order with shipping discount and tax.
    \Illuminate\Support\Facades\DB::$keys=[];\Illuminate\Support\Facades\Cache::$data=[];
    $order->status='processing';$order->paid=true;$order->exists=true;$order->grand_total=60.69;$order->grand_total_invoiced=60.69;$order->shipping_amount=5;$order->shipping_discount_amount=2;$order->tax_amount=4;$order->items=[(object)['qty_ordered'=>1,'price'=>18.30,'discount_amount'=>0],(object)['qty_ordered'=>1,'price'=>35.39,'discount_amount'=>0]];
    $request->routeName='shop.checkout.onepage.success';$request->orderId=42;
    $p=$purchase->prepareSuccess($request,$order)['purchase'];
    check(is_array($p) && $p['value']===53.69 && $p['ads_value']===53.69 && $p['shipping']===3.0 && $p['tax']===4.0 && $p['lines']===[['quantity'=>1,'price'=>18.30],['quantity'=>1,'price'=>35.39]],'verified purchase line totals and net shipping, identical Ads merchandise value');
}
