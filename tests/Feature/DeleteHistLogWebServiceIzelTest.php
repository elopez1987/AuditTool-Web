<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\SqlServerConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    $this->travelTo(now()->setDate(2026, 12, 9)->setTime(18, 30));

    Schema::create('systemeventwebservice', function (Blueprint $table): void {
        $table->id();
        $table->timestamps();
    });

});

it('succeeds when there are no logs', function (): void {
    $this->artisan('command:deletehistlogwebservice')
        ->expectsOutput('Deleted 0 web service logs.')
        ->assertSuccessful();
});

it('deletes only logs strictly before midnight thirty days ago', function (): void {
    DB::table('systemeventwebservice')->insert([
        ['id' => 1, 'created_at' => '2026-11-08 23:59:59'],
        ['id' => 2, 'created_at' => '2026-11-09 00:00:00'],
        ['id' => 3, 'created_at' => '2026-11-09 12:00:00'],
        ['id' => 4, 'created_at' => '2026-12-09 18:30:00'],
        ['id' => 5, 'created_at' => null],
    ]);

    $this->artisan('command:deletehistlogwebservice')
        ->expectsOutput('Deleted 1 web service logs.')
        ->assertSuccessful();

    expect(DB::table('systemeventwebservice')->orderBy('id')->pluck('id')->all())
        ->toBe([2, 3, 4, 5]);
});

it('deletes expired logs in bounded batches without skipping records', function (int $expiredCount): void {
    foreach (array_chunk(range(1, $expiredCount), 250) as $ids) {
        DB::table('systemeventwebservice')->insert(array_map(
            static fn (int $id): array => ['id' => $id, 'created_at' => '2026-11-01 00:00:00'],
            $ids,
        ));
    }
    $recentId = DB::table('systemeventwebservice')->insertGetId(['created_at' => now()]);
    $remainingAfterBatches = [];

    DB::listen(function (QueryExecuted $query) use (&$remainingAfterBatches): void {
        if (str_starts_with($query->sql, 'delete from "systemeventwebservice"')) {
            $remainingAfterBatches[] = DB::table('systemeventwebservice')
                ->where('created_at', '<', '2026-11-09 00:00:00')
                ->count();
        }
    });

    $this->artisan('command:deletehistlogwebservice')
        ->expectsOutput("Deleted {$expiredCount} web service logs.")
        ->assertSuccessful();

    expect($remainingAfterBatches)->toBe(
        $expiredCount === 2000 ? [1000, 0, 0] : [1001, 1, 0],
    );
    expect(DB::table('systemeventwebservice')->pluck('id')->all())->toBe([$recentId]);
})->with([2000, 2001]);

it('supports the legacy command name used by the scheduler', function (): void {
    DB::table('systemeventwebservice')->insert(['created_at' => '2026-11-01 00:00:00']);

    $this->artisan('command:deletehistlogwebserviceizel')
        ->expectsOutput('Deleted 1 web service logs.')
        ->assertSuccessful();

    expect(DB::table('systemeventwebservice')->count())->toBe(0);
});

it('compiles bounded deletes using SQL Server TOP without connecting to a database', function (): void {
    $connection = Mockery::mock(SqlServerConnection::class)->makePartial();
    $connection->__construct(static fn () => throw new RuntimeException('No live database is permitted.'));
    $connection->shouldReceive('delete')
        ->once()
        ->with(
            'delete top (1000) from [systemeventwebservice] where [created_at] < ?',
            Mockery::on(static fn (array $bindings): bool => count($bindings) === 1
                && $bindings[0]->format('Y-m-d H:i:s') === '2026-11-09 00:00:00'),
        )
        ->andReturn(0);

    DB::shouldReceive('table')
        ->once()
        ->with('systemeventwebservice')
        ->andReturn($connection->table('systemeventwebservice'));

    $this->artisan('command:deletehistlogwebservice')
        ->expectsOutput('Deleted 0 web service logs.')
        ->assertSuccessful();
});
