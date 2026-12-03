<?php
// Controller fixture: substitutes framework/database/model interfaces; no production I/O.
namespace Illuminate\Http {
    class Request {
        public function __construct(private array $data) {}
        public function validate(array $rules): array { return $this->data; }
    }
}
namespace Illuminate\Support\Facades {
    class DB {
        public static function table($table) { if ($table !== 'product_flat') throw new \RuntimeException('Unexpected table'); return new \CatalogQuery; }
    }
}
namespace Webkul\Product\Models {
    class Product {
        public static array $rows=[];
        public static function query() { return new \ProductQuery; }
    }
}
namespace App\AnalyticsPro\Services {
    class Settings {
        public function canCollect() { return true; }
        public function automaticBehavior() { return true; }
        public function channel() { return 'default'; }
    }
    class Recorder {
        public array $records=[];
        public function safe($fn) { $fn(); }
        public function record(...$args) { $this->records[]=$args; }
    }
    class Commerce {
        public static function value(array $items): float { return round(array_sum(array_map(fn($i)=>$i['price']*$i['quantity'],$items)),4); }
    }
}
namespace {
    use App\AnalyticsPro\Http\ShopController;
    use App\AnalyticsPro\Services\{Settings, Recorder, Commerce};
    use Illuminate\Http\Request;
    use Webkul\Product\Models\Product;
    class Collection {
        public function __construct(public array $rows) {}
        public function map($fn) { return new self(array_map($fn,$this->rows)); }
        public function all() { return $this->rows; }
        public function keyBy($key) { $rows=[]; foreach($this->rows as $row) $rows[$row->$key]=$row;return new self($rows); }
        public function get($key) { return $this->rows[$key]??null; }
    }
    class CatalogQuery {
        private array $ids=[];
        public function whereIn($key,$ids) { $this->ids=$ids;return $this; }
        public function where(...$args) { return $this; }
        public function distinct() { return $this; }
        public function pluck($key) { return new Collection(array_values(array_intersect($this->ids,array_keys(Product::$rows)))); }
    }
    class ProductQuery {
        private array $ids=[];
        public function with($relations) { if ($relations!=='price_indices') throw new RuntimeException('Unexpected eager load'); return $this; }
        public function whereIn($key,$ids) { $this->ids=$ids;return $this; }
        public function get() { return new Collection(array_values(array_intersect_key(Product::$rows,array_flip($this->ids)))); }
    }
    class PriceType {
        public function __construct(public mixed $price,public bool $indexed=true) {}
        public function getPriceIndex() { return $this->indexed?(object)['min_price'=>$this->price]:null; }
        public function getMinimalPrice() { return $this->price; }
    }
    class ProductRow {
        public function __construct(public int $id,public string $type,public PriceType $priceType) {}
        public function getTypeInstance() { return $this->priceType; }
    }
    function core() { return new class { public function getCurrentCurrencyCode(){return 'USD';} public function convertPrice($price){return $price;} }; }
    function response() { return new class { public function noContent(){return 204;} }; }
    function check($condition,$message) { if(!$condition) throw new RuntimeException($message);echo "PASS $message\n"; }
    require __DIR__.'/../app/AnalyticsPro/Http/ShopController.php';
    Product::$rows=[1=>new ProductRow(1,'simple',new PriceType(18.30)),2=>new ProductRow(2,'configurable',new PriceType(35.39))];
    $controller=new ShopController;$settings=new Settings;$commerce=new Commerce;
    function collect($event,$ids) { global $controller,$settings,$commerce;$recorder=new Recorder;$controller->collect(new Request(['event'=>$event,'items'=>$ids,'list'=>'search']),$settings,$recorder,$commerce);return $recorder->records[0]??null; }
    $record=collect('view_item_list',[1,2]);check($record[3]==='USD'&&$record[4]===53.69&&$record[2]['items'][0]['price']===18.3&&$record[2]['items'][1]['price']===35.39,'catalog list retains both verified display prices and total');
    $record=collect('view_item',[2]);check($record[4]===35.39,'configurable indexed display minimum is used, not invented variant price');
    $record=collect('select_item',[1]);check($record[4]===18.3,'simple product selected price uses display price API');
    Product::$rows[2]->priceType->indexed=false;
    $record=collect('view_item_list',[1,2]);check(count($record[2]['items'])===2&&$record[4]===null&&!isset($record[2]['items'][0]['price']),'missing price index retains list count without invented total');
    Product::$rows[1]->priceType->price=null;
    $record=collect('view_item',[1]);check($record[4]===null&&!isset($record[2]['items'][0]['price']),'missing simple price is not converted to zero');
    $record=collect('view_item',[999]);check($record===null,'ineligible catalog product rejected');
    $record=collect('search',[]);check($record[0]==='search'&&$record[2]['items']===[],'search count preserved without raw search term');
}
