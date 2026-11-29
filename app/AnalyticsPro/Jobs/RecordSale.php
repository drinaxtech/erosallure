<?php
namespace App\AnalyticsPro\Jobs;
use App\AnalyticsPro\Services\Commerce;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Bus\Queueable;

final class RecordSale implements ShouldQueue
{
    use Dispatchable, Queueable;
    public int $tries=5;
    public int $timeout=30;
    public array $backoff=[15,60,300,900];
    public function __construct(public string $kind,public int $id) {}
    public function handle(Commerce $commerce): void
    {
        if ($this->kind==='refund') $commerce->refund($this->id);
        elseif ($this->kind==='order') $commerce->order($this->id);
    }
}
