<?php

declare(strict_types=1);

namespace Workbench\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Deterministic reward redemptions over the last five years for the
 * co-play demo players, so the activity insights page has a real trend.
 */
final class RewardRedemptionSeeder extends Seeder
{
    private const REWARDS = ['Coffee voucher', 'Cinema ticket', 'Game credits', 'Tote bag', 'Gift card', 'Headphones'];

    public function run(): void
    {
        DB::table('reward_redemptions')->delete();
        DB::table('rewards')->delete();

        foreach (self::REWARDS as $index => $name) {
            DB::table('rewards')->insert(['id' => $index + 1, 'name' => $name]);
        }

        mt_srand(2026);
        $thisYear = (int) now()->year;
        $rows = [];

        for ($squad = 1; $squad <= 3; $squad++) {
            for ($player = 1; $player <= 5; $player++) {
                $user = 'squad-'.$squad.'-player-'.$player;

                for ($year = $thisYear - 4; $year <= $thisYear; $year++) {
                    // Redemptions grow year on year; game credits take off in the last two years.
                    $count = mt_rand(1, 3) + ($year - $thisYear + 4);

                    for ($i = 0; $i < $count; $i++) {
                        $reward = $year >= $thisYear - 1 && mt_rand(0, 2) === 0 ? 3 : mt_rand(1, count(self::REWARDS));
                        $month = $year === $thisYear ? mt_rand(1, max(1, (int) now()->month)) : mt_rand(1, 12);

                        $rows[] = [
                            'user_id' => $user,
                            'reward_id' => $reward,
                            'quantity' => mt_rand(1, 2),
                            'redeemed_at' => sprintf('%04d-%02d-%02d 12:00:00', $year, $month, mt_rand(1, 28)),
                        ];
                    }
                }
            }
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('reward_redemptions')->insert($chunk);
        }
    }
}
