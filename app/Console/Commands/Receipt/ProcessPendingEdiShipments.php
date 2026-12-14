<?php

declare(strict_types=1);

namespace App\Console\Commands\Receipt;

use App\Services\Configuration\EdiShipmentDeliveryService;
use Illuminate\Console\Command;

final class ProcessPendingEdiShipments extends Command
{
    protected $signature = 'receipt:process-pending-edi-shipments';

    protected $description = 'Send or reprocess pending EDI shipments to LALA';

    public function handle(EdiShipmentDeliveryService $service): int
    {
        $processed = $service->sendPending();

        $this->info("Processed {$processed} pending EDI shipments.");

        return self::SUCCESS;
    }
}
