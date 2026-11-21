<?php

declare(strict_types=1);

namespace Workbench\App\Providers;

use Illuminate\Support\ServiceProvider;
use SolutionForest\FilamentNetworkExplorer\Facades\NetworkGraph;

/**
 * Registers the demo graphs and the reward redemption activity.
 */
final class GraphRegistrationProvider extends ServiceProvider
{
    public function boot(): void
    {
        NetworkGraph::directed('follows')
            ->pivot('follows', from: 'follower_id', to: 'followee_id')
            ->occurredKey('created_at');

        NetworkGraph::shared('co-play')
            ->pivot('match_players', node: 'user_id', via: 'match_id')
            ->minShared(2)
            ->occurredKey('created_at')
            ->overlapGraph('shared-devices');

        NetworkGraph::shared('shared-devices')
            ->pivot('user_devices', node: 'user_id', via: 'device_id')
            ->minShared(1);

        NetworkGraph::activity('reward-redemptions')
            ->label('Reward redemptions')
            ->table('reward_redemptions')
            ->actor('user_id')
            ->item('reward_id')
            ->occurredAt('redeemed_at')
            ->quantity('quantity')
            ->labels('rewards')
            ->showOn('co-play');
    }
}
