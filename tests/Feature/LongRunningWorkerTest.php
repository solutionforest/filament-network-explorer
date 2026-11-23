<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Facades\NetworkGraph;
use SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\NamedPerson;
use SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\ReferralMember;

uses(RefreshDatabase::class);

// Octane and queue workers keep the graph manager between requests and jobs,
// and flush scoped instances in between. This simulates the next request.
function nextRequest(): void
{
    app()->forgetScopedInstances();
}

it('shows a renamed person by the new name on the next request', function (): void {
    Schema::create('named_people', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('email')->nullable();
        $table->timestamps();
    });
    NamedPerson::query()->insert(['id' => 1, 'name' => 'Ada', 'created_at' => now(), 'updated_at' => now()]);
    NetworkGraph::nodes(NamedPerson::class)->label('{id} ({name})');

    expect(NetworkGraph::nodeCatalog()->label('1'))->toBe('1 (Ada)');

    NamedPerson::query()->whereKey(1)->update(['name' => 'Grace']);
    nextRequest();

    expect(NetworkGraph::nodeCatalog()->label('1'))->toBe('1 (Grace)');
});

it('serves a direct-mode tree live on the next request', function (): void {
    Schema::create('referral_members', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('referred_by_id')->nullable();
        $table->timestamps();
    });
    DB::table('referral_members')->insert([['id' => 1, 'referred_by_id' => null], ['id' => 2, 'referred_by_id' => 1]]);
    NetworkGraph::tree('referrals')->model(ReferralMember::class)->parentKey('referred_by_id')->direct();

    $size = fn (): int => array_sum(array_map(fn ($network): int => $network->size, NetworkGraph::referralSource()->networks(new GraphScope)));

    expect($size())->toBe(2);

    DB::table('referral_members')->insert(['id' => 3, 'referred_by_id' => 1]);
    nextRequest();

    expect($size())->toBe(3);
});
