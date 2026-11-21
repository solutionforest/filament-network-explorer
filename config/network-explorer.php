<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Client view
    |--------------------------------------------------------------------------
    |
    | When enabled, the plugin registers the read-only client pages instead of
    | the full administrative pages. Client pages redact attribute identifiers
    | and entity fingerprints before they reach the browser.
    |
    */
    'client_view' => false,

    /*
    |--------------------------------------------------------------------------
    | Enabled views
    |--------------------------------------------------------------------------
    |
    | Toggle each explorer independently. This is useful when a panel only
    | needs one of the two visualisations.
    |
    */
    'views' => [
        'entity_map' => true,
        'referral_explorer' => true,
        'follow_explorer' => false,
        'shared_explorer' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Graphs
    |--------------------------------------------------------------------------
    |
    | Graphs registered in a service provider are addressed by name. The two
    | bundled names map to the existing pages: `referrals` (tree) and
    | `shared-attributes` (shared). A panel can restrict the list with
    | `->graphs([...])`.
    |
    */
    'graphs' => [
        'referrals',
        'shared-attributes',
    ],

    /*
    |--------------------------------------------------------------------------
    | Referral explorer graph
    |--------------------------------------------------------------------------
    |
    | The graph the referral explorer reads. The bundled default is `referrals`
    | (the imported read model). Registering your own `tree` graph with a model
    | replaces it by name; register under another name and point this at it.
    |
    */
    'referral_graph' => 'referrals',

    /*
    |--------------------------------------------------------------------------
    | Following explorer graph
    |--------------------------------------------------------------------------
    |
    | The `directed` graph the following explorer reads. Register a directed
    | graph with `NetworkGraph::directed(...)->pivot(...)` under this name and
    | add it to a panel's graph list to show the page:
    |
    |   NetworkExplorerPlugin::make()->graphs(['follows'])
    |
    */
    'follow_graph' => 'follows',

    /*
    |--------------------------------------------------------------------------
    | Shared (co-play) explorer graph
    |--------------------------------------------------------------------------
    |
    | The `shared` graph the co-play explorer reads. Register a pivot-backed
    | shared graph under this name and add it to a panel's graph list:
    |
    |   NetworkGraph::shared('co-play')
    |       ->pivot('match_players', node: 'user_id', via: 'match_id')
    |       ->minShared(3);
    |
    |   NetworkExplorerPlugin::make()->graphs(['co-play'])
    |
    */
    'shared_graph' => 'co-play',

    /*
    |--------------------------------------------------------------------------
    | Read model tables
    |--------------------------------------------------------------------------
    |
    | The plugin ships optional read-model migrations. Rename the tables here
    | if they clash with an existing schema, then republish/rerun migrations.
    |
    */
    'tables' => [
        'entity_clusters' => 'entity_clusters',
        'entity_cluster_members' => 'entity_cluster_members',
        'entity_links' => 'entity_links',
        'entity_attribute_links' => 'entity_attribute_links',
        'referral_closure' => 'referral_closure',
        'referral_stats' => 'referral_stats',
        'graph_nodes' => 'network_graph_nodes',
        'graph_networks' => 'network_graph_networks',
        'graph_meta' => 'network_graph_meta',
        'graph_insights' => 'network_graph_insights',
        'graph_edges' => 'network_graph_edges',
        'graph_directed_nodes' => 'network_graph_directed_nodes',
        'graph_communities' => 'network_graph_communities',
        'graph_pairs' => 'network_graph_pairs',
        'graph_shared_nodes' => 'network_graph_shared_nodes',
        'graph_shared_groups' => 'network_graph_shared_groups',
    ],

    /*
    |--------------------------------------------------------------------------
    | Rebuild
    |--------------------------------------------------------------------------
    |
    | Model-bound tree graphs are rebuilt from the application's own table.
    | `chunk` controls the model scan size. Networks smaller than
    | `min_network_size` are not summarised (their nodes are still stored).
    | `incremental_limit` is the number of changed nodes above which an
    | incremental run falls back to a full rebuild (10 000 works on every
    | supported engine, including SQLite's bound-parameter limit). The optional closure table
    | is never required by these graphs.
    |
    */
    'rebuild' => [
        'chunk' => 1000,
        'min_network_size' => 2,
        'incremental_limit' => 10000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Referral insights
    |--------------------------------------------------------------------------
    |
    | Server-side insights are computed during a rebuild and cached next to the
    | read model. A referral burst is the largest number of signups one referrer
    | gained inside `burst_window_hours`; only referrers with at least
    | `burst_min_signups` are reported.
    |
    */
    'insights' => [
        'top' => 10,
        'burst_window_hours' => 24,
        'burst_min_signups' => 3,
    ],

    /*
    |--------------------------------------------------------------------------
    | Following insights
    |--------------------------------------------------------------------------
    |
    | A directed graph stores one row per edge. The ego network opens with
    | `ego.hops` levels and keeps at most `ego.fanout` followers and followees
    | per node; the overall payload is still capped by `max_nodes_per_view`.
    | `insights.growth_window_days` is the window for "fastest growing". An
    | account is "spam-like" when it follows at least `spam_min_following`
    | accounts and fewer than `spam_max_follow_back_rate` of them follow back.
    | A follow ring is a complete mutual group of 3 to `max_ring_size` members.
    |
    */
    'follow' => [
        'ego' => [
            'hops' => 2,
            'fanout' => 50,
            // Hard cap on the ego payload, independent of max_nodes_per_view:
            // a 2-hop celebrity network can otherwise reach thousands of nodes
            // and tens of chunked queries.
            'max_nodes' => 1000,
            // Hubs above this degree are shown but not expanded: selecting the
            // top neighbours of a celebrity must not rank a million edges at
            // request time.
            'expand_max_degree' => 10000,
        ],
        'insights' => [
            'growth_window_days' => 7,
            'spam_min_following' => 20,
            'spam_max_follow_back_rate' => 0.1,
            'max_ring_size' => 8,
        ],
        'community_members' => 6,
    ],

    /*
    |--------------------------------------------------------------------------
    | Shared graph
    |--------------------------------------------------------------------------
    |
    | Pair generation is bounded per shared thing: at most `max_group_size`
    | nodes are paired from one match/device, so the work per thing is at most
    | n(n-1)/2. Things larger than the cap are sampled in node-id order. The
    | pruned pair list keeps at most `group_edges` edges per opened group and
    | `group_members` member chips on the overview.
    |
    | Insights: a squad is 3 to `max_squad_size` players whose group has at
    | least `squad_min_density` of all possible pairs. A suspicious pair shares
    | at least `suspicious_min_shared` matches and both players have at most
    | `suspicious_max_partners` partners.
    |
    */
    'shared' => [
        'max_group_size' => 200,
        'group_members' => 12,
        'group_edges' => 400,
        'insights' => [
            'min_squad_size' => 3,
            'max_squad_size' => 8,
            'squad_min_density' => 0.5,
            'suspicious_min_shared' => 3,
            'suspicious_max_partners' => 3,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Graph thresholds
    |--------------------------------------------------------------------------
    |
    | A pair of entities is considered linked once they share at least
    | `shared_attribute_threshold` attributes. Severity bands are used by the
    | entity map to colour clusters.
    |
    */
    'shared_attribute_threshold' => 2,

    'severity' => [
        'critical' => 100,
        'warning' => 40,
    ],

    /*
    |--------------------------------------------------------------------------
    | Rendering limits
    |--------------------------------------------------------------------------
    |
    | Hard cap on the number of nodes returned for a single graph payload.
    | Larger views should be paginated or clustered further.
    |
    */
    'max_nodes_per_view' => 5000,

    /*
    |--------------------------------------------------------------------------
    | Direct-source mode
    |--------------------------------------------------------------------------
    |
    | A graph registered with `->direct()` is served from the host's own
    | models/tables instead of the `network_graph_*` read model. Nothing is
    | precomputed, so components (networks, communities, groups) are computed
    | on demand and the deep insights (downstream reach, bursts, overlap) are
    | bounded or omitted.
    |
    | `max_nodes` caps how many nodes a request reads to compute a component and
    | `max_edges` caps the edges or pivot rows it reads. A graph larger than
    | either cap serves an empty overview; the read-model mode exists to meet
    | the 10M-user budgets. Keep these low for shared hosting.
    |
    */
    'direct' => [
        'max_nodes' => 20000,
        'max_edges' => 100000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Caching
    |--------------------------------------------------------------------------
    |
    | Payloads are cached by dataset revision. `store` may be null to use the
    | application's default cache store. `ttl` is the payload TTL and
    | `revision_ttl` is how long COUNT/MAX revision markers are cached.
    |
    */
    'cache' => [
        'store' => null,
        'ttl' => 300,
        'revision_ttl' => 60,
        'prefix' => 'network-explorer',
    ],

    /*
    |--------------------------------------------------------------------------
    | Authorization
    |--------------------------------------------------------------------------
    |
    | Optional Gate ability checked by the HTTP data endpoints in addition to
    | panel authentication. Set to null to rely on panel authentication only.
    |
    */
    'authorization' => [
        'ability' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Client privacy
    |--------------------------------------------------------------------------
    |
    | Attribute ids and entity fingerprints are never exposed in client view.
    |
    */
    'client' => [
        'redact_identifiers' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Demo data
    |--------------------------------------------------------------------------
    |
    | Optional path to a JSON fixture consumed by the demo importer. When it is
    | null, the bundled seeder generates a small deterministic dataset.
    |
    */
    'demo' => [
        'dataset_path' => null,
    ],
];
