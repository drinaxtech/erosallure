<?php
// Isolated policy fixture: no Laravel boot, database, or genuine cookie encryption.
namespace Illuminate\Support\Facades {
    final class Crypt {
        public static function encryptString(string $value): string { return base64_encode($value); }
        public static function decryptString(string $value): string {
            $decoded = base64_decode($value, true);
            if ($decoded === false) throw new \RuntimeException('Invalid fixture receipt');
            return $decoded;
        }
    }
}
namespace App\AnalyticsPro\Services {
    final class Settings { public function channel(): string { return 'test-channel'; } }
}
namespace {
    use App\AnalyticsPro\Services\GoogleTagPolicy;
    use App\AnalyticsPro\Services\Settings;
    require __DIR__.'/../app/AnalyticsPro/Services/GoogleTagPolicy.php';
    function config(string $key, mixed $default = null): mixed { return $default; }
    final class Bag {
        public function __construct(private array $values = []) {}
        public function get(string $key): mixed { return $this->values[$key] ?? null; }
    }
    final class RequestFixture {
        public Bag $headers;
        public function __construct(private array $cookies = [], array $headers = []) { $this->headers = new Bag($headers); }
        public function session(): Bag { return new Bag; }
        public function cookie(string $key): mixed { return $this->cookies[$key] ?? null; }
    }
    function check(bool $passed, string $name): void { if (!$passed) throw new \RuntimeException($name); echo 'PASS '.$name.PHP_EOL; }
    $policy = new GoogleTagPolicy(new Settings);
    $config = ['storageControls'=>true,'enabled'=>true,'directGoogle'=>true,'worldwideSitewide'=>true,'usSitewide'=>false,
        'measurementId'=>'G-TEST','adsId'=>'AW-123','adsLabel'=>'fixture','adsStorageChoice'=>true,'adsEnabled'=>true,'relaxRdpOnConsent'=>false];
    $cookie = $policy->storageCookieName();
    $denied = new RequestFixture([$cookie=>$policy->storageReceipt($config,false,false)]);
    $allowed = new RequestFixture([$cookie=>$policy->storageReceipt($config,true,true)]);
    $hidden = array_replace($config,['storageControls'=>false]);
    check(!$policy->storageControlsAllowed($denied,$hidden),'disabled optional UI stays disabled');
    check($policy->storageDecision($denied,$hidden) === ['analytics'=>false,'ads'=>false],'valid saved denial still read with hidden controls');
    check($policy->storageDecision($allowed,$hidden) === ['analytics'=>true,'ads'=>true],'valid saved grant still read with hidden controls');
    check($policy->storageDecision(new RequestFixture,$hidden) === null,'absent receipt remains null');
    check($policy->storageDecision(new RequestFixture([$cookie=>'!!!']),$hidden) === null,'invalid receipt rejected');
    check($policy->storageDecision($allowed,array_replace($hidden,['measurementId'=>'G-CHANGED'])) === null,'changed account invalidates prior receipt');
    check($policy->storageDecision($allowed,array_replace($hidden,['enabled'=>false])) === null,'disabled integration cannot restore consent');
    check($policy->storageDecision(new RequestFixture([$cookie=>$policy->storageReceipt($config,true,true)],['Sec-GPC'=>'1']),$hidden) === null,'GPC prevents receipt restoration');
}
