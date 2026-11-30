<?php
namespace Illuminate\Http {
    class Request {
        public $headers;
        public function __construct(public $page='home',public $receipt=null) { $this->headers=new class {public $values=[];public function get($key){return $this->values[$key]??null;}}; }
        public function query($key){return $key==='page'?$this->page:null;}
        public function session(){return new class($this->receipt) {public function __construct(public $receipt){}public function get($key){return $this->receipt;}public function token(){return 'test';}};}
    }
}
namespace App\AnalyticsPro\Services {
    final class Settings {public function channel():string{return 'default';}public function enabled(?string $channel=null):bool{return $GLOBALS['module'];}}
    final class GooglePurchase {public function pending($request){return $request->page==='success'?str_repeat('a',64):null;}}
}
namespace {
    function core(){return new class {public function getConfigData($key,$channel){return $GLOBALS['cfg'][substr($key,strlen('analytics_pro.integrations.gtm.'))]??null;}};}
    function config($key,$default=null){return $GLOBALS['testConfig'][$key]??$default;}
    function route($name,$params,$absolute){return $name==='shop.home.index'?'/':'/contact-us';}
    function app($class){return new $class;}
    function response(){return new class {public function json($data){return new class($data){public function __construct(public $data){} public function header($key,$value){if($value!=='private, no-store')throw new \Exception('cache');return $this->data;}};}};}
    require __DIR__.'/../app/AnalyticsPro/Services/GoogleTagPolicy.php';
    require __DIR__.'/../app/AnalyticsPro/Http/GoogleTagController.php';
    $policy=new \App\AnalyticsPro\Services\GoogleTagPolicy(new \App\AnalyticsPro\Services\Settings);
    $controller=new \App\AnalyticsPro\Http\GoogleTagController;
    $module=true;$cfg=['container_id'=>'GTM-KN6T2RBW','live_enabled'=>'1','us_sitewide'=>'1','reviewed_home'=>'1'];$n=0;
    function check($ok,$label){global $n;if(!$ok)throw new \RuntimeException($label);echo "PASS $label\n";$n++;}
    $request=new \Illuminate\Http\Request;
    $s=$controller->state($request,$policy);
    check($s['regionUS']===false && $s['worldwide'] && $s['mayLoad'] && $s['eligible'] && $s['container']==='GTM-KN6T2RBW' && $s['consent']===null,'exact screenshot regression: no trusted header, automatic worldwide');
    foreach(['home','other','contact','success'] as $page){$request->page=$page;$s=$controller->state($request,$policy);check($s['mayLoad'] && $s['reason']==='ready' && !$s['commerceDelivery'],'worldwide '.$page);}
    $cfg['reviewed_home']='0';$cfg['us_sitewide']='0';check($controller->state($request,$policy)['mayLoad'],'no page approvals or US mode required');
    $request->headers->values=['Sec-GPC'=>'1'];check(!$controller->state($request,$policy)['mayLoad'],'GPC respected');
    $request->headers->values=['DNT'=>'1'];check(!$controller->state($request,$policy)['mayLoad'],'DNT respected');
    $request->headers->values=[];$request->receipt=['granted'=>false,'expires'=>time()+100,'container'=>'GTM-KN6T2RBW'];check(!$controller->state($request,$policy)['mayLoad'],'existing rejection respected');
    $request->receipt=null;$cfg['live_enabled']='0';check(!$controller->state($request,$policy)['mayLoad'],'GTM disabled');
    $cfg['live_enabled']='1';$module=false;check(!$controller->state($request,$policy)['mayLoad'],'module disabled');$module=true;
    $cfg['container_id']='invalid';check(!$controller->state($request,$policy)['mayLoad'],'invalid container');$cfg['container_id']='GTM-KN6T2RBW';
    $cfg['worldwide_sitewide']='0';$cfg['us_sitewide']='1';check(!$controller->state($request,$policy)['mayLoad'],'US-only fallback without header');
    $testConfig=['analytics_pro_google.trusted_country_header'=>'CF-IPCountry'];$request->headers->values=['CF-IPCountry'=>'US'];check($controller->state($request,$policy)['mayLoad'],'US-only fallback with header');
    check($controller->state($request,$policy)['commerceDelivery'],'existing US purchase eligibility preserved');
    $cfg['us_sitewide']='0';$cfg['reviewed_home']='1';$request->page='home';check(!$controller->state($request,$policy)['mayLoad'],'legacy no consent');
    $request->receipt=['granted'=>true,'expires'=>time()+100,'container'=>'GTM-KN6T2RBW'];check($controller->state($request,$policy)['mayLoad'],'legacy explicit consent');
    echo "$n controller checks passed\n";
}
