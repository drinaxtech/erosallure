<?php
namespace Tests\Unit;
use App\AnalyticsPro\Services\Commerce;
use App\AnalyticsPro\Services\Recorder;
use App\AnalyticsPro\Services\Settings;
use PHPUnit\Framework\TestCase;
final class AnalyticsProPureTest extends TestCase
{
    public function test_quantity_delta_is_not_whole_cart(): void
    {
        [$added,$removed]=Commerce::delta([1=>['item_id'=>'A','quantity'=>2,'price'=>10],2=>['item_id'=>'B','quantity'=>4,'price'=>5]], [1=>['item_id'=>'A','quantity'=>3,'price'=>10],2=>['item_id'=>'B','quantity'=>1,'price'=>5]]);
        self::assertSame([['item_id'=>'A','quantity'=>1,'price'=>10]],$added);
        self::assertSame([['item_id'=>'B','quantity'=>3,'price'=>5]],$removed);
        self::assertSame(10.0,Commerce::value($added));
        self::assertSame(15.0,Commerce::value($removed));
    }
    public function test_new_and_deleted_lines(): void
    {
        [$added,$removed]=Commerce::delta([1=>['item_id'=>'A','quantity'=>1,'price'=>2]], [2=>['item_id'=>'B','quantity'=>2,'price'=>3]]);
        self::assertSame(2,$added[0]['quantity']);
        self::assertSame(1,$removed[0]['quantity']);
    }
    public function test_all_required_event_names_and_external_policy_lock(): void
    {
        $mapping=require __DIR__.'/../../app/AnalyticsPro/Config/event-mappings.php';
        self::assertCount(13,$mapping);
        foreach(array_keys($mapping) as $name) self::assertContains($name,Recorder::EVENTS);
        self::assertFalse((new Settings())->externalAllowed());
    }
}
