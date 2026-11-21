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
        public string $graphNodes = 'network_graph_nodes',
        public string $graphNetworks = 'network_graph_networks',
        public string $graphMeta = 'network_graph_meta',
        public string $graphInsights = 'network_graph_insights',
        public string $graphEdges = 'network_graph_edges',
        public string $graphDirectedNodes = 'network_graph_directed_nodes',
        public string $graphCommunities = 'network_graph_communities',
        public string $graphPairs = 'network_graph_pairs',
        public string $graphSharedNodes = 'network_graph_shared_nodes',
        public string $graphSharedGroups = 'network_graph_shared_groups',
    ) {}
}
