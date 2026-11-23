<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Facades\NetworkGraph;
use SolutionForest\FilamentNetworkExplorer\Http\Payload\GraphPayloadFactory;
use SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\NamedPerson;

uses(RefreshDatabase::class);

it('shows id and name, and search matches the columns you list', function (): void {
    Schema::create('named_people', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });
    Schema::create('named_edges', function (Blueprint $table): void {
        $table->unsignedBigInteger('from_id');
        $table->unsignedBigInteger('to_id');
    });

    NamedPerson::query()->insert([
        ['id' => 1, 'name' => 'Ada', 'created_at' => now(), 'updated_at' => now()],
        ['id' => 2, 'name' => 'Grace', 'created_at' => now(), 'updated_at' => now()],
        ['id' => 3, 'name' => 'Lin', 'created_at' => now(), 'updated_at' => now()],
    ]);
    DB::table('named_edges')->insert(['from_id' => 1, 'to_id' => 2]);

    NetworkGraph::nodes(NamedPerson::class)
        ->label('{id} ({name})')
        ->search('name');

    NetworkGraph::directed('named-follows')
        ->pivot('named_edges', from: 'from_id', to: 'to_id')
        ->direct();

    $labeled = NetworkGraph::nodeCatalog()->apply([
        'mode' => 'admin',
        'follow' => ['communities' => [['id' => '1', 'members' => [['id' => '2']]]]],
    ]);

    expect($labeled['labels']['1'])->toBe('1 (Ada)')
        ->and($labeled['labels']['2'])->toBe('2 (Grace)')
        ->and(NetworkGraph::nodeCatalog()->apply(['results' => [['id' => '2']]]))->not->toHaveKey('labels');

    $found = app(GraphPayloadFactory::class)->nodeSearch('named-follows', 'Grace', false);
    $missing = app(GraphPayloadFactory::class)->nodeSearch('named-follows', 'Lin', false);

    expect($found->data['results'])->toHaveCount(1)
        ->and($found->data['results'][0]['label'])->toBe('2 (Grace)')
        ->and($found->data['results'][0]['id'])->toBe('2')
        ->and($missing->data['results'])->toBe([]);
});
