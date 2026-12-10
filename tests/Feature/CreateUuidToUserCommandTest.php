<?php

declare(strict_types=1);

use App\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->prepareAuthenticationSchema();

    Schema::table('users', function (Blueprint $table): void {
        $table->timestamps();
    });
});

it('succeeds when there are no users', function (): void {
    $this->artisan('create:uuid-to-user')->assertSuccessful();

    expect(DB::table('users')->count())->toBe(0);
});

it('regenerates UUIDs for active and soft-deleted users while preserving model events', function (): void {
    $originalUuid = (string) Str::uuid();
    $deletedAt = '2026-01-01 12:00:00';
    $activeId = $this->localUser(['uuiduser' => $originalUuid]);
    $deletedId = $this->localUser(['uuiduser' => null, 'deleted_at' => $deletedAt]);

    Event::fake(['eloquent.updated: '.User::class]);

    $this->artisan('create:uuid-to-user')->assertSuccessful();

    $users = DB::table('users')->orderBy('id')->get();

    expect($users->pluck('id')->all())->toBe([$activeId, $deletedId]);

    foreach ($users as $user) {
        expect(Str::isUuid($user->uuiduser, version: 4))->toBeTrue();
        expect($user->uuiduser)->not->toBe($originalUuid);
        expect($user->updated_at)->not->toBeNull();
        expect($user->name)->toBe('Mobile User');
    }

    expect($users->pluck('uuiduser')->unique())->toHaveCount(2);
    expect($users->last()->deleted_at)->toBe($deletedAt);
    Event::assertDispatchedTimes('eloquent.updated: '.User::class, 2);
});

it('processes every user across batches without loading the entire table first', function (): void {
    for ($index = 0; $index < 501; $index++) {
        $this->localUser(['uuiduser' => null]);
    }

    $retrievedCount = 0;
    $updatedIds = [];
    $firstUpdateRetrievedCount = null;

    Event::listen('eloquent.retrieved: '.User::class, function (User $user) use (&$retrievedCount): void {
        $retrievedCount++;
    });
    Event::listen('eloquent.updated: '.User::class, function (User $user) use (&$updatedIds, &$firstUpdateRetrievedCount, &$retrievedCount): void {
        $firstUpdateRetrievedCount ??= $retrievedCount;
        $updatedIds[] = $user->id;
    });

    $this->artisan('create:uuid-to-user')->assertSuccessful();

    $uuids = DB::table('users')->pluck('uuiduser');

    expect($firstUpdateRetrievedCount)->toBe(100);
    expect($retrievedCount)->toBe(501);
    expect($updatedIds)->toBe(range(1, 501));
    expect($uuids->filter(static fn (?string $uuid): bool => Str::isUuid($uuid, version: 4)))->toHaveCount(501);
    expect($uuids->unique())->toHaveCount(501);
});
