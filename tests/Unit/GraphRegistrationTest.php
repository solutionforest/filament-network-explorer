<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphRevision;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphSource;
use SolutionForest\FilamentNetworkExplorer\Events\GraphRebuilt;
use SolutionForest\FilamentNetworkExplorer\Facades\NetworkGraph;
use SolutionForest\FilamentNetworkExplorer\Graph\CustomGraphBuilder;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphDefinition;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphKind;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;
use SolutionForest\FilamentNetworkExplorer\Graph\SharedGraphBuilder;
use SolutionForest\FilamentNetworkExplorer\Graph\TreeGraphBuilder;
use SolutionForest\FilamentNetworkExplorer\Sources\NullGraphSource;
use SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\User;

it('registers a tree graph through the fluent api', function (): void {
    $builder = NetworkGraph::tree('invites')
        ->model(User::class)
        ->parentKey('referred_by_id');

    $definition = app(GraphManager::class)->get('invites');

    expect($builder)->toBeInstanceOf(TreeGraphBuilder::class)
        ->and($definition->name)->toBe('invites')
        ->and($definition->kind)->toBe(GraphKind::Tree)
        ->and($definition->model)->toBe(User::class)
        ->and($definition->parentKey)->toBe('referred_by_id')
        ->and($builder->definition())->toBe($definition);
});

it('registers a directed graph from a pivot table', function (): void {
    $definition = NetworkGraph::directed('follows')
        ->pivot('follows', from: 'follower_id', to: 'followee_id')
        ->definition();

    expect($definition)->toBeInstanceOf(GraphDefinition::class)
        ->and($definition->kind)->toBe(GraphKind::Directed)
        ->and($definition->pivotTable)->toBe('follows')
        ->and($definition->pivotFrom)->toBe('follower_id')
        ->and($definition->pivotTo)->toBe('followee_id');
});

it('registers a shared graph with a minimum shared count', function (): void {
    $builder = NetworkGraph::shared('co-play');
    $definition = $builder
        ->pivot('match_players', node: 'user_id', via: 'match_id')
        ->minShared(3)
        ->occurredKey('created_at')
        ->windowDays(30)
        ->overlapGraph('shared-devices')
        ->definition();

    expect($builder)->toBeInstanceOf(SharedGraphBuilder::class)
        ->and($definition->kind)->toBe(GraphKind::Shared)
        ->and($definition->pivotTable)->toBe('match_players')
        ->and($definition->nodeKey)->toBe('user_id')
        ->and($definition->viaKey)->toBe('match_id')
        ->and($definition->minShared)->toBe(3)
        ->and($definition->stringOption('occurred_key'))->toBe('created_at')
        ->and($definition->option('window_days'))->toBe(30)
        ->and($definition->stringOption('overlap_graph'))->toBe('shared-devices');
});

it('rejects invalid graph definitions', function (): void {
    expect(fn () => NetworkGraph::tree('')->parentKey('referred_by_id'))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => NetworkGraph::directed('bad')->pivot('t', from: 'a', to: 'a'))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => NetworkGraph::shared('bad')->minShared(0))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => NetworkGraph::shared('bad')->windowDays(0))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => NetworkGraph::shared('bad')->overlapGraph(''))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => NetworkGraph::tree('bad')->model('not-a-class'))
        ->toThrow(InvalidArgumentException::class);
});

it('registers the bundled graphs on the public API', function (): void {
    $referrals = app(GraphManager::class)->get('referrals');
    $shared = app(GraphManager::class)->get('shared-attributes');

    expect($referrals->kind)->toBe(GraphKind::Tree)
        ->and($referrals->stringOption('read_model'))->toBe('referral')
        ->and($shared->kind)->toBe(GraphKind::Shared)
        ->and($shared->stringOption('read_model'))->toBe('entity')
        ->and(app(GraphManager::class)->names())->toContain('referrals', 'shared-attributes');
});

it('lets an application add a custom graph kind', function (): void {
    NetworkGraph::extend('timeline', function (GraphDefinition $definition): GraphSource {
        expect($definition->kindName())->toBe('timeline');

        return new NullGraphSource(app(GraphRevision::class));
    });

    $builder = NetworkGraph::define('timeline', 'history');

    expect($builder)->toBeInstanceOf(CustomGraphBuilder::class)
        ->and(NetworkGraph::get('history')->kindName())->toBe('timeline')
        ->and(NetworkGraph::source('history'))->toBeInstanceOf(GraphSource::class);
});

it('exposes a single manager through the facade', function (): void {
    NetworkGraph::tree('facade-tree')->parentKey('parent_id');

    expect(app(GraphManager::class)->get('facade-tree')->name)->toBe('facade-tree');
});

it('rebuilds a graph, bumps its revision and fires an event', function (): void {
    Event::fake([GraphRebuilt::class]);

    $manager = app(GraphManager::class);
    $before = $manager->revision('referrals');

    $result = $manager->rebuild('referrals');

    expect($result->graph)->toBe('referrals')
        ->and($result->revision)->not->toBe($before)
        ->and($manager->revision('referrals'))->toBe($result->revision);

    Event::assertDispatched(
        GraphRebuilt::class,
        static fn (GraphRebuilt $event): bool => $event->graph === 'referrals' && $event->kind === 'tree',
    );
});

it('does not rebuild a graph that is not registered', function (): void {
    expect(fn () => app(GraphManager::class)->rebuild('missing'))
        ->toThrow(InvalidArgumentException::class);
});
