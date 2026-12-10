<?php

declare(strict_types=1);

use App\Models\Receipt\ReceiptAsn;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\SqlServerConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    $this->travelTo(now()->setDate(2026, 12, 9)->setTime(18, 30, 0));

    Schema::create('receiptasn', function (Blueprint $table): void {
        $table->id();
        $table->string('statusid');
        $table->dateTime('addasndate')->nullable();
        $table->timestamps();
    });
});

it('succeeds when there are no scheduled receipts to cancel', function (): void {
    $this->artisan('clear:receiptasn')
        ->expectsOutput('Cancelled 0 scheduled receipts.')
        ->assertSuccessful();
});

it('cancels only scheduled receipts strictly older than ten days and preserves mass update behavior', function (): void {
    DB::table('receiptasn')->insert([
        ['id' => 1, 'statusid' => 'PG', 'addasndate' => '2026-11-29 18:29:59'],
        ['id' => 2, 'statusid' => 'PG', 'addasndate' => '2026-11-29 18:30:00'],
        ['id' => 3, 'statusid' => 'PG', 'addasndate' => '2026-11-29 18:30:01'],
        ['id' => 4, 'statusid' => 'IP', 'addasndate' => '2026-11-01 00:00:00'],
        ['id' => 5, 'statusid' => 'CE', 'addasndate' => '2026-11-01 00:00:00'],
        ['id' => 6, 'statusid' => 'PG', 'addasndate' => null],
    ]);
    Event::fake(['eloquent.updated: '.ReceiptAsn::class]);

    $this->artisan('clear:receiptasn')
        ->expectsOutput('Cancelled 1 scheduled receipts.')
        ->assertSuccessful();

    $receipts = DB::table('receiptasn')->orderBy('id')->get();

    expect($receipts->pluck('statusid')->all())->toBe(['CE', 'PG', 'PG', 'IP', 'CE', 'PG']);
    expect($receipts->first()->updated_at)->toBe('2026-12-09 18:30:00');
    expect($receipts->first()->addasndate)->toBe('2026-11-29 18:29:59');
    expect($receipts->first()->created_at)->toBeNull();
    expect($receipts->skip(1)->pluck('updated_at')->all())->toBe([null, null, null, null, null]);
    Event::assertNotDispatched('eloquent.updated: '.ReceiptAsn::class);
});

it('cancels all expired receipts in bounded batches without skipping any', function (int $expiredCount): void {
    foreach (array_chunk(range(1, $expiredCount), 250) as $ids) {
        DB::table('receiptasn')->insert(array_map(
            static fn (int $id): array => [
                'id' => $id,
                'statusid' => 'PG',
                'addasndate' => '2026-11-01 00:00:00',
            ],
            $ids,
        ));
    }
    $remainingAfterBatches = [];

    DB::listen(function (QueryExecuted $query) use (&$remainingAfterBatches): void {
        if (str_starts_with($query->sql, 'update "receiptasn"')) {
            $remainingAfterBatches[] = DB::table('receiptasn')->where('statusid', 'PG')->count();
        }
    });

    $this->artisan('clear:receiptasn')
        ->expectsOutput("Cancelled {$expiredCount} scheduled receipts.")
        ->assertSuccessful();

    expect($remainingAfterBatches)->toBe($expiredCount === 2000 ? [1000, 0, 0] : [1001, 1, 0]);
    expect(DB::table('receiptasn')->where('statusid', 'CE')->count())->toBe($expiredCount);

    $this->artisan('clear:receiptasn')
        ->expectsOutput('Cancelled 0 scheduled receipts.')
        ->assertSuccessful();
})->with([2000, 2001]);

it('compiles bounded Eloquent updates using SQL Server TOP without a live connection', function (): void {
    $connection = Mockery::mock(SqlServerConnection::class)->makePartial();
    $connection->__construct(static fn () => throw new RuntimeException('No live database is permitted.'));
    $connection->shouldReceive('update')
        ->once()
        ->with(
            'update top (1000) [receiptasn] set [statusid] = ?, [receiptasn].[updated_at] = ? where [statusid] = ? and [addasndate] < ?',
            Mockery::on(static fn (array $bindings): bool => count($bindings) === 4
                && $bindings[0] === 'CE'
                && $bindings[1] === '2026-12-09 18:30:00'
                && $bindings[2] === 'PG'
                && $bindings[3]->format('Y-m-d H:i:s') === '2026-11-29 18:30:00'),
        )
        ->andReturn(0);
    $resolver = Mockery::mock(ConnectionResolverInterface::class);
    $resolver->shouldReceive('connection')->with(null)->andReturn($connection);
    $originalResolver = ReceiptAsn::getConnectionResolver();
    ReceiptAsn::setConnectionResolver($resolver);

    try {
        $this->artisan('clear:receiptasn')
            ->expectsOutput('Cancelled 0 scheduled receipts.')
            ->assertSuccessful();
    } finally {
        ReceiptAsn::setConnectionResolver($originalResolver);
    }
});
