<?php

declare(strict_types=1);

namespace App\Jobs\Recibos;

use App\Services\Configuration\EdiShipmentDeliveryService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendEdiToLalaByCloseVocuherJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(
        public readonly int $ediShipmentId,
    ) {}

    public function handle(EdiShipmentDeliveryService $deliveryService): void
    {
        $deliveryService->send($this->ediShipmentId);
    }
}
