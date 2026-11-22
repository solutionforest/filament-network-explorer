# Naming

## Graphs

- A graph name is a short noun in `kebab-case`: `referrals`, `shared-attributes`,
  `co-play`.
- A graph name is a public identifier. It appears in the CLI, events and cache
  keys, so do not rename one without a migration note.
- A kind is one of `tree`, `directed`, `shared`, or a custom lowercase name.

## Classes

| Suffix | Use |
| --- | --- |
| `GraphDefinition` | Immutable description of one graph. |
| `GraphBuilder` | Fluent registration for one kind. |
| `GraphManager` | Registry and source resolver. |
| `GraphSource` | Read model and rebuild implementation. |
| `GraphCache`, `GraphRevision` | Storage contracts. |
| `GraphPayload`, `GraphScope` | Request and response values. |
| `GraphRebuilt` | Event fired after a rebuild. |
| `RebuildGraph` | Queued job. |

Use `final` for internals and `final readonly` for values. Classes a host is
meant to extend (plugin, explorers, pages, widgets, actions) stay open, as in
Filament. Use `Concerns\*` traits
only for shared, stateless plumbing.

## Methods

- Registration methods read like a sentence:
  `NetworkGraph::shared('co-play')->pivot(...)->minShared(2)`.
- A getter returns a value; an action returns a result:
  `revision()`, `rebuild()`, `forgetGraph()`.
- Boolean methods start with `is`, `has`, `should` or `supports`:
  `has()`, `supportsTags()`, `shouldRedactIdentifiers()`.
- Pivot methods always use the same argument names: `from`, `to`, `node`,
  `via`.

## Database

- Tables are plural: `referral_closure`, `entity_links`.
- Columns that hold a graph id are `*_id`; columns that hold a kind are
  `kind` or `type`.
- Never put a graph name into a column name. Add a `graph` column instead.
