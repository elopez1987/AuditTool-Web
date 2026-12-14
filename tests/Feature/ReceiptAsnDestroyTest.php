<?php

declare(strict_types=1);

use App\Exceptions\ApiBusinessRuleException;
use App\Exceptions\ApiEntityNotFoundException;
use App\Http\Controllers\Receipt\ReceiptAsnsController;
use App\User;
use Auth0\Laravel\Middleware\AuthenticatorMiddleware;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    $this->withoutMiddleware(AuthenticatorMiddleware::class);
    $this->prepareAuthenticationSchema();
    $userId = $this->localUser(['username' => 'receipt.operator']);
    $this->actingAs(User::findOrFail($userId), 'web');

    Schema::create('receiptasn', function (Blueprint $table): void {
        $table->id();
        $table->string('uuid_asn');
        $table->string('centerid');
        $table->string('warehouseid');
        $table->string('statusid');
    });
    Schema::create('receipt_verifications', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('receiptasn_id');
    });

    DB::table('receiptasn')->insert([
        'id' => 1,
        'uuid_asn' => 'a8d50b98-d09b-44a8-ab54-5a18449de916',
        'centerid' => 'CENTER',
        'warehouseid' => 'WAREHOUSE',
        'statusid' => 'PG',
    ]);
    DB::table('securityaccesswarehouses')->insert([
        'username' => 'receipt.operator',
        'centerid' => 'CENTER',
        'warehouseid' => 'WAREHOUSE',
    ]);
});

it('redirects a successful web deletion with a success alert', function (): void {
    $this->delete(route('receiptasn.destroy', 1))
        ->assertRedirect(route('receiptasn.index'))
        ->assertSessionHas('success', 'Recibo eliminado con éxito.')
        ->assertSessionMissing('error');

    $this->assertDatabaseMissing('receiptasn', ['id' => 1]);
});

it('redirects blocked web deletions with an error alert instead of API JSON', function (string $status, bool $acceptJson): void {
    DB::table('receiptasn')->where('id', 1)->update(['statusid' => $status]);
    $headers = $acceptJson ? ['Accept' => 'application/json'] : [];

    $this->delete(route('receiptasn.destroy', 1), [], $headers)
        ->assertRedirect(route('receiptasn.index'))
        ->assertSessionHas('error', 'No se permite modificar o eliminar el esperado después de iniciar la recepción.')
        ->assertSessionMissing('success');

    $this->assertDatabaseHas('receiptasn', ['id' => 1, 'statusid' => $status]);
})->with(['IP', 'PR', 'TR'])->with([true, false]);

it('keeps a scheduled receipt with existing verifications and flashes the business rule', function (): void {
    DB::table('receipt_verifications')->insert(['receiptasn_id' => 1]);

    $this->delete(route('receiptasn.destroy', 1))
        ->assertRedirect(route('receiptasn.index'))
        ->assertSessionHas('error', 'No se permite modificar o eliminar el esperado después de iniciar la recepción.');

    $this->assertDatabaseHas('receiptasn', ['id' => 1]);
});

it('redirects an inaccessible receipt deletion with an error alert', function (): void {
    DB::table('securityaccesswarehouses')->delete();

    $this->delete(route('receiptasn.destroy', 1))
        ->assertRedirect(route('receiptasn.index'))
        ->assertSessionHas('error', 'Vale no encontrado.');

    $this->assertDatabaseHas('receiptasn', ['id' => 1]);
});

it('preserves the JSON response for API exceptions', function (string $exceptionClass, int $status): void {
    Route::delete('/api/test-receipt-deletion-error', function () use ($exceptionClass): never {
        throw new $exceptionClass('Receipt operation rejected.');
    });

    $this->delete('/api/test-receipt-deletion-error')
        ->assertStatus($status)
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonPath('message', 'Receipt operation rejected.')
        ->assertJsonPath('code', $status);
})->with([[ApiBusinessRuleException::class, 409], [ApiEntityNotFoundException::class, 404]]);

it('exposes receipt destruction only through authenticated web routes', function (): void {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => $route->getActionName() === ReceiptAsnsController::class.'@destroy');

    expect($routes)->toHaveCount(1)
        ->and($routes->first()->gatherMiddleware())->toContain('web', 'auth')
        ->and($routes->first()->gatherMiddleware())->not->toContain('api');
});
