<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Generators;

use InvalidArgumentException;

/**
 * Validated command-line options for the benchmark data generator.
 */
final readonly class DataGenerationOptions
{
    public function __construct(
        public int $users = 0,
        public int $followsPerUser = 50,
        public int $matchPlayers = 0,
        public int $playersPerMatch = 10,
        public int $chainDepth = 90,
        public int $celebrityCount = 5,
        public int $celebrityFollowers = 1_200_000,
        public int $communitySize = 200,
        public int $seed = 1,
        public int $batch = 2000,
        public int $chunk = 100_000,
        public bool $resume = false,
        public bool $truncate = false,
        public string $usersTable = 'users',
        public string $followsTable = 'follows',
        public string $matchPlayersTable = 'match_players',
    ) {
        if ($users < 0) {
            throw new InvalidArgumentException('The user count cannot be negative.');
        }

        if ($followsPerUser < 0) {
            throw new InvalidArgumentException('The follows-per-user count cannot be negative.');
        }

        if ($matchPlayers < 0) {
            throw new InvalidArgumentException('The match player count cannot be negative.');
        }

        if ($playersPerMatch < 2) {
            throw new InvalidArgumentException('A match needs at least two players.');
        }

        if ($chainDepth < 0) {
            throw new InvalidArgumentException('The chain depth cannot be negative.');
        }

        if ($celebrityCount < 0) {
            throw new InvalidArgumentException('The celebrity count cannot be negative.');
        }

        if ($communitySize < 2) {
            throw new InvalidArgumentException('A community needs at least two members.');
        }

        if ($batch < 1) {
            throw new InvalidArgumentException('The batch size must be positive.');
        }

        if ($chunk < 1) {
            throw new InvalidArgumentException('The chunk size must be positive.');
        }

        if ($truncate && $resume) {
            throw new InvalidArgumentException('--truncate and --resume cannot be combined.');
        }
    }

    /**
     * The number of matches implied by the requested match player count.
     */
    public function matches(): int
    {
        return intdiv($this->matchPlayers, $this->playersPerMatch);
    }
}
