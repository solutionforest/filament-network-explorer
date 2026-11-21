<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Commands;

use Illuminate\Console\Command;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;
use SolutionForest\FilamentNetworkExplorer\Jobs\RebuildGraph;

final class RebuildGraphCommand extends Command
{
    protected $signature = 'network-graph:rebuild
        {graphs?* : Graph names to rebuild (default: every registered graph)}
        {--sync : Run the rebuild in the foreground instead of queueing it}
        {--full : Recompute every network instead of only the changed ones}';

    protected $description = 'Rebuild one or more registered network graphs';

    public function handle(GraphManager $manager): int
    {
        /** @var array<int, string> $requested */
        $requested = $this->argument('graphs');
        $names = array_values(array_filter($requested, 'is_string'));

        if ($names === []) {
            $names = $manager->names();
        }

        $unknown = array_values(array_filter($names, static fn (string $name): bool => ! $manager->has($name)));

        if ($unknown !== []) {
            $this->components->error('Unknown graph(s): '.implode(', ', $unknown));

            return self::FAILURE;
        }

        foreach ($names as $name) {
            $full = (bool) $this->option('full');

            if ($this->option('sync')) {
                $result = $manager->rebuild($name, $full);

                $this->components->twoColumnDetail(
                    $name,
                    sprintf('rebuilt · revision %s · %.1f ms', substr($result->revision, 0, 12), $result->durationMs),
                );

                continue;
            }

            RebuildGraph::dispatch($name, $full);

            $this->components->twoColumnDetail($name, 'queued');
        }

        return self::SUCCESS;
    }
}
