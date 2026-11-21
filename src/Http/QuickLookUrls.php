<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Http;

use Filament\Pages\Page;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphKind;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\Pages;
use SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLook;
use SolutionForest\FilamentNetworkExplorer\Support\ClientIdCodec;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;

/**
 * "Open full view" links from a quick look into the matching explorer page,
 * deep-linked with `?focus=` to the node's network, ego view or group.
 */
final class QuickLookUrls
{
    public function __construct(
        private readonly NetworkExplorerConfig $config,
        private readonly ClientIdCodec $codec,
    ) {}

    public function fullView(QuickLook $look, NetworkExplorerPlugin $plugin): ?string
    {
        $client = $plugin->isClientView();

        [$page, $focus] = match ($look->kind) {
            GraphKind::Tree->value => [
                $plugin->hasReferralExplorer() && $look->graph === $this->config->referralGraph()
                    ? ($client ? Pages\Client\ReferralNetworkExplorer::class : Pages\ReferralNetworkExplorer::class)
                    : null,
                $look->groupId,
            ],
            GraphKind::Directed->value => [
                $plugin->hasFollowExplorer() && $look->graph === $this->config->followGraph()
                    ? ($client ? Pages\Client\FollowingNetworkExplorer::class : Pages\FollowingNetworkExplorer::class)
                    : null,
                $look->nodeId,
            ],
            GraphKind::Shared->value => [
                $plugin->hasSharedExplorer() && $look->graph === $this->config->sharedGraph()
                    ? ($client ? Pages\Client\SharedNetworkExplorer::class : Pages\SharedNetworkExplorer::class)
                    : null,
                $look->groupId,
            ],
            default => [null, null],
        };

        if ($page === null || $focus === null) {
            return null;
        }

        return $this->url($page, $plugin->shouldRedactIdentifiers() ? $this->codec->handle($focus) : $focus);
    }

    /**
     * @param  class-string<Page>  $page
     */
    private function url(string $page, string $focus): string
    {
        return $page::getUrl(['focus' => $focus]);
    }
}
