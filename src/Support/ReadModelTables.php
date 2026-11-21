<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Support;

final readonly class ReadModelTables
{
    public function __construct(
        public string $entityClusters = 'entity_clusters',
        public string $entityClusterMembers = 'entity_cluster_members',
        public string $entityLinks = 'entity_links',
        public string $entityAttributeLinks = 'entity_attribute_links',
        public string $referralClosure = 'referral_closure',
        public string $referralStats = 'referral_stats',
    ) {}
}
