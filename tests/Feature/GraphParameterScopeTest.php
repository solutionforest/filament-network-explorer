<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Facades\NetworkGraph;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\Explorers\PaymentExplorer;
use SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\User;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    foreach (['follows' => ['follower_id', 'followee_id'], 'payments' => ['payer_id', 'payee_id']] as $table => [$from, $to]) {
        Schema::create($table, function (Blueprint $blueprint) use ($from, $to): void {
            $blueprint->id();
            $blueprint->string($from);
            $blueprint->string($to);
            $blueprint->timestamps();
        });
    }

    DB::table('follows')->insert(['follower_id' => 'fan', 'followee_id' => 'star']);
    DB::table('payments')->insert(['payer_id' => 'secret-payer', 'payee_id' => 'secret-payee']);

    NetworkGraph::directed('follows')->pivot('follows', from: 'follower_id', to: 'followee_id')->direct();
    NetworkGraph::directed('payments')->pivot('payments', from: 'payer_id', to: 'payee_id')->direct();

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(new User);
});

it('does not serve a directed graph the panel does not show', function (): void {
    $this->getJson('/admin/network-explorer/follows/overview?graph=payments')->assertNotFound();
    $this->getJson('/admin/network-explorer/follows/people/secret-payer/ego?graph=payments')->assertNotFound();
});

it('serves a second directed graph the panel does show', function (): void {
    Filament::getPanel('admin')->getPlugin(NetworkExplorerPlugin::ID)->explorers([PaymentExplorer::class]);

    $this->getJson('/admin/network-explorer/follows/overview?graph=payments')->assertOk();
    $this->getJson('/admin/network-explorer/follows/people/secret-payer/ego?graph=payments')->assertOk();
});

it('still serves the configured follow graph without the parameter', function (): void {
    $this->getJson('/admin/network-explorer/follows/overview')->assertOk()->assertDontSee('secret-payer');
});

it('does not serve a shared graph the panel does not show', function (): void {
    Schema::create('match_players', function (Blueprint $table): void {
        $table->id();
        $table->string('user_id');
        $table->string('match_id');
    });
    Schema::create('device_users', function (Blueprint $table): void {
        $table->id();
        $table->string('user_id');
        $table->string('device_id');
    });

    NetworkGraph::shared('co-play')->pivot('match_players', node: 'user_id', via: 'match_id')->direct();
    NetworkGraph::shared('devices')->pivot('device_users', node: 'user_id', via: 'device_id')->direct();
    Filament::getPanel('admin')->getPlugin(NetworkExplorerPlugin::ID)->sharedExplorer();

    $this->getJson('/admin/network-explorer/shared/overview')->assertOk();
    $this->getJson('/admin/network-explorer/shared/overview?graph=devices')->assertNotFound();
    $this->getJson('/admin/network-explorer/shared/groups/any?graph=devices')->assertNotFound();
});
