<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;

/**
 * Queued rebuild of a single registered graph.
 */
final class RebuildGraph implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(
        public readonly string $graph,
        public readonly bool $full = false,
    ) {}

    public int $uniqueFor = 3600;

    public function uniqueId(): string
    {
        return $this->graph;
    }

    public function handle(GraphManager $manager): void
    {
        $manager->rebuild($this->graph, $this->full);
    }
}
