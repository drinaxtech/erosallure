<?php
// Offline test harness. No production application, database, or network needed.
namespace App\AnalyticsPro\Services {
    final class Settings {
        public function channel(): string { return 'default'; }
        public function enabled(?string $channel=null): bool { return $GLOBALS['module']; }
    }
}
namespace {
    function core() {return new class {public function getConfigData($key,$channel){return $GLOBALS['cfg'][substr($key,strlen('analytics_pro.integrations.gtm.'))]??null;}};}
    function config($key,$default=null){return $GLOBALS['testConfig'][$key]??$default;}
    function route($name,$params,$absolute){return $name==='shop.home.index'?'/':'/contact-us';}
    require __DIR__.'/../app/AnalyticsPro/Services/GoogleTagPolicy.php';
    use App\AnalyticsPro\Services\GoogleTagPolicy;
    $n=0;
    function check($value,$name){global $n;if(!$value)throw new \RuntimeException($name);echo 'PASS '.$name.PHP_EOL;$n++;}
    $p=new GoogleTagPolicy(new \App\AnalyticsPro\Services\Settings);
    $module=true;$cfg=['container_id'=>'GTM-KN6T2RBW'];
    check($p->configuration()['configured'],'valid ID');
    check(!$p->configuration()['enabled'],'disabled by default');
    $cfg['live_enabled']='1';
    check($p->configuration()['pages']===[],'no routes approved by default');
    $cfg['reviewed_home']='1';
    check($p->configuration()['pages']===['home'=>'/'],'only reviewed homepage');
    $cfg['reviewed_contact']='1';
    check($p->configuration()['pages']===['home'=>'/','contact'=>'/contact-us'],'two allowlisted routes');
    $module=false;
    check(!$p->configuration()['enabled'] && $p->configuration()['pages']===[],'master switch disables');
    $module=true;$cfg['container_id']='GTM-<script>';
    check(!$p->configuration()['enabled'],'reject injected ID');
    $cfg['container_id']='GTM-KN6T2RBW';$cfg['live_enabled']='0';
    check(!$p->configuration()['enabled'],'string zero disabled');
    $session=new class {public $receipt;public function get($key){return $this->receipt;}};
    check($p->decision($session,'GTM-KN6T2RBW')===null,'missing consent');
    $session->receipt=['container'=>'GTM-KN6T2RBW','expires'=>time()+100,'granted'=>true];
    check($p->decision($session,'GTM-KN6T2RBW')===true,'valid consent');
    check($p->decision($session,'GTM-OTHER')===null,'container change requires new consent');
    $session->receipt['granted']=false;
    check($p->decision($session,'GTM-KN6T2RBW')===false,'rejection');
    $session->receipt['expires']=time()-1;
    check($p->decision($session,'GTM-KN6T2RBW')===null,'expired decision');
    $cfg['us_sitewide']='1'; $cfg['live_enabled']='1';
    check($p->configuration()['usSitewide']===true,'US mode selected');
    $req=new class($session) {public $headers;public function __construct(public $s){$this->headers=new class {public $values=[];public function get($name){return $this->values[$name]??null;}};}public function session(){return $this->s;}};
    $req->headers->values=['CF-IPCountry'=>'US'];
    check(!$p->usRegion($req),'unconfigured trusted header fails closed');
    $testConfig=['analytics_pro_google.trusted_country_header'=>'CF-IPCountry'];
    check($p->usRegion($req),'US trusted header');
    $req->headers->values=['CF-IPCountry'=>'AL'];check(!$p->usRegion($req),'non-US blocked');
    $req->headers->values=[];check(!$p->usRegion($req),'missing header blocked');
    $req->headers->values=['Sec-GPC'=>'1'];check($p->optOut($req),'GPC blocks');
    $req->headers->values=['DNT'=>'1'];check($p->optOut($req),'DNT blocks');
    $req->headers->values=[];$session->receipt=['granted'=>false,'expires'=>time()+100,'container'=>'GTM-OLD'];check($p->optOut($req),'saved rejection survives container change');
    $session->receipt=null;check(!$p->optOut($req),'no fake consent receipt');
    echo "$n checks passed\n";
}
