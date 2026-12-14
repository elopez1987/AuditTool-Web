<?php

declare(strict_types=1);

use App\Http\Controllers\Configuration\WebService\WebServiceLogController;
use App\User;
use Auth0\Laravel\Middleware\AuthenticatorMiddleware;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    $this->withoutMiddleware(AuthenticatorMiddleware::class);
    $this->prepareAuthenticationSchema();
    $this->actingAs(User::findOrFail($this->localUser()), 'web');
    Gate::before(static fn (): bool => true);

    Schema::create('systemeventwebservice', function (Blueprint $table): void {
        $table->id();
        foreach (['reference', 'servicename', 'code', 'message', 'type', 'value01'] as $column) {
            $table->string($column)->nullable();
        }
        $table->timestamps();
    });

    foreach ([
        [1, 'REF-001', 'ServiceA', '200', '2026-12-09 23:59:59'],
        [2, 'REF-001', 'ServiceA', '200', '2026-12-10 00:00:00'],
        [3, 'REF-002', 'ServiceB', '500', '2026-12-10 23:59:59'],
        [4, 'REF-001', 'ServiceA', '200', '2026-12-11 00:00:00'],
        [5, 'REF-003', 'ServiceA', '0', '2026-12-10 12:00:00'],
    ] as [$id, $reference, $serviceName, $code, $createdAt]) {
        DB::table('systemeventwebservice')->insert([
            'id' => $id,
            'reference' => $reference,
            'servicename' => $serviceName,
            'code' => $code,
            'created_at' => $createdAt,
        ]);
    }
});

it('filters web service logs using optional combined criteria', function (array $filters, array $expectedIds): void {
    $response = $this->getJson(route('getDataLogsWs', array_merge([
        'draw' => 1,
        'start' => 0,
        'length' => 100,
    ], $filters)));

    $response->assertOk()->assertJsonPath('recordsFiltered', count($expectedIds));

    expect(array_column($response->json('data'), 'id'))->toEqualCanonicalizing($expectedIds);
})->with([
    'no filters' => [[], [1, 2, 3, 4, 5]],
    'reference' => [['reference' => 'REF-001'], [1, 2, 4]],
    'service' => [['servicename' => 'ServiceB'], [3]],
    'code' => [['code' => '500'], [3]],
    'zero code' => [['code' => '0'], [5]],
    'start only' => [['date_in' => '2026-12-10'], [2, 3, 4, 5]],
    'end only' => [['date_out' => '2026-12-10'], [1, 2, 3, 5]],
    'same day including boundaries' => [['date_in' => '2026-12-10', 'date_out' => '2026-12-10'], [2, 3, 5]],
    'combined filters' => [[
        'reference' => 'REF-001',
        'servicename' => 'ServiceA',
        'code' => '200',
        'date_in' => '2026-12-10',
        'date_out' => '2026-12-10',
    ], [2]],
    'no matches' => [['servicename' => 'UnknownService'], []],
    'blank filters' => [['servicename' => '', 'code' => '', 'date_in' => '', 'date_out' => ''], [1, 2, 3, 4, 5]],
]);

it('rejects invalid dates and reversed ranges', function (array $filters, string $field): void {
    $this->getJson(route('getDataLogsWs', $filters))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'invalid start' => [['date_in' => 'invalid'], 'date_in'],
    'invalid end' => [['date_out' => '2026-02-30'], 'date_out'],
    'reversed range' => [['date_in' => '2026-12-11', 'date_out' => '2026-12-10'], 'date_out'],
]);

it('passes initial filter values to the index view', function (): void {
    $filters = [
        'reference' => 'REF-001',
        'servicename' => 'ServiceA',
        'code' => '200',
        'date_in' => '2026-12-10',
        'date_out' => '2026-12-11',
    ];

    $view = $this->app->make(WebServiceLogController::class)->index(
        Request::create('/webservicelog', 'GET', $filters),
    );

    expect($view->name())->toBe('Configuration.LogWebService.index')
        ->and($view->getData()['filters'])->toBe($filters);
});
