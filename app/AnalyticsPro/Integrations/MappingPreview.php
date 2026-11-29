<?php
namespace App\AnalyticsPro\Integrations;

/** A reference adapter for synthetic payload validation; never accepts real customer data. */
final class MappingPreview
{
    public function all(): array
    {
        return require __DIR__.'/../Config/event-mappings.php';
    }
    public function synthetic(string $event): array
    {
        $mapping=$this->all()[$event]??[];
        if (!$mapping) return [];
        $eventId='00000000-0000-4000-8000-000000000001';
        $item=['item_id'=>'TEST-001','item_name'=>'Sample Travel Bag','price'=>25.0,'quantity'=>2];
        $payload=['event'=>$event,'event_id'=>$eventId,'ecommerce'=>['currency'=>'USD','value'=>50.0,'items'=>[$item]]];
        if (in_array($event,['purchase','refund'],true)) $payload['ecommerce']['transaction_id']='TEST-ORDER-001';
        if ($event==='search') $payload['search_term']='sample';
        $content=['content_ids'=>['TEST-001'],'content_type'=>'product','contents'=>[['id'=>'TEST-001','quantity'=>2,'item_price'=>25.0]],'currency'=>'USD','value'=>50.0];
        $out=[];
        foreach($mapping as $provider=>$name) {
            if (!$name) continue;
            $out[$provider]=match($provider) {
                'ga4'=>$payload,
                'meta'=>['event_name'=>$name,'event_id'=>$eventId,'custom_data'=>$content],
                'tiktok'=>['event'=>$name,'event_id'=>$eventId,'properties'=>['currency'=>'USD','value'=>50.0,'content_type'=>'product','contents'=>[['content_id'=>'TEST-001','price'=>25.0,'quantity'=>2]]]],
                'snapchat'=>['event'=>$name,'parameters'=>['currency'=>'USD','price'=>50.0,'item_ids'=>['TEST-001'],'number_items'=>2]],
                'pinterest'=>['event'=>$name,'parameters'=>['currency'=>'USD','value'=>50.0,'order_quantity'=>2,'line_items'=>[['product_id'=>'TEST-001','product_price'=>25.0,'product_quantity'=>2]]]],
                'reddit'=>['event'=>$name,'parameters'=>['currency'=>'USD','value'=>50.0,'itemCount'=>2,'conversionId'=>$eventId,'products'=>[['id'=>'TEST-001','name'=>'Sample Travel Bag']]]],
                'x'=>['event_id'=>$name,'parameters'=>['currency'=>'USD','value'=>50.0,'conversion_id'=>$eventId]],
                default=>[],
            };
        }
        return $out;
    }
}
