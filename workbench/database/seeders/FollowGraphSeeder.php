<?php

declare(strict_types=1);

namespace Workbench\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;

/**
 * Deterministic follow dataset for the workbench demo.
 *
 * It builds a few communities: a creator followed by a large audience, a
 * mutual gamer group, an artist circle, promotional accounts that follow many
 * people without follow-backs, and a handful of small mutual rings.
 */
final class FollowGraphSeeder extends Seeder
{
    /** @var array<string, array{from: string, to: string, at: string}> */
    private array $edges = [];

    public function run(): void
    {
        mt_srand(584);

        DB::table('follows')->delete();

        $recent = now()->subDays(3)->toDateTimeString();
        $older = now()->subMonth()->toDateTimeString();

        // A creator with a large audience; the newest followers drive the
        // "fastest growing" insight.
        for ($i = 1; $i <= 60; $i++) {
            $this->follow('fan-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'creator-1', $i <= 20 ? $recent : $older);
        }

        // Five creators share part of the audience.
        for ($creator = 2; $creator <= 5; $creator++) {
            for ($i = 1; $i <= 24; $i++) {
                $fan = 'fan-'.str_pad((string) (($i * $creator) % 60 + 1), 3, '0', STR_PAD_LEFT);
                $this->follow($fan, 'creator-'.$creator, $older);
            }
        }

        // Tight follow rings of three accounts, all following each other.
        for ($group = 0; $group < 6; $group++) {
            $members = [
                'fan-'.str_pad((string) ($group * 3 + 1), 3, '0', STR_PAD_LEFT),
                'fan-'.str_pad((string) ($group * 3 + 2), 3, '0', STR_PAD_LEFT),
                'fan-'.str_pad((string) ($group * 3 + 3), 3, '0', STR_PAD_LEFT),
            ];

            foreach ($members as $from) {
                foreach ($members as $to) {
                    if ($from !== $to) {
                        $this->follow($from, $to, $older);
                    }
                }
            }

            $this->follow($members[0], 'creator-1', $older);
            $this->follow($members[1], 'creator-2', $older);
        }

        // Promotional accounts follow many people and almost never get one back.
        foreach (['promo-1', 'promo-2', 'promo-3'] as $index => $promo) {
            for ($i = 1; $i <= 34; $i++) {
                $target = 'fan-'.str_pad((string) (($i + $index * 7) % 60 + 1), 3, '0', STR_PAD_LEFT);
                $this->follow($promo, $target, $recent);
            }

            $this->follow($promo, 'creator-1', $recent);
        }

        // A gamer group where most relationships are mutual.
        for ($i = 1; $i <= 16; $i++) {
            $from = 'gamer-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $this->follow($from, 'gamer-'.str_pad((string) ($i % 16 + 1), 2, '0', STR_PAD_LEFT), $older);
            $this->follow($from, 'gamer-'.str_pad((string) (($i + 2) % 16 + 1), 2, '0', STR_PAD_LEFT), $older);
            $this->follow($from, 'gamer-'.str_pad((string) (($i + 6) % 16 + 1), 2, '0', STR_PAD_LEFT), $older);
        }

        // An artist circle: a hub plus mutual pairs.
        for ($i = 1; $i <= 9; $i++) {
            $artist = 'artist-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $this->follow($artist, 'artist-hub', $older);
        }

        foreach ([[1, 2], [3, 4], [5, 6], [7, 8]] as [$left, $right]) {
            $a = 'artist-'.str_pad((string) $left, 2, '0', STR_PAD_LEFT);
            $b = 'artist-'.str_pad((string) $right, 2, '0', STR_PAD_LEFT);
            $this->follow($a, $b, $older);
            $this->follow($b, $a, $older);
        }

        $rows = array_values($this->edges);

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('follows')->insert(array_map(static fn (array $edge): array => [
                'follower_id' => $edge['from'],
                'followee_id' => $edge['to'],
                'created_at' => $edge['at'],
                'updated_at' => $edge['at'],
            ], $chunk));
        }

        app(GraphManager::class)->rebuild('follows', true);
    }

    private function follow(string $from, string $to, string $at): void
    {
        if ($from === $to) {
            return;
        }

        $this->edges[$from.'|'.$to] = ['from' => $from, 'to' => $to, 'at' => $at];
    }
}
