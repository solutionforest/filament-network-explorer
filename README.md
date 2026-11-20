# Filament Network Explorer

A reusable Filament v5 plugin that renders two fraud-investigation
visualisations backed by server-side aggregation instead of a static JSON blob:

- **Device · Account relationship map** — suspected multi-account clusters found
  through shared devices.
- **Referral network explorer** — who referred whom, with direct referral and
  downstream reach metrics.

The plugin is generic: it ships its own read-model tables and a data source for
them, so it works out of the box with the demo dataset, while the source
contracts let any host application plug in an existing schema. It is multi-panel
aware, ships a read-only client mode that redacts account identifiers and
fingerprints, and keeps every piece of state request scoped so it is safe under
Laravel Octane.

> **Status: milestone 3 — data endpoints and JS wiring.** The plugin skeleton,
> generic read-model sources, source contracts, config, migrations, demo seeder,
> HTTP data endpoints, `HasJsRenderer` widgets, and the Pest/PHPStan toolchain
> are in place. The three.js visualisations replace the placeholder renderer in
> milestone 4.

## Architecture

```mermaid
flowchart LR
    subgraph Panels
        Admin[Admin panel<br/>full view]
        Client[Client panel<br/>read-only, redacted]
    end

    Admin --> Plugin[NetworkExplorerPlugin<br/>per-panel instance]
    Client --> Plugin

    Plugin --> AdminPages[Admin pages]
    Plugin --> ClientPages[Client pages]

    AdminPages --> Contracts{{Source contracts}}
    ClientPages --> Contracts

    Contracts --> DeviceSource[DeviceGraphSource]
    Contracts --> ReferralSource[ReferralGraphSource]
    Contracts --> GraphCache[(GraphCache<br/>revision + ETag)]

    DeviceSource --> DeviceTables[(device_clusters<br/>device_cluster_members<br/>device_links)]
    ReferralSource --> ReferralTables[(referral_closure<br/>referral_stats)]

    Aggregate[Queued aggregation<br/>from host schema] --> DeviceTables
    Aggregate --> ReferralTables
```

## Request flow

```mermaid
sequenceDiagram
    autonumber
    participant Browser
    participant Page as Filament page
    participant Contracts as Source contracts
    participant Source as Read-model source
    participant DB as SQL read model
    participant Cache as GraphCache

    Browser->>Page: Open device map / referral explorer
    Page->>Contracts: clusters(scope) / networks(scope)
    Contracts->>Source: Default generic binding
    Source->>DB: Indexed read-model query
    DB-->>Source: Rows
    Source-->>Contracts: Typed DTOs
    Contracts-->>Page: Graph model
    Page->>Cache: Payload keyed by dataset revision
    Cache-->>Page: Hit (ETag) or miss
    Page-->>Browser: JSON + ETag<br/>client mode redacts identifiers
```

## Data refresh flow

```mermaid
flowchart LR
    Host[(Host fraud schema)] --> Jobs[Events / queued jobs]
    Jobs --> Clusters[(device_clusters<br/>device_cluster_members<br/>device_links)]
    Jobs --> Referrals[(referral_closure<br/>referral_stats)]
    Clusters --> DeviceSource[ReadModelDeviceGraphSource]
    Referrals --> ReferralSource[ReadModelReferralGraphSource]
    DeviceSource --> Explorer[Filament explorer]
    ReferralSource --> Explorer
```

The read model is refreshed outside the request cycle and served from indexed
tables. Requests never walk the referral graph or recompute device clusters.

## Requirements

- PHP 8.3+
- Laravel 13+
- Filament 5.7+

## Installation

The package lives in the private repository
`solutionforest/filament-network-explorer`. Add it as a VCS repository (or a
path repository while developing), then install it:

```bash
composer require solutionforest/filament-network-explorer
```

Publish the config file if you need to change defaults:

```bash
php artisan vendor:publish --tag=filament-network-explorer-config
```

The read-model migrations are loaded automatically. If you prefer to own them
in the host application, publish and review them first:

```bash
php artisan vendor:publish --tag=filament-network-explorer-migrations
```

## Generic use

The plugin has no dependency on a specific fraud schema.

1. **Zero integration** — install the package, run the migrations, and import
   data into the read-model tables. `ReadModelDeviceGraphSource` and
   `ReadModelReferralGraphSource` are bound by default, so the explorers work
   immediately.
2. **Existing schema** — implement `DeviceGraphSource` and/or
   `ReferralGraphSource` against your tables and rebind the contracts. The
   plugin only consumes typed DTOs, never table names.
3. **Renamed or shared tables** — point `config/network-explorer.php` at your
   table names and use the read-model sources as-is.

```php
use SolutionForest\FilamentNetworkExplorer\Contracts\DeviceGraphSource;

$this->app->bind(DeviceGraphSource::class, App\Graph\FitCityDeviceGraphSource::class);
```

## HTTP data endpoints

Each panel gets its own authenticated endpoints under
`/{panel-path}/network-explorer`:

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `overview` | Device clusters (devices + shared-account edges) and referral network summaries + leaderboards. |
| GET | `networks/{network}` | One referral network with nodes, depths, reach metrics, and directional edges. |
| GET | `devices/{device}/accounts` | Device detail plus the account list for the ring detail panel. |
| GET | `search?q=` | Server-side device, network, and user search. |

All endpoints:

- require the panel's authentication guard, plus the optional
  `authorization.ability` Gate check;
- return `application/json` with ETag and `Cache-Control: private`;
- answer `If-None-Match` with `304 Not Modified`;
- are cached by dataset revision through `GraphCache`;
- redact ids, fingerprints, and account ids on client panels;
- return `404` for unknown networks or devices.

Payloads are built for rendering, not for mirroring the database: edges carry
integer node indexes (`[from, to]` and `[from, to, weight]`), nodes and edges are
separate arrays, and zero/empty optional fields are omitted.

### Renderer wiring

The explorer pages embed a `HasJsRenderer` widget. The widget returns the
registered ES module through `getRendererConfiguration()` and passes only what
the frontend needs:

```php
[
    'kind' => 'device-map',
    'mode' => 'admin', // or client
    'redact_identifiers' => false,
    'thresholds' => [
        'shared_accounts' => 2,
        'critical' => 100,
        'warning' => 40,
    ],
    'endpoints' => [
        'overview' => '.../network-explorer/overview',
        'network' => '.../network-explorer/networks/__NETWORK__',
        'device_accounts' => '.../network-explorer/devices/__DEVICE__/accounts',
        'search' => '.../network-explorer/search',
    ],
]
```

The module is registered with `FilamentAsset` as `network-explorer`; run
`php artisan filament:assets` after installing or updating the package. The
milestone 3 module renders a data preview to prove the plumbing; milestone 4
replaces it with the three.js map and referral explorer.

## Registering the plugin

Register the plugin per panel. Each panel gets its own plugin instance, so
configuration never leaks between panels or requests.

### Admin panel (full view)

```php
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        ->id('admin')
        ->path('admin')
        ->plugin(
            NetworkExplorerPlugin::make()
                ->navigationGroup('Fraud')
                ->navigationSort(10)
        );
}
```

### Client panel (scoped, read-only view)

```php
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        ->id('client')
        ->path('client')
        ->plugin(
            NetworkExplorerPlugin::make()
                ->clientView()
                ->navigationGroup('Reports')
        );
}
```

In client mode the plugin registers the `Pages\Client\*` pages instead of the
administrative ones. Those pages refuse to render unless the current panel has
the plugin in client mode, and account ids / device fingerprints are redacted
from both the page payload and the contracts' DTOs.

## Fluent configuration

Every setter is instance-scoped; call them while building the panel:

| Method | Purpose |
| --- | --- |
| `clientView(bool $enabled = true)` | Register the scoped client pages. |
| `deviceMap(bool $enabled = true)` | Enable/disable the device map. |
| `referralExplorer(bool $enabled = true)` | Enable/disable the referral explorer. |
| `navigationGroup(string\|UnitEnum\|null $group)` | Navigation group for both pages. |
| `navigationIcon(string\|BackedEnum\|Htmlable\|null $icon)` | Navigation icon override. |
| `navigationSort(?int $sort)` | Navigation sort override. |
| `cacheTtl(int $seconds)` | Payload cache TTL. |
| `sharedAccountThreshold(int $threshold)` | Minimum shared accounts for a device link. |
| `maxNodesPerView(int $maxNodes)` | Hard node cap per graph payload. |

## Configuration file

`config/network-explorer.php` holds the package defaults:

- `client_view` and per-view toggles (`views.device_map`, `views.referral_explorer`)
- read-model table names (`tables.*`)
- graph thresholds (`shared_account_threshold`, `severity.*`)
- rendering cap (`max_nodes_per_view`)
- cache store / TTL / prefix (`cache.*`)
- client privacy switch (`client.redact_identifiers`)
- optional data-endpoint Gate ability (`authorization.ability`)
- optional demo dataset path (`demo.dataset_path`)

## Source contracts

The plugin never assumes a fraud schema. Integrate by binding these contracts in
a host service provider:

| Contract | Responsibility | Default binding |
| --- | --- | --- |
| `Contracts\DeviceGraphSource` | Clusters, devices, accounts, links, dataset revision. | `Sources\ReadModelDeviceGraphSource` |
| `Contracts\ReferralGraphSource` | Network summaries, nodes, edges, leaderboards, dataset revision. | `Sources\ReadModelReferralGraphSource` |
| `Contracts\GraphCache` | Revision-keyed payload caching. | `Support\CacheGraphCache` |

The read-model sources degrade gracefully: if the tables do not exist yet they
return empty graphs instead of throwing, so the plugin can boot before data is
imported. No-op `Support\NullDeviceGraphSource` and
`Support\NullReferralGraphSource` implementations remain available for hosts
that want to disable a view explicitly.

## Read-model tables

The optional migrations create a precomputed read model, intended to be
refreshed by queued jobs or events rather than computed per request:

- `device_clusters`
- `device_cluster_members`
- `device_links`
- `referral_closure`
- `referral_stats`

Rename them through `config/network-explorer.php` if they clash with an existing
schema.

## Demo data and the demo test case

```bash
php artisan network-explorer:import-demo
```

The bundled seeder writes a small deterministic dataset into the read-model
tables so tests and screenshots do not depend on production data. Custom JSON
importers are a milestone 2 deliverable; passing `--path` currently warns and
falls back to the bundled dataset.

The demo is verified end to end by the test suite:

```bash
composer pest -- --filter=Demo
```

- `tests/Feature/ReadModelTest.php` — migrations create every table, the seeder
  writes the expected row counts, and the importer command succeeds.
- `tests/Feature/DemoGraphSourceTest.php` — the generic read-model sources serve
  the seeded device cluster (devices, shared-account links, computed centre) and
  referral network (nodes, depths, direct/downstream reach, edges,
  leaderboards, pagination, search).
- `tests/Feature/ServiceProviderTest.php` — the generic sources are the default
  bindings and return empty graphs when the tables are absent.
- `tests/Feature/Http/GraphEndpointsTest.php` — overview, network, device-account,
  and search payloads; auth and optional Gate access; client redaction; 404s;
  ETag/304; renderer configuration; and page rendering through the JS widget.

## Octane and multi-panel guarantees

- Plugin configuration is instance state; there are no mutable static
  properties and nothing is stored on the container between requests.
- Pages resolve the plugin from the **current panel** at render time, so the
  same class serves both admin and client panels without cross-talk.
- `GraphCache` implementations are stateless services; `CacheGraphCache` only
  reads request-scoped dependencies and external cache storage.
- Read-model sources only read indexed tables; no recursive traversal happens
  during a request.
- Read model refresh is expected to run in queued jobs, never in the request.

## Development

```bash
composer install
composer test       # Pest + PHPStan level 10
composer pint       # code style
```

`phpstan.neon.dist` runs at level 10 with an empty baseline over `src` and
`database`. Pest 4's dynamic expectations API does not have a PHPStan extension
(only Pest 5 ships `pest-plugin-phpstan`), so tests are exercised by Pest rather
than static analysis.

## Roadmap

1. **Scaffold** — plugin, panels, contracts, config, read-model migrations, generic sources, demo seeder, Pest + PHPStan level 10.
2. SQL aggregation jobs and typed payload DTOs.
3. **Done** — `HasJsRenderer` widgets, HTTP data endpoints, ETag caching, server-side search, client-mode redaction.
4. three.js frontend: device map and referral explorer, orbit/zoom/hover/click/search, arrows, node detail, responsive layout, 2D fallback.
5. Octane and client-panel hardening.
6. Expanded Pest suite and PHPStan hardening.
7. README with screenshot, flow diagram, and video tutorial.
