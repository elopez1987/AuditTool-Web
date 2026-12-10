<?php

declare(strict_types=1);

namespace App\Console\Commands\General;

use App\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreateUuidToUserCommand extends Command
{
    protected $signature = 'create:uuid-to-user';

    protected $description = 'Regenerate UUIDs for all users, including soft-deleted users';

    public function handle(): void
    {
        foreach (User::withTrashed()->lazyById(100) as $user) {
            $user->uuiduser = (string) Str::uuid();
            $user->save();
        }
    }
}
