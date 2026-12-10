<?php

declare(strict_types=1);

namespace App\Console\Commands\General;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DeleteHistLogWebServiceIzel extends Command
{
    protected $signature = 'command:deletehistlogwebservice';

    protected $aliases = ['command:deletehistlogwebserviceizel'];

    protected $description = 'Delete web service logs older than 30 days in batches';

    public function handle(): int
    {
        $cutoffDate = Carbon::today()->subDays(30);
        $batchSize = 1000;
        $totalDeleted = 0;

        do {
            $deleted = DB::table('systemeventwebservice')
                ->where('created_at', '<', $cutoffDate)
                ->limit($batchSize)
                ->delete();

            $totalDeleted += $deleted;
        } while ($deleted === $batchSize);

        $this->info("Deleted {$totalDeleted} web service logs.");

        return self::SUCCESS;
    }
}
