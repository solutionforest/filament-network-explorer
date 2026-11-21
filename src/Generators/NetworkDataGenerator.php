<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Generators;

use Closure;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Generates the three benchmark datasets with realistic shapes.
 *
 * The shapes are deliberately scale-free so the same command is meaningful at
 * 10 000 users (a laptop run) and at 10 000 000 users (the reference box):
 *
 * - referrals: a seeded chain of `chain_depth` users plus a popularity-skewed
 *   forest, so a few referrers own huge trees and most users refer nobody;
 * - follows: `follows_per_user` outbound edges per user, a popularity skew
 *   that produces very high in-degrees and `celebrity_count` accounts with
 *   roughly `celebrity_followers` followers each;
 * - co-play: matches of `players_per_match` members drawn from fixed
 *   communities, so repeat partners exist and groups stay bounded.
 *
 * Rows stream through the engine's native bulk loader; nothing is loaded into
 * PHP memory beyond one chunk.
 */
final class NetworkDataGenerator
{
    private const TIMESTAMP_BUCKETS = 1825;

    private const HUB_POOL = 512;

    public function __construct(private readonly BulkLoader $loader) {}

    /**
     * Generate the referral tree and the host user rows.
     *
     * @param  Closure(int): void|null  $onProgress
     * @return int the number of users written
     */
    public function generateReferrals(DataGenerationOptions $options, ?Closure $onProgress = null): int
    {
        if ($options->users === 0) {
            return 0;
        }

        $this->ensureTable($options->usersTable);
        $this->truncate($options->usersTable, $options->truncate);

        $start = $options->resume ? $this->maxWritten($options->usersTable, 'id') : 0;

        if ($start >= $options->users) {
            return 0;
        }

        return $this->loader->load(
            $options->usersTable,
            ['id', 'referred_by_id', 'created_at', 'updated_at'],
            $this->referralRows($options, $start, $onProgress),
        );
    }

    /**
     * Generate the follow pivot.
     *
     * @param  Closure(int): void|null  $onProgress
     * @return int the number of edges written
     */
    public function generateFollows(DataGenerationOptions $options, ?Closure $onProgress = null): int
    {
        if ($options->users === 0 || $options->followsPerUser === 0) {
            return 0;
        }

        $this->ensureTable($options->followsTable);
        $this->truncate($options->followsTable, $options->truncate);

        $start = $options->resume ? $this->maxWritten($options->followsTable, 'follower_id') : 0;

        if ($start >= $options->users) {
            return 0;
        }

        return $this->loader->load(
            $options->followsTable,
            ['follower_id', 'followee_id', 'created_at'],
            $this->followRows($options, $start, $onProgress),
            $options->resume,
        );
    }

    /**
     * Generate the match player pivot that backs the co-play graph.
     *
     * @param  Closure(int): void|null  $onProgress
     * @return int the number of rows written
     */
    public function generateCoPlay(DataGenerationOptions $options, ?Closure $onProgress = null): int
    {
        $matches = $options->matches();

        if ($options->users < 2 || $matches === 0) {
            return 0;
        }

        $this->ensureTable($options->matchPlayersTable);
        $this->truncate($options->matchPlayersTable, $options->truncate);

        $start = $options->resume ? $this->maxWritten($options->matchPlayersTable, 'match_id') : 0;

        if ($start >= $matches) {
            return 0;
        }

        return $this->loader->load(
            $options->matchPlayersTable,
            ['match_id', 'user_id', 'created_at'],
            $this->coPlayRows($options, $start, $onProgress),
            $options->resume,
        );
    }

    /**
     * @return iterable<int, list<bool|float|int|string|null>>
     */
    private function referralRows(DataGenerationOptions $options, int $start, ?Closure $onProgress): iterable
    {
        $rng = new Rng($options->seed ^ $start);
        $timestamps = $this->timestamps();
        $users = $options->users;
        $chain = min($options->chainDepth, $users) + 1;
        $hubs = [];

        // Replaying the generator from `$start` needs the hub pool as it was
        // after the previous chunk: the first HUB_POOL ids.
        for ($hub = 1; $hub <= min($start, self::HUB_POOL); $hub++) {
            $hubs[] = $hub;
        }

        if ($hubs === []) {
            $hubs = [1];
        }

        for ($id = $start + 1; $id <= $users; $id++) {
            $parent = match (true) {
                $id === 1 => null,
                $id <= $chain => $id - 1,
                $rng->chance(0.85) => $hubs[$rng->next() % count($hubs)],
                $rng->chance(0.75) => $rng->between(max(1, $id - 5000), $id - 1),
                default => $rng->between(1, $id - 1),
            };

            if (count($hubs) < self::HUB_POOL) {
                $hubs[] = $id;
            } elseif ($rng->chance(0.002)) {
                $hubs[$rng->next() % self::HUB_POOL] = $id;
            }

            $created = $timestamps[$this->timestampIndex($id, $users)];

            yield [$id, $parent, $created, $created];

            if ($onProgress !== null && $id % $options->chunk === 0) {
                $onProgress($id);
            }
        }
    }

    /**
     * @return iterable<int, list<bool|float|int|string|null>>
     */
    private function followRows(DataGenerationOptions $options, int $start, ?Closure $onProgress): iterable
    {
        $rng = new Rng($options->seed ^ 0x5F3759DF ^ $start);
        $timestamps = $this->timestamps();
        $users = $options->users;
        $perUser = min($options->followsPerUser, max(0, $users - 1));
        $celebrities = max(0, min($options->celebrityCount, $perUser));
        $celebrityRate = min(1.0, $options->celebrityFollowers / max(1, $users));
        $written = 0;
        $first = $start + 1;

        for ($follower = $first; $follower <= $users; $follower++) {
            /** @var array<int, true> $targets */
            $targets = [];

            for ($celebrity = 1; $celebrity <= $celebrities; $celebrity++) {
                if ($celebrity !== $follower && $rng->chance($celebrityRate)) {
                    $targets[$celebrity] = true;
                }
            }

            $attempts = 0;

            while (count($targets) < $perUser && $attempts < $perUser * 4) {
                $attempts++;

                $target = $rng->chance(0.6)
                    ? 1 + (int) floor(($users - 1) * ($rng->fraction() ** 3))
                    : $rng->between(1, $users);

                if ($target === $follower) {
                    continue;
                }

                $targets[$target] = true;
            }

            $created = $timestamps[$this->timestampIndex($follower, $users)];

            foreach (array_keys($targets) as $target) {
                yield [$follower, $target, $created];
                $written++;

                if ($onProgress !== null && $written % $options->chunk === 0) {
                    $onProgress($written);
                }
            }
        }
    }

    /**
     * @return iterable<int, list<bool|float|int|string|null>>
     */
    private function coPlayRows(DataGenerationOptions $options, int $start, ?Closure $onProgress): iterable
    {
        $rng = new Rng($options->seed ^ 0x2545F491 ^ $start);
        $timestamps = $this->timestamps();
        $users = $options->users;
        $matches = $options->matches();
        $size = max($options->communitySize, $options->playersPerMatch);
        $communities = max(1, intdiv($users + $size - 1, $size));
        $written = 0;
        $first = $start + 1;

        for ($match = $first; $match <= $matches; $match++) {
            $community = ($match * 2_654_435_761) % $communities;
            $start = ($community * $size) + 1;
            $end = min($users, ($community + 1) * $size);

            /** @var array<int, true> $players */
            $players = [];
            $attempts = 0;

            while (count($players) < $options->playersPerMatch
                && count($players) < ($end - $start + 1)
                && $attempts < $options->playersPerMatch * 4) {
                $attempts++;
                $players[$rng->between($start, $end)] = true;
            }

            $created = $timestamps[$this->timestampIndex($match, $matches)];

            foreach (array_keys($players) as $player) {
                yield [$match, $player, $created];
                $written++;

                if ($onProgress !== null && $written % $options->chunk === 0) {
                    $onProgress($written);
                }
            }
        }
    }

    /**
     * One timestamp string per day over the generated window, reused per row.
     *
     * @return list<string>
     */
    private function timestamps(): array
    {
        $start = (new DateTimeImmutable('-5 years'))->getTimestamp();
        $timestamps = [];

        for ($day = 0; $day < self::TIMESTAMP_BUCKETS; $day++) {
            $timestamps[] = date('Y-m-d H:i:s', $start + ($day * 86400));
        }

        return $timestamps;
    }

    private function timestampIndex(int $position, int $total): int
    {
        if ($total <= 1) {
            return 0;
        }

        $index = (int) floor((($position - 1) / $total) * (self::TIMESTAMP_BUCKETS - 1));

        return max(0, min(self::TIMESTAMP_BUCKETS - 1, $index));
    }

    /**
     * The last key already written to a table, or 0 when it is empty.
     */
    private function maxWritten(string $table, string $column): int
    {
        $value = DB::table($table)->max($column);

        return is_numeric($value) ? (int) $value : 0;
    }

    private function ensureTable(string $table): void
    {
        if (! DB::getSchemaBuilder()->hasTable($table)) {
            throw new RuntimeException(
                "Table [{$table}] does not exist. Create the host table (see benchmarks/schema.sql) before generating data.",
            );
        }
    }

    private function truncate(string $table, bool $truncate): void
    {
        if ($truncate) {
            DB::table($table)->truncate();
        }
    }
}
