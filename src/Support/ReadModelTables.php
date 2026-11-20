<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Support;

final readonly class ReadModelTables
{
    public function __construct(
        public string $deviceClusters = 'device_clusters',
        public string $deviceClusterMembers = 'device_cluster_members',
        public string $deviceLinks = 'device_links',
        public string $referralClosure = 'referral_closure',
        public string $referralStats = 'referral_stats',
    ) {}
}
