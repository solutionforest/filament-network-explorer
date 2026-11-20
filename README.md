# Filament Network Explorer

A reusable Filament v5 plugin that renders two fraud-investigation
visualisations backed by server-side aggregation instead of a static JSON blob:

- **Device · Account relationship map** — suspected multi-account clusters found
  through shared devices.
- **Referral network explorer** — who referred whom, with direct referral and
  downstream reach metrics.

The plugin is multi-panel aware, ships a read-only client mode that redacts
account identifiers and fingerprints, and keeps every piece of state request
scoped so it is safe under Laravel Octane.

> **Status: milestone 1 — scaffold.** The plugin skeleton, panel registration,
> source contracts, config, read-model migrations, demo seeder, and the
> Pest/PHPStan toolchain are in place. The SQL aggregation, typed endpoint DTOs,
> `HasJsRenderer` widgets, and the three.js frontend land in later milestones.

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
- optional demo dataset path (`demo.dataset_path`)

## Source contracts

The plugin never assumes a fraud schema. Integrate by binding these contracts in
a host service provider:

| Contract | Responsibility |
| --- | --- |
| `Contracts\DeviceGraphSource` | Clusters, devices, accounts, links, dataset revision. |
| `Contracts\ReferralGraphSource` | Network summaries, nodes, edges, leaderboards, dataset revision. |
| `Contracts\GraphCache` | Revision-keyed payload caching. |

Safe defaults are bound out of the box (`NullDeviceGraphSource`,
`NullReferralGraphSource`, `CacheGraphCache`) so the plugin boots before an
application supplies its own implementations.

```php
use SolutionForest\FilamentNetworkExplorer\Contracts\DeviceGraphSource;

$this->app->bind(DeviceGraphSource::class, App\Graph\FitCityDeviceGraphSource::class);
```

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

## Demo data

```bash
php artisan network-explorer:import-demo
```

The bundled seeder writes a small deterministic dataset into the read-model
tables so tests and screenshots do not depend on production data. Custom JSON
importers are a milestone 2 deliverable; passing `--path` currently warns and
falls back to the bundled dataset.

## Octane and multi-panel guarantees

- Plugin configuration is instance state; there are no mutable static
  properties and nothing is stored on the container between requests.
- Pages resolve the plugin from the **current panel** at render time, so the
  same class serves both admin and client panels without cross-talk.
- `GraphCache` implementations are stateless services; `CacheGraphCache` only
  reads request-scoped dependencies and external cache storage.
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

1. **Scaffold** — plugin, panels, contracts, config, read-model migrations, demo seeder, Pest + PHPStan level 10.
2. SQL aggregation and typed payload DTOs.
3. `HasJsRenderer` pages/widgets and HTTP endpoints.
4. three.js frontend: device map and referral explorer, orbit/zoom/hover/click/search, arrows, node detail, responsive layout, 2D fallback.
5. Octane and client-panel hardening.
6. Expanded Pest suite and PHPStan hardening.
7. README with screenshot, flow diagram, and video tutorial.
