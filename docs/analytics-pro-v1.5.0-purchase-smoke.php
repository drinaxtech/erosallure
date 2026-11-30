<?php
namespace App\AnalyticsPro\Services {
    final class Settings {
        public function channel(): string { return 'default'; }
        public function enabled(?string $channel=null): bool { return true; }
        public function get($name,$channel=null): mixed { return $GLOBALS['cod']??false; }
    }
}
namespace {
    function core(){return new class{function getConfigData($key,$channel){return $GLOBALS['configValues'][$key]??null;}};}
    function route($name,$params,$absolute){return '/';}
    function config($name,$default=null){return match($name){'app.key'=>'test-secret-only','analytics_pro_google.trusted_country_header'=>'CF-IPCountry',default=>$default};}
    require __DIR__.'/../app/AnalyticsPro/Services/GoogleTagPolicy.php';
    require __DIR__.'/../app/AnalyticsPro/Services/GooglePurchase.php';
    $configValues=['analytics_pro.integrations.gtm.container_id'=>'GTM-TEST','analytics_pro.integrations.gtm.live_enabled'=>'1','analytics_pro.integrations.gtm.us_sitewide'=>'1','analytics_pro.integrations.google_ads.standard_purchase_enabled'=>'1','analytics_pro.integrations.google_ads.conversion_id'=>'AW-123','analytics_pro.integrations.google_ads.purchase_label'=>'Test_Label'];
    $settings=new \App\AnalyticsPro\Services\Settings;
    $service=new \App\AnalyticsPro\Services\GooglePurchase($settings,new \App\AnalyticsPro\Services\GoogleTagPolicy($settings));
    $session=new class {public $data=['order_id'=>123];function get($k){return $this->data[$k]??null;}function put($k,$v){$this->data[$k]=$v;}function forget($k){unset($this->data[$k]);}};
    $req=new class($session){public $headers;public $page='success';public $validRoute=true;function __construct(public $s){$this->headers=new class{public $v=['CF-IPCountry'=>'US'];function get($k){return $this->v[$k]??null;}};}function routeIs($r){return $this->validRoute;}function hasSession(){return true;}function session(){return $this->s;}function query($k){return $this->page;}};
    $order=new class {public $id=123,$status='processing',$grand_total=10,$grand_total_invoiced=10,$payment=null,$channel,$unpaid=false;function __construct(){$this->channel=(object)['code'=>'default'];}function invoices(){return $this;}function where(...$a){return $this;}function exists(){return $this->unpaid;}};
    $n=0;function check($b,$name){global $n;if(!$b)throw new \RuntimeException($name);echo "PASS $name\n";$n++;}
    check($service->enabled('default'),'valid configuration');
    $service->remember($order,$req);$id=$service->pending($req);check(is_string($id)&&strlen($id)===64,'paid order yields opaque ID');
    $service->remember($order,$req);check($service->pending($req)===$id,'stable transaction ID');
    $req->page='other';check($service->pending($req)===null,'other page no pending event');$req->page='success';
    $order->status='canceled';$service->remember($order,$req);check($service->pending($req)===null,'cancelled excluded');$order->status='processing';
    $order->unpaid=true;$service->remember($order,$req);check($service->pending($req)===null,'unpaid excluded');$order->unpaid=false;
    $session->data['order_id']=456;$service->remember($order,$req);check($service->pending($req)===null,'wrong session order excluded');$session->data['order_id']=123;
    $req->headers->v=['CF-IPCountry'=>'AL'];$service->remember($order,$req);check($service->pending($req)===null,'non-US purchase excluded');
    $req->headers->v=['CF-IPCountry'=>'US','Sec-GPC'=>'1'];$service->remember($order,$req);check($service->pending($req)===null,'opt-out purchase excluded');
    $req->headers->v=['CF-IPCountry'=>'US'];$service->remember($order,$req);$configValues['analytics_pro.integrations.google_ads.standard_purchase_enabled']='0';check($service->pending($req)===null,'disabled switch blocks pending');
    echo "$n checks passed\n";
}
