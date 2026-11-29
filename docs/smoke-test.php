<?php
// Dependency-free checks: php docs/smoke-test.php
require __DIR__.'/../app/AnalyticsPro/Services/Commerce.php';
require __DIR__.'/../app/AnalyticsPro/Services/Settings.php';
require __DIR__.'/../app/AnalyticsPro/Services/Recorder.php';
use App\AnalyticsPro\Services\Commerce;
use App\AnalyticsPro\Services\Settings;
use App\AnalyticsPro\Services\Recorder;
function check(bool $result,string $name): void { if(!$result) throw new RuntimeException('FAIL: '.$name); echo 'PASS: '.$name.PHP_EOL; }
[$added,$removed]=Commerce::delta([1=>['item_id'=>'A','quantity'=>2,'price'=>10],2=>['item_id'=>'B','quantity'=>4,'price'=>5]],[1=>['item_id'=>'A','quantity'=>3,'price'=>10],2=>['item_id'=>'B','quantity'=>1,'price'=>5]]);
check(count($added)===1 && $added[0]['quantity']===1 && $added[0]['item_id']==='A','Quantity increase is delta only');
check(count($removed)===1 && $removed[0]['quantity']===3 && $removed[0]['item_id']==='B','Quantity decrease is delta only');
check(Commerce::value($added)===10.0 && Commerce::value($removed)===15.0,'Monetary delta');
[$a,$r]=Commerce::delta([], [4=>['item_id'=>'D','quantity'=>2,'price'=>2.5]]);
check($a[0]['quantity']===2 && $r===[],'New cart line');
[$a,$r]=Commerce::delta([4=>['item_id'=>'D','quantity'=>2,'price'=>2.5]], []);
check($a===[] && $r[0]['quantity']===2,'Deleted cart line');
[$a,$r]=Commerce::delta([4=>['item_id'=>'D','quantity'=>2,'price'=>2.5]], [4=>['item_id'=>'D','quantity'=>2,'price'=>2.5]]);
check($a===[] && $r===[],'Unchanged line does not emit event');
$m=require __DIR__.'/../app/AnalyticsPro/Config/event-mappings.php';
check(count($m)===13 && !array_diff(array_keys($m),Recorder::EVENTS),'All thirteen canonical event mappings');
check((new Settings())->externalAllowed()===false,'External policy lock');
$p=require __DIR__.'/../app/AnalyticsPro/Config/platforms.php';
check(count($p)===9,'All nine service configurations');
$c=require __DIR__.'/../app/AnalyticsPro/Config/system.php';
check(count($c)===13,'System configuration sections');
require __DIR__.'/../app/AnalyticsPro/Integrations/MappingPreview.php';
$preview=(new \App\AnalyticsPro\Integrations\MappingPreview())->synthetic('purchase');
check(count($preview)===7 && $preview['ga4']['ecommerce']['transaction_id']==='TEST-ORDER-001','Synthetic mapping for all seven vendor destinations');
check($preview['meta']['event_id']===$preview['ga4']['event_id'],'Synthetic shared event identifier');
