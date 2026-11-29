<?php
// Offline tests with minimal framework doubles. Not a substitute for Laravel/MySQL integration tests.
namespace Illuminate\Support\Facades {
    class DB {
        public static array $rows=[], $callbacks=[];
        public static bool $fail=false;
        public static int $level=0;
        public static function transactionLevel(){return self::$level;}
        public static function afterCommit($fn){self::$callbacks[]=$fn;}
        public static function commit(){self::$level=0;$callbacks=self::$callbacks;self::$callbacks=[];foreach($callbacks as $fn)$fn();}
        public static function transaction($fn,$attempts=1){$before=self::$rows;self::$level++;try{return $fn();}catch(\Throwable $e){self::$rows=$before;throw $e;}finally{self::$level--;}}
        public static function table($table){if(self::$fail)throw new \RuntimeException('offline');return new class($table){
            private array $where=[],$in=[];
            public function __construct(private string $table){}
            public function insertOrIgnore($rows){if(!array_is_list($rows))$rows=[$rows];$n=0;foreach($rows as $r){$key=match($this->table){'analytics_pro_daily_counts'=>implode('|',[$r['channel_code'],$r['day'],$r['event_name']]),'analytics_pro_daily_products'=>implode('|',[$r['channel_code'],$r['day'],$r['event_name'],$r['product_id']]),'analytics_pro_events'=>$r['event_id'],'analytics_pro_transaction_keys'=>$r['deduplication_key'],default=>throw new \RuntimeException('unexpected '.$this->table)};if(!isset(DB::$rows[$this->table][$key])){DB::$rows[$this->table][$key]=$r;$n++;}}return $n;}
            public function where($k,$v=null){$this->where=is_array($k)?$k:[$k=>$v];return $this;}
            public function whereIn($k,$v){$this->in=[$k=>$v];return $this;}
            private function matches($row){foreach($this->where as $k=>$v)if(($row[$k]??null)!=$v)return false;foreach($this->in as $k=>$values)if(!in_array($row[$k]??null,$values))return false;return true;}
            public function increment($k){return $this->incrementEach([$k=>1]);}
            public function incrementEach($columns){foreach(DB::$rows[$this->table] as &$row)if($this->matches($row))foreach($columns as $k=>$v)$row[$k]+=$v;unset($row);}
            public function value($k){return 1;}
            public function insert($rows){DB::$rows[$this->table]=$rows;}
        };}
    }
}
namespace Illuminate\Support {class Str {public static function uuid(){static $n=0;return 'test-transaction-id-'.(++$n);}}}
namespace Symfony\Component\HttpFoundation {
    class Response {public object $headers;public function __construct(private int $status=200,?string $type='text/html; charset=UTF-8'){$this->headers=new class($type){public function __construct(private ?string $t){}public function get($k){return $this->t;}};}public function getStatusCode(){return $this->status;}}
}
namespace Illuminate\Http {
    class Request {public function __construct(private string $method='GET',private ?string $route='shop.home.index',private array $headers=[]){}public function method(){return $this->method;}public function route(){return $this->route===null?null:new class($this->route){public function __construct(private string $r){}public function getName(){return $this->r;}};}public function header($k){return $this->headers[$k]??null;}}
}
namespace {
    use App\AnalyticsPro\Services\{Settings,Recorder,AnonymousCounts,Commerce};
    use App\AnalyticsPro\Http\AnonymousPageView;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Http\Request;
    use Symfony\Component\HttpFoundation\Response;
    foreach(['Settings','Recorder','AnonymousCounts','Commerce'] as $class)require __DIR__.'/../app/AnalyticsPro/Services/'.$class.'.php';
    require __DIR__.'/../app/AnalyticsPro/Http/AnonymousPageView.php';
    $config=['enabled'=>'1','anonymous_page_views'=>'1','internal_enabled'=>'1'];
    function core(){return new class{public function getCurrentChannel(){return (object)['code'=>'default'];}public function getConfigData($key,$channel){global $config;return $config[substr($key,strrpos($key,'.')+1)]??null;}};}
    function app($class){return new $class;}
    function now(){return new class{public function toDateString(){return '2026-11-29';}};}
    function logger(){return new class{public function warning($m,$c){}};}
    // Deliberately no global request()/session() helpers: aggregate mode must not read them.
    $pass=0;function check($ok,$name){global $pass;if(!$ok)throw new \RuntimeException('FAIL '.$name);echo "PASS $name\n";$pass++;}
    function total($name){return DB::$rows['analytics_pro_daily_counts']['default|2026-11-29|'.$name]['total']??0;}
    $s=new Settings;$r=new Recorder;$m=new AnonymousPageView;$res=new Response();
    check($s->automaticBehavior() && $s->canCollect() && $s->trackingAvailable() && !$s->behavior(),'aggregate default overrides legacy opt-in switch without session');
    check(count(AnonymousCounts::EVENTS)===11 && !array_diff(AnonymousCounts::EVENTS,Recorder::EVENTS),'all eleven behavioral events covered');
    foreach(AnonymousCounts::EVENTS as $event){$r->record($event,'default',['items'=>[['item_id'=>'12','quantity'=>2,'price'=>99]],'customer_id'=>123,'search_term'=>'discard-me'],'USD',99,null,'browser','not-persisted');check(total($event)===1,'automatic '.$event);}
    check(!isset(DB::$rows['analytics_pro_events']),'no individual event rows for behavioral counts');
    $daily=DB::$rows['analytics_pro_daily_counts']['default|2026-11-29|view_item'];
    $product=DB::$rows['analytics_pro_daily_products']['default|2026-11-29|view_item|12'];
    check(array_keys($daily)===['channel_code','day','event_name','total'],'daily schema contains only aggregate keys');
    check(array_keys($product)===['channel_code','day','event_name','product_id','occurrences','quantity'] && $product['quantity']===2,'product aggregate contains no customer identifiers or prices');
    $r->record('view_item','default',['items'=>[['item_id'=>'12','quantity'=>1],['item_id'=>'12','quantity'=>2],['item_id'=>'13','quantity'=>3],['item_id'=>'invalid','quantity'=>5],['item_id'=>'15','quantity'=>0]]]);
    check(total('view_item')===2 && DB::$rows['analytics_pro_daily_products']['default|2026-11-29|view_item|12']['quantity']===5 && DB::$rows['analytics_pro_daily_products']['default|2026-11-29|view_item|12']['occurrences']===2,'aggregate quantity and occurrence semantics');
    check(!isset(DB::$rows['analytics_pro_daily_products']['default|2026-11-29|view_item|15']),'invalid quantities ignored');
    DB::$level=1;$r->record('add_to_cart','default');check(total('add_to_cart')===1 && count(DB::$callbacks)===1,'wait for enclosing commerce commit');DB::commit();check(total('add_to_cart')===2,'after commit increments');
    DB::$level=1;$r->record('add_to_cart','default');DB::$level=0;DB::$callbacks=[];check(total('add_to_cart')===2,'rollback discards pending increment');
    $config['enabled']='0';$r->record('search','default');check(total('search')===1 && !$s->canCollect(),'master disables behavioral analytics');
    $config['enabled']='1';$config['anonymous_behavior']='0';check(!$s->automaticBehavior() && $s->behavior(),'legacy opt-in remains available');$config['internal_enabled']='0';check(!$s->trackingAvailable() && !$s->canCollect(),'both behavioral modes off');unset($config['anonymous_behavior']);
    check($m->handle(new Request(),fn()=>$res)===$res && total('page_view')===1,'page view unchanged and counted');
    $m->handle(new Request('GET','shop.checkout.onepage.index'),fn()=>$res);check(total('begin_checkout')===2 && total('page_view')===2,'checkout HTML increments both events');
    $config['anonymous_page_views']='0';$m->handle(new Request('GET','shop.checkout.onepage.index'),fn()=>$res);check(total('begin_checkout')===3 && total('page_view')===2,'checkout count independent of page-view switch');
    foreach([['POST','shop.checkout.onepage.index',200,'text/html'],['GET','shop.checkout.onepage.index',302,'text/html'],['GET','shop.checkout.onepage.summary',200,'application/json'],['GET','admin.dashboard.index',200,'text/html'],['GET','shop.api.products.index',200,'text/html']] as [$method,$route,$status,$type])$m->handle(new Request($method,$route),fn()=>new Response($status,$type));
    check(total('begin_checkout')===3 && total('page_view')===2,'redirects, admin, APIs and summary excluded');
    $r->record('purchase','default',['transaction_id'=>'ORDER-TEST'], 'USD', 10,'order:1');$r->record('purchase','default',['transaction_id'=>'ORDER-TEST'], 'USD', 10,'order:1');check(count(DB::$rows['analytics_pro_events'])===1 && count(DB::$rows['analytics_pro_transaction_keys'])===1 && total('purchase')===0,'purchase retains existing transaction record and deduplication');
    $r->record('refund','default',[], 'USD', 5,'refund:1');$r->record('refund','default',[], 'USD', 3,'refund:2');$r->record('refund','default',[], 'USD', 5,'refund:1');$r->record('order_placed','default',[], 'USD', 10,'order:1');check(count(DB::$rows['analytics_pro_events'])===4 && total('refund')===0 && total('order_placed')===0,'refunds and order placement retain distinct transactional records');
    DB::$fail=true;check($m->handle(new Request('GET','shop.checkout.onepage.index'),fn()=>$res)===$res,'analytics DB failure does not replace successful response');DB::$fail=false;
    check(!$s->externalAllowed(),'external transmission still disabled');
    [$added,$removed]=Commerce::delta([1=>['item_id'=>'12','quantity'=>2,'price'=>5]],[1=>['item_id'=>'12','quantity'=>4,'price'=>5]]);check($added[0]['quantity']===2 && !$removed,'quantity delta unchanged');
    echo "$pass offline checks passed\n";
}
