<?php

declare(strict_types=1);

namespace Workbench\Database\Seeders;

use DateTimeInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;

/**
 * Deterministic co-play dataset for the workbench demo.
 *
 * It builds a few regular squads that keep playing together, two accounts that
 * only ever play with each other, a 100-player lobby (the pair cap is
 * documented in the config), and a shared-device overlap for a handful of
 * players.
 */
final class CoPlayGraphSeeder extends Seeder
{
    /** @var array<string, array<string, DateTimeInterface>> */
    private array $matches = [];

    public function run(): void
    {
        DB::table('match_players')->delete();
        DB::table('user_devices')->delete();

        $older = now()->subDays(20);
        $recent = now()->subDays(2);

        // Three regular five-player squads.
        for ($squad = 1; $squad <= 3; $squad++) {
            for ($match = 1; $match <= 10; $match++) {
                $matchId = 'squad-'.$squad.'-match-'.str_pad((string) $match, 2, '0', STR_PAD_LEFT);

                for ($player = 1; $player <= 5; $player++) {
                    $userId = 'squad-'.$squad.'-player-'.$player;
                    $this->join($matchId, $userId, $match <= 3 ? $recent : $older);
                }
            }
        }

        // A suspicious pair that only ever plays together.
        for ($match = 1; $match <= 9; $match++) {
            $matchId = 'pair-match-'.str_pad((string) $match, 2, '0', STR_PAD_LEFT);
            $this->join($matchId, 'alt-main', $older);
            $this->join($matchId, 'alt-smurf', $older);
        }

        // A 100-player lobby to show the documented pair bound.
        for ($player = 1; $player <= 100; $player++) {
            $this->join('lobby-big', 'lobby-'.str_pad((string) $player, 3, '0', STR_PAD_LEFT), $older);
        }

        // A casual group that rarely repeats.
        for ($match = 1; $match <= 12; $match++) {
            $matchId = 'casual-'.str_pad((string) $match, 2, '0', STR_PAD_LEFT);

            for ($player = 1; $player <= 6; $player++) {
                $index = ($match * 3 + $player) % 40;
                $this->join($matchId, 'casual-'.str_pad((string) $index, 2, '0', STR_PAD_LEFT), $older);
            }
        }

        $rows = [];

        foreach ($this->matches as $matchId => $players) {
            foreach ($players as $userId => $at) {
                $rows[] = ['match_id' => $matchId, 'user_id' => $userId, 'at' => $at];
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('match_players')->insert(array_map(static fn (array $row): array => [
                'match_id' => $row['match_id'],
                'user_id' => $row['user_id'],
                'created_at' => $row['at']->format('Y-m-d H:i:s'),
                'updated_at' => $row['at']->format('Y-m-d H:i:s'),
            ], $chunk));
        }

        // Players that share hardware, used for the shared-device overlap.
        $devices = [
            'device-shared-1' => ['alt-main', 'alt-smurf', 'squad-1-player-1'],
            'device-shared-2' => ['squad-1-player-2', 'squad-1-player-3'],
            'device-shared-3' => ['squad-2-player-1', 'casual-00'],
        ];

        foreach ($devices as $device => $users) {
            foreach ($users as $user) {
                DB::table('user_devices')->insert([
                    'user_id' => $user,
                    'device_id' => $device,
                    'created_at' => $older,
                    'updated_at' => $older,
                ]);
            }
        }

        $manager = app(GraphManager::class);
        $manager->rebuild('co-play', true);
        $manager->rebuild('shared-devices', true);
    }

    private function join(string $matchId, string $userId, DateTimeInterface $at): void
    {
        if (! isset($this->matches[$matchId])) {
            $this->matches[$matchId] = [];
        }

        $this->matches[$matchId][$userId] = $at;
    }
}
