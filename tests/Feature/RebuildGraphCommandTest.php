<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Queue;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;
use SolutionForest\FilamentNetworkExplorer\Jobs\RebuildGraph;

it('rebuilds every registered graph in the foreground', function (): void {
    $this->artisan('network-graph:rebuild', ['--sync' => true])
        ->assertSuccessful();
});

it('queues a rebuild job by default', function (): void {
    Queue::fake();

    $this->artisan('network-graph:rebuild', ['graphs' => ['referrals']])
        ->assertSuccessful();

    Queue::assertPushed(
        RebuildGraph::class,
        static fn (RebuildGraph $job): bool => $job->graph === 'referrals',
    );
});

it('fails for an unknown graph', function (): void {
    $this->artisan('network-graph:rebuild', ['graphs' => ['missing'], '--sync' => true])
        ->assertFailed();
});

it('runs a queued rebuild job', function (): void {
    $job = new RebuildGraph('referrals');
    $job->handle(app(GraphManager::class));

    expect(app(GraphManager::class)->revision('referrals'))->toHaveLength(32);
});
