<?php
// Offline smoke checks. No Laravel, database or external network required.
namespace Symfony\Component\HttpFoundation {
    class Response {
        public object $headers;
        public function __construct(private int $status=200, ?string $type='text/html; charset=UTF-8') {
            $this->headers=new class($type) { public function __construct(private ?string $type) {} public function get($key) {return $this->type;} };
        }
        public function getStatusCode(){return $this->status;}
    }
}
namespace Illuminate\Http {
    class Request {
        public function __construct(private string $method='GET',private ?string $route='shop.home.index',private array $headers=[]){}
        public function method(){return $this->method;}
        public function route(){return $this->route===null?null:new class($this->route){public function __construct(private string $route){} public function getName(){return $this->route;}};}
        public function header($key){return $this->headers[$key]??null;}
    }
}
namespace Illuminate\Support\Facades {
    class DB {
        public static array $rows=[];
        public static bool $fail=false;
        public static function table($name){
            if(self::$fail)throw new \RuntimeException('database unavailable');
            if($name!=='analytics_pro_daily_counts')throw new \RuntimeException('unexpected table');
            return new class {
                private array $key=[];
                private function index($row){return $row['channel_code'].'|'.$row['day'].'|'.$row['event_name'];}
                public function insertOrIgnore($row){DB::$rows[$this->index($row)]??=$row;}
                public function where($key){$this->key=$key;return $this;}
                public function increment($column){DB::$rows[$this->index($this->key)][$column]++;}
            };
        }
    }
}
namespace {
    use App\AnalyticsPro\Http\AnonymousPageView;
    use App\AnalyticsPro\Services\Settings;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\DB;
    use Symfony\Component\HttpFoundation\Response;
    require __DIR__.'/../app/AnalyticsPro/Services/Settings.php';
    require __DIR__.'/../app/AnalyticsPro/Http/AnonymousPageView.php';
    $config=['enabled'=>'1','internal_enabled'=>'0','anonymous_page_views'=>'1'];
    function core(){return new class{public function getCurrentChannel(){return (object)['code'=>'default'];}public function getConfigData($key,$channel){global $config;return $config[substr($key,strrpos($key,'.')+1)]??null;}};}
    function app($class){return new $class;}
    function now(){return new class{public function toDateString(){return '2026-11-29';}};}
    function logger(){return new class{public function warning($message,$context){}};}
    $pass=0;
    function check($ok,$name){global $pass;if(!$ok){fwrite(STDERR,"FAIL $name\n");exit(1);}echo "PASS $name\n";$pass++;}
    $s=new Settings;$m=new AnonymousPageView;
    check($s->pageViewsEnabled() && !$s->behavior(),'anonymous enabled independently of behavioral analytics');
    $res=new Response();$out=$m->handle(new Request(),fn()=>$res);
    check($out===$res && DB::$rows['default|2026-11-29|page_view']['total']===1,'successful storefront response unchanged and counted');
    $m->handle(new Request('GET','shop.product_or_category.index'),fn()=>new Response());
    check(DB::$rows['default|2026-11-29|page_view']['total']===2 && count(DB::$rows)===1,'repeat request increments same aggregate row');
    check(array_keys(DB::$rows['default|2026-11-29|page_view'])===['channel_code','day','event_name','total'],'no individual or page identifiers in aggregate');
    foreach ([['HEAD','shop.home.index',200,'text/html',false],['POST','shop.home.index',200,'text/html',false],['GET','admin.dashboard.index',200,'text/html',false],['GET','shop.api.products.index',200,'text/html',false],['GET','shop.analytics_pro.state',200,'text/html',false],['GET','shop.appearance.preview',200,'text/html',false],['GET','shop.home.index',302,'text/html',false],['GET','shop.home.index',404,'text/html',false],['GET','shop.home.index',200,'application/json',false],['GET','shop.home.index',200,'text/html',true],['GET',null,200,'text/html',false]] as $case)check(!AnonymousPageView::eligible(...$case),'excludes '.json_encode($case));
    $config['anonymous_page_views']='0';$m->handle(new Request(),fn()=>$res);check(DB::$rows['default|2026-11-29|page_view']['total']===2,'anonymous switch disables counting');
    $config['anonymous_page_views']='1';$config['enabled']='0';$m->handle(new Request(),fn()=>$res);check(DB::$rows['default|2026-11-29|page_view']['total']===2,'master switch disables counting');
    $config['enabled']='1';unset($config['anonymous_page_views']);check($s->pageViewsEnabled(),'missing anonymous config defaults on');
    DB::$fail=true;check($m->handle(new Request(),fn()=>$res)===$res,'counter failure preserves response');
    check(!$s->externalAllowed(),'external delivery restriction unchanged');
    echo "$pass offline checks passed\n";
}
