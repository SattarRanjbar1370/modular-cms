<?php

namespace App\Console\Commands;

use App\Models\SiteOwner;
use App\Models\User;
use App\Services\OwnershipService;
use Database\Seeders\IdentitySeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CreateLocalOwner extends Command
{
    protected $signature = 'cms:local-owner {--email=owner@local.test : Local owner email} {--name=Local Owner : Local owner display name}';

    protected $description = 'Create a random-credential Owner for local visual testing only.';

    public function handle(IdentitySeeder $identity, OwnershipService $ownership): int
    {
        if (config('app.env') !== 'local') {
            $this->error('This command is available only when APP_ENV=local.');

            return self::FAILURE;
        }

        if (SiteOwner::query()->exists()) {
            $this->error('A local Owner already exists; no account was changed.');

            return self::FAILURE;
        }

        $email = Str::lower(trim((string) $this->option('email')));
        $name = trim((string) $this->option('name'));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '') {
            $this->error('A valid email and non-empty name are required.');

            return self::FAILURE;
        }
        if (User::query()->where('email', $email)->exists()) {
            $this->error('That email is already in use; no account was changed.');

            return self::FAILURE;
        }

        $password = bin2hex(random_bytes(24));
        DB::transaction(function () use ($email, $name, $password, $identity, $ownership): void {
            $identity->run();
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'email_verified_at' => now(),
                'password' => Hash::make($password),
                'status' => 'active',
                'failed_login_count' => 0,
            ]);
            $ownership->establish($user);
        });

        $this->info('Local Owner created.');
        $this->line('Email: '.$email);
        $this->line('Password (shown once): '.$password);
        $this->warn('The password is not stored in the repository, .env, or application logs.');

        return self::SUCCESS;
    }
}
