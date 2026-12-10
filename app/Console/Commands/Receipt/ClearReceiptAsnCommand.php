<?php

declare(strict_types=1);

namespace App\Console\Commands\Receipt;

use App\Models\Receipt\ReceiptAsn;
use Carbon\Carbon;
use Illuminate\Console\Command;

class ClearReceiptAsnCommand extends Command
{
    protected $signature = 'clear:receiptasn';

    protected $description = 'Cancel scheduled receipts older than 10 days in batches';

    public function handle(): int
    {
        $cutoffDate = Carbon::now()->subDays(10);
        $batchSize = 1000;
        $totalCancelled = 0;

        do {
            $cancelled = ReceiptAsn::query()
                ->where('statusid', 'PG')
                ->where('addasndate', '<', $cutoffDate)
                ->limit($batchSize)
                ->update(['statusid' => 'CE']);

            $totalCancelled += $cancelled;
        } while ($cancelled === $batchSize);

        $this->info("Cancelled {$totalCancelled} scheduled receipts.");

        return self::SUCCESS;
    }
}
