<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use SolutionForest\FilamentNetworkExplorer\Database\Seeders\DemoGraphSeeder;
use SolutionForest\FilamentNetworkExplorer\Pages\ReferralNetworkExplorer;
use SolutionForest\FilamentNetworkExplorer\Support\ClientIdCodec;
use SolutionForest\FilamentNetworkExplorer\Support\Like;
use SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\User;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    app(DemoGraphSeeder::class)->run();

    $this->actingAs(new User);
});

it('issues deterministic, compact and tamper-proof client handles', function (): void {
    $codec = app(ClientIdCodec::class);
    $handle = $codec->handle('demo-network-1');

    expect($codec->handle('demo-network-1'))->toBe($handle)
        ->and($codec->handle('demo-network-2'))->not->toBe($handle)
        ->and(strlen($handle))->toBeLessThan(64)
        ->and($codec->resolve($handle))->toBe('demo-network-1');

    $tampered = substr($handle, 0, -2).(str_ends_with($handle, 'AA') ? 'BB' : 'AA');

    expect($codec->resolve($tampered))->toBeNull()
        ->and($codec->resolve('handle-not-base64!'))->toBeNull()
        ->and($codec->resolve('demo-network-1'))->toBeNull();
});

it('serves the same ETag for the same client payload twice', function (): void {
    $first = $this->getJson('/client/network-explorer/overview')->assertOk();
    $second = $this->getJson('/client/network-explorer/overview')->assertOk();

    expect($second->headers->get('ETag'))->toBe($first->headers->get('ETag'));
});

it('matches weak and listed ETags', function (): void {
    $etag = $this->getJson('/admin/network-explorer/overview')->headers->get('ETag');

    $this->withHeaders(['If-None-Match' => '"other", W/'.$etag])
        ->getJson('/admin/network-explorer/overview')
        ->assertStatus(304);
});

it('rejects non-string search queries and treats wildcards literally', function (): void {
    $this->getJson('/admin/network-explorer/search?q[]=x')->assertStatus(422);

    $this->getJson('/admin/network-explorer/search?q=%25')
        ->assertOk()
        ->assertJsonCount(0, 'results');

    $this->getJson('/admin/network-explorer/search?q='.str_repeat('a', 500))->assertOk();
});

it('escapes LIKE wildcards with a portable escape character', function (): void {
    expect(Like::contains('50%_off!'))->toBe('%50!%!_off!!%')
        ->and(Like::prefix('a_b'))->toBe('a!_b%');
});

it('does not serve endpoints for explorers the panel turned off', function (): void {
    config()->set('network-explorer.views.follow_explorer', false);
    config()->set('network-explorer.views.shared_explorer', false);

    $this->getJson('/admin/network-explorer/follows/overview')->assertNotFound();
    $this->getJson('/admin/network-explorer/shared/overview')->assertNotFound();
});

it('applies the authorization ability to explorer pages', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    expect(ReferralNetworkExplorer::canAccess())->toBeTrue();

    config()->set('network-explorer.authorization.ability', 'network-explorer.view');
    Gate::define('network-explorer.view', fn (User $user): bool => false);

    expect(ReferralNetworkExplorer::canAccess())->toBeFalse();
});
