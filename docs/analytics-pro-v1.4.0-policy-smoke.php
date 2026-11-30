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
    echo "$n checks passed\n";
}
