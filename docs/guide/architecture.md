# Architecture

## Layers

| Layer | Namespace | May depend on Filament? |
| --- | --- | --- |
| Definitions | `Graph` | No |
| Contracts | `Contracts` | No |
| Payloads | `Data` | No |
| Sources | `Sources` | No |
| Helpers | `Support` | No |
| Events, jobs, commands | `Events`, `Jobs`, `Commands` | No |
| JSON | `Http\Payload` | No |
| Facade | `Facades` | No |
| Explorers | `Explorers` | Yes |
| Pages, widgets, actions, routes | `Pages`, `Widgets`, `Actions`, `Http\Controllers` | Yes |

The arch tests in `tests/Unit/ArchTest.php` fail if a core namespace imports
`Filament`.

## Request flow

```text
page (Filament)
  -> endpoint (Http\Controllers\GraphController)
     -> GraphScope (panel + tenant + limits)
     -> GraphPayloadFactory
        -> EntityGraphSource / ReferralGraphSource (model tree or imported read model)
        -> one builder per explorer (EntityMap, Referral, Follow, Shared, Search)
        -> cached GraphInsights (one read-model row)
        -> GraphCache (keyed by panel, tenant, graph and revision)
     -> JSON
```

## Registration flow

```php
use SolutionForest\FilamentNetworkExplorer\Facades\NetworkGraph;

NetworkGraph::tree('referrals')
    ->model(User::class)
    ->parentKey('referred_by_id');
```

1. The builder creates a `GraphDefinition` and registers it with
   `GraphManager` on every setter.
2. `GraphManager` resolves a `GraphSource` for the definition: an explicit
   source, a source factory for the kind, the model-tree source when a `tree`
   graph names a model and parent key, or the bundled read-model adapter.
3. `GraphManager::rebuild()` asks the source to rebuild, bumps the graph
   revision, clears that graph's cache, and fires `GraphRebuilt`.

## Long-running workers

Octane and queue workers keep singletons between requests and jobs. The graph
manager is one, and so are the sources and the node catalog it holds.

- Never memoise data in a property of a long-lived object. Use
  `Support\RequestMemo`, which is scoped: it starts empty for every request
  and every job.
- Never resolve the config repository once and keep it. Resolve it on each
  call, as `NetworkExplorerConfig` does.
- `tests/Feature/LongRunningWorkerTest.php` simulates the next request with
  `app()->forgetScopedInstances()`. Add a case there for any new memo.

## Cache

`GraphCache` receives a `GraphCacheKey`. The key contains the panel, the
tenant, the graph name, the variant (for example `overview` or `network:42`)
and the dataset revision. A rebuild makes the old key unreachable; stores that
support tags also get one tag per graph so their memory can be reclaimed.

`GraphRevision` keeps one marker per graph and a global marker. A global
`bump()` (used by importers) invalidates every table-based revision; a scoped
`bump('referrals')` only invalidates that graph.
