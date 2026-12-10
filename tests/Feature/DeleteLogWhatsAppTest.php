<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\SqlServerConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    $this->travelTo(now()->setDate(2026, 12, 9)->setTime(18, 30));

    Schema::create('logsmessagewhatsapp', function (Blueprint $table): void {
        $table->id();
        $table->timestamps();
    });
});

it('succeeds when there are no WhatsApp logs', function (): void {
    $this->artisan('whatsapp:deletelog')
        ->expectsOutput('Deleted 0 WhatsApp logs.')
        ->assertSuccessful();
});

it('deletes only WhatsApp logs strictly older than thirty days', function (): void {
    DB::table('logsmessagewhatsapp')->insert([
        ['id' => 1, 'created_at' => '2026-11-09 18:29:59'],
        ['id' => 2, 'created_at' => '2026-11-09 18:30:00'],
        ['id' => 3, 'created_at' => '2026-11-09 18:30:01'],
        ['id' => 4, 'created_at' => '2026-12-09 18:30:00'],
        ['id' => 5, 'created_at' => null],
    ]);

    $this->artisan('whatsapp:deletelog')
        ->expectsOutput('Deleted 1 WhatsApp logs.')
        ->assertSuccessful();

    expect(DB::table('logsmessagewhatsapp')->orderBy('id')->pluck('id')->all())
        ->toBe([2, 3, 4, 5]);
});

it('deletes expired WhatsApp logs in bounded batches without skipping records', function (int $expiredCount): void {
    foreach (array_chunk(range(1, $expiredCount), 250) as $ids) {
        DB::table('logsmessagewhatsapp')->insert(array_map(
            static fn (int $id): array => ['id' => $id, 'created_at' => '2026-11-01 00:00:00'],
            $ids,
        ));
    }
    $recentId = DB::table('logsmessagewhatsapp')->insertGetId(['created_at' => now()]);
    $remainingAfterBatches = [];

    DB::listen(function (QueryExecuted $query) use (&$remainingAfterBatches): void {
        if (str_starts_with($query->sql, 'delete from "logsmessagewhatsapp"')) {
            $remainingAfterBatches[] = DB::table('logsmessagewhatsapp')
                ->where('created_at', '<', '2026-11-09 18:30:00')
                ->count();
        }
    });

    $this->artisan('whatsapp:deletelog')
        ->expectsOutput("Deleted {$expiredCount} WhatsApp logs.")
        ->assertSuccessful();

    expect($remainingAfterBatches)->toBe(match ($expiredCount) {
        1 => [0],
        2000 => [1000, 0, 0],
        2001 => [1001, 1, 0],
    });
    expect(DB::table('logsmessagewhatsapp')->pluck('id')->all())->toBe([$recentId]);
})->with([1, 2000, 2001]);

it('compiles bounded WhatsApp deletes using SQL Server TOP without a live database', function (): void {
    $connection = Mockery::mock(SqlServerConnection::class)->makePartial();
    $connection->__construct(static fn () => throw new RuntimeException('No live database is permitted.'));
    $connection->shouldReceive('delete')
        ->once()
        ->with(
            'delete top (1000) from [logsmessagewhatsapp] where [created_at] < ?',
            Mockery::on(static fn (array $bindings): bool => count($bindings) === 1
                && $bindings[0]->format('Y-m-d H:i:s') === '2026-11-09 18:30:00'),
        )
        ->andReturn(0);

    DB::shouldReceive('table')
        ->once()
        ->with('logsmessagewhatsapp')
        ->andReturn($connection->table('logsmessagewhatsapp'));

    $this->artisan('whatsapp:deletelog')
        ->expectsOutput('Deleted 0 WhatsApp logs.')
        ->assertSuccessful();
});
