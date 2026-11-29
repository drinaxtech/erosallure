<?php
require __DIR__.'/../app/AnalyticsPro/Integrations/Ga4Reports.php';
use App\AnalyticsPro\Integrations\Ga4Reports;
$checks=0;
function check(bool $condition, string $message): void {
    global $checks;
    if (! $condition) { fwrite(STDERR, "FAIL: $message\n"); exit(1); }
    ++$checks; echo "PASS: $message\n";
}
check(Ga4Reports::validProperty('16432820566'), 'numeric property ID format');
check(!Ga4Reports::validProperty('G-55H4LZVFKK'), 'measurement ID is not property ID');
check(!Ga4Reports::validProperty('123/../../other'), 'invalid URL path rejected');
$headers=array_map(fn($name)=>['name'=>$name],Ga4Reports::METRICS);
$report=Ga4Reports::parse(['metricHeaders'=>$headers,'rows'=>[['metricValues'=>array_map(fn($v)=>['value'=>$v],['2','3','4','1','19.95'])]],'metadata'=>['currencyCode'=>'USD']]);
check($report['metrics']['purchaseRevenue']==='19.95' && $report['currency']==='USD', 'aggregate results parsed');
$empty=Ga4Reports::parse(['metricHeaders'=>$headers]);
check($empty['empty'] && $empty['metrics']['sessions']===null, 'missing rows not represented as fabricated zeros');
try { Ga4Reports::parse(['metricHeaders'=>[]]); check(false,'unexpected schema rejected'); } catch (RuntimeException $e) { check(true,'unexpected schema rejected'); }
$key=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
openssl_pkey_export($key,$pem);
$jwt=Ga4Reports::assertion(['client_email'=>'test@example.invalid','private_key'=>$pem],1000000);
[$h,$p,$signature]=explode('.',$jwt);
$decode=fn($s)=>base64_decode(strtr($s,'-_','+/'));
$claims=json_decode($decode($p),true);
check($claims['scope']==='https://www.googleapis.com/auth/analytics.readonly' && $claims['exp']-$claims['iat']===600,'least privilege and short expiration');
check(openssl_verify($h.'.'.$p,$decode($signature),openssl_pkey_get_details($key)['key'],OPENSSL_ALGO_SHA256)===1,'JWT signature verified');
echo "$checks checks passed; no network calls performed.\n";
