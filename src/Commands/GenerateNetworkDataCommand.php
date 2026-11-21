<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Commands;

use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use SolutionForest\FilamentNetworkExplorer\Generators\BulkLoader;
use SolutionForest\FilamentNetworkExplorer\Generators\DataGenerationOptions;
use SolutionForest\FilamentNetworkExplorer\Generators\NetworkDataGenerator;

final class GenerateNetworkDataCommand extends Command
{
    protected $signature = 'network-graph:generate
        {--users=0 : Number of host user rows (and referral nodes) to create}
        {--follows-per-user=50 : Outbound follow edges per user}
        {--match-players=0 : Rows in the match-player pivot (matches x players)}
        {--players-per-match=10 : Players in one generated match}
        {--chain-depth=90 : Length of the seeded referral chain}
        {--celebrity-count=5 : Accounts that attract a disproportionate share of follows}
        {--celebrity-followers=1200000 : Followers per celebrity when users=10000000}
        {--community-size=200 : Players drawn from per co-play community}
        {--graph=* : Datasets to generate: referrals, follows, co-play (default: all requested by the counts)}
        {--seed=1 : Deterministic generator seed}
        {--batch=2000 : Rows per bulk insert batch}
        {--chunk=100000 : Rows per durable chunk; progress prints every chunk}
        {--resume : Continue from the last row already written instead of starting over}
        {--truncate : Empty the target tables first}
        {--users-table=users : Host table with id and referred_by_id}
        {--follows-table=follows : Pivot table with follower_id and followee_id}
        {--match-players-table=match_players : Pivot table with match_id and user_id}';

    protected $description = 'Generate realistic large-scale referral, follow and co-play datasets';

    public function handle(): int
    {
        try {
            $options = $this->generationOptions();
        } catch (InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $datasets = $this->datasets();

        if ($datasets === null) {
            return self::FAILURE;
        }

        $generator = new NetworkDataGenerator(new BulkLoader(DB::connection(), $options->batch, $options->chunk));
        $started = hrtime(true);

        if ($options->resume) {
            $this->components->info('Resuming from the last written row in each target table.');
        }

        try {
            if (in_array('referrals', $datasets, true)) {
                $this->components->task('Generating referrals', function () use ($generator, $options): void {
                    $rows = $generator->generateReferrals($options, $this->progress('referral users'));
                    $this->components->twoColumnDetail('referrals', number_format($rows).' user rows');
                });
            }

            if (in_array('follows', $datasets, true)) {
                $this->components->task('Generating follows', function () use ($generator, $options): void {
                    $rows = $generator->generateFollows($options, $this->progress('follow edges'));
                    $this->components->twoColumnDetail('follows', number_format($rows).' edges');
                });
            }

            if (in_array('co-play', $datasets, true)) {
                $this->components->task('Generating co-play', function () use ($generator, $options): void {
                    $rows = $generator->generateCoPlay($options, $this->progress('match-player rows'));
                    $this->components->twoColumnDetail('co-play', number_format($rows).' match-player rows');
                });
            }
        } catch (InvalidArgumentException|RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $seconds = (hrtime(true) - $started) / 1_000_000_000;

        $this->components->info(sprintf('Generated in %.1fs.', $seconds));

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function datasets(): ?array
    {
        /** @var array<int, string> $requested */
        $requested = $this->option('graph');
        $requested = array_values(array_filter($requested, 'is_string'));

        if ($requested === []) {
            $requested = ['referrals', 'follows', 'co-play'];
        }

        $unknown = array_values(array_diff($requested, ['referrals', 'follows', 'co-play']));

        if ($unknown !== []) {
            $this->components->error('Unknown dataset(s): '.implode(', ', $unknown));

            return null;
        }

        return $requested;
    }

    /**
     * @return Closure(int): void
     */
    private function progress(string $label): Closure
    {
        $started = hrtime(true);

        return function (int $rows) use ($label, $started): void {
            $seconds = max(0.001, (hrtime(true) - $started) / 1_000_000_000);

            $this->output->write(sprintf(
                "\r  %s: %s (%s rows/s)",
                $label,
                number_format($rows),
                number_format((int) ($rows / $seconds)),
            ));
        };
    }

    private function generationOptions(): DataGenerationOptions
    {
        return new DataGenerationOptions(
            users: (int) $this->option('users'),
            followsPerUser: (int) $this->option('follows-per-user'),
            matchPlayers: (int) $this->option('match-players'),
            playersPerMatch: (int) $this->option('players-per-match'),
            chainDepth: (int) $this->option('chain-depth'),
            celebrityCount: (int) $this->option('celebrity-count'),
            celebrityFollowers: (int) $this->option('celebrity-followers'),
            communitySize: (int) $this->option('community-size'),
            seed: (int) $this->option('seed'),
            batch: (int) $this->option('batch'),
            chunk: (int) $this->option('chunk'),
            resume: (bool) $this->option('resume'),
            truncate: (bool) $this->option('truncate'),
            usersTable: (string) $this->option('users-table'),
            followsTable: (string) $this->option('follows-table'),
            matchPlayersTable: (string) $this->option('match-players-table'),
        );
    }
}
