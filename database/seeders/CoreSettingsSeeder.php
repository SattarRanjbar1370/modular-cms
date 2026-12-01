<?php

namespace Database\Seeders;

use App\Services\SettingsService;
use Illuminate\Database\Seeder;

class CoreSettingsSeeder extends Seeder
{
    public function run(): void
    {
        app(SettingsService::class)->syncDefinitions();
    }
}
