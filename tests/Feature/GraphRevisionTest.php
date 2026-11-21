<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use SolutionForest\FilamentNetworkExplorer\Database\Seeders\DemoGraphSeeder;
use SolutionForest\FilamentNetworkExplorer\Support\GraphRevision;

uses(RefreshDatabase::class);

it('caches the revision marker and invalidates it on bump', function (): void {
    app(DemoGraphSeeder::class)->run();

    $revision = app(GraphRevision::class);
    $first = $revision->forTables('entity_clusters');

    DB::table('entity_clusters')->delete();

    // Cached until the marker is bumped.
    expect($revision->forTables('entity_clusters'))->toBe($first);

    $revision->bump();

    expect($revision->forTables('entity_clusters'))->not->toBe($first);
});
