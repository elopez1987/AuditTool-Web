<?php

declare(strict_types=1);

namespace App\Console\Commands\General;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DeleteLogWhatsApp extends Command
{
    protected $signature = 'whatsapp:deletelog';

    protected $description = 'Delete WhatsApp logs older than 30 days in batches';

    public function handle(): int
    {
        $cutoffDate = Carbon::now()->subDays(30);
        $batchSize = 1000;
        $totalDeleted = 0;

        do {
            $deleted = DB::table('logsmessagewhatsapp')
                ->where('created_at', '<', $cutoffDate)
                ->limit($batchSize)
                ->delete();

            $totalDeleted += $deleted;
        } while ($deleted === $batchSize);

        $this->info("Deleted {$totalDeleted} WhatsApp logs.");

        return self::SUCCESS;
    }
}
