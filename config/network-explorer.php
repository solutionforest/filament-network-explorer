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
