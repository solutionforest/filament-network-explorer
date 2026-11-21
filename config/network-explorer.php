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
