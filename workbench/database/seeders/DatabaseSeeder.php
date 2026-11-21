<?php

declare(strict_types=1);

namespace Workbench\Database\Seeders;

use Illuminate\Database\Seeder;
use Workbench\App\Models\User;

final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'demo@example.com'],
            [
                'name' => 'Demo Analyst',
                'password' => 'password',
                'email_verified_at' => now(),
            ],
        );

        app(ShowcaseGraphSeeder::class)->run();
        app(FollowGraphSeeder::class)->run();
        app(FollowPeopleSeeder::class)->run();
        app(CoPlayGraphSeeder::class)->run();
        app(RewardRedemptionSeeder::class)->run();
    }
}
