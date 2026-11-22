# Contributor guide

Short rules for working on the network graph library. Read the page that
matches your change before opening a pull request.

| Page | Read it when |
| --- | --- |
| [Reference](reference.md) | You need the full graph API, your own tables, or the endpoints. |
| [Extending](extending.md) | You change or add an explorer. |
| [Architecture](architecture.md) | You add a class or move code between layers. |
| [Graph kinds](graph-kinds.md) | You add a graph shape or a graph source. |
| [Direct mode](direct-mode.md) | You want graphs without the read-model tables, or a source that queries the host live. |
| [Naming](naming.md) | You are unsure what to call a class, method or column. |
| [PHPStan](phpstan.md) | The type checker complains, or you want to add a type. |
| [Testing](testing.md) | You add a test or a new package area. |
| [Performance](performance.md) | You touch a query, a payload or a rebuild. |
| [Scaling](scaling.md) | You change the generator, the benchmark harness or a budget. |

## The one rule

The graph core is a Laravel package, not a Filament page. Anything that reads,
stores, rebuilds or serialises a graph must work without Filament installed.
Filament is a thin layer that turns a payload into a page.

```text
src/Graph        definitions, builders and the manager
src/Contracts    extension points (source, cache, revision)
src/Data         typed, immutable payloads
src/Sources      read-model implementations
src/Support      small helpers and Laravel bindings
src/Events       graph lifecycle events
src/Jobs         queued work
src/Commands     artisan commands
src/Facades      the public NetworkGraph facade
src/Http/Payload JSON builders (no Filament)
src/Explorers    one class per explorer (UI wiring)
src/Pages        Filament pages (UI)
src/Widgets      Filament widgets (UI)
src/Http         panel routes and controller (UI wiring)
```
