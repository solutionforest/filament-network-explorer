# Changelog

All notable changes to `filament-network-explorer` are documented here.

## Unreleased

## 0.1.0 - 2026-11-30

First release. A Filament v5 plugin that draws how users, devices and players are connected: an entity relationship map, a referral tree, a follow network and a shared-group graph, with quick look and a related-graph action.

Requires PHP 8.3+, Laravel 12 or 13, and Filament 5.7+.

### Added

- **Four explorers**, each as an admin page and a client page. Client panels replace raw ids with short labels such as `#c04e5f92`.
  - Relationship map: items that share details.
  - Referral explorer: who invited whom, as a radial tree.
  - Following explorer: who follows whom, communities, and one person's network.
  - Co-play explorer: who shares a group, and how often.
- **`NetworkGraph` registration.** `tree()`, `directed()` and `shared()` describe a graph once. `->graphs([...])` limits which graphs a panel shows. `php artisan network-graph:rebuild` (and `Jobs\RebuildGraph`) fills the summary tables; later runs only update what changed.
- **Direct mode.** `->direct()` serves a tree, directed or shared graph live from the host model, a pivot, or a SQL view, without the read model. `network-explorer.direct.max_nodes` and `direct.max_edges` cap the live scan; a larger dataset serves an empty overview.
- **More than one graph of a kind.** Follow and shared endpoints accept `?graph=` naming another graph of the same kind that an explorer of the same panel shows. Any other name answers 404.
- **Node names.** `NetworkGraph::nodes()` prints a label such as `26 (ada)` on graphs, quick look and the related-graph slide-over. When names are registered, the explorer search box matches the id plus every column passed to `search()`.
- **Self-referrals.** `selfKey()` marks a tree node without making it its own parent. `selfReasonKey()` supplies the text shown instead of "Yes".
- **Quick look.** `QuickLookAction`, `QuickLookWidget`, a Quick look page and `NetworkGraph::quickLook()`. A dialog with the node's numbers, nearest relationships and yearly activity, and an "Open full view" link.
- **Related graph.** `RelatedGraphAction` opens a node's graph in a slide-over (`->drawer()`, the default) or on the explorer page (`->page()`).
- **Activity in quick look.** `NetworkGraph::activity()` registers a stream, for example reward redemptions. One query per person.
- **Make it yours.** `Explorers\Explorer` adds or replaces an explorer. Plugin options accept Closures. Translations are publishable. Colours follow the panel.
- **The picture.** A WebGL viewer with a 2D fallback, zoom, keyboard controls and names on the main dots. The entity map draws the focused ring, including a ring of one, and only draws groups that have loaded.
- A workbench demo, screenshots and a tutorial video.

### Security

- A panel only receives data for the explorers it shows. `overview`, network and search endpoints do not return a kind the panel switched off.
- `?graph=` only names a graph an explorer of that panel shows.
- Quick look locks `graph` and `limit`. A client panel only accepts handles, not a guessed raw id. `authorization.ability` also guards `QuickLookAction`, `RelatedGraphAction` and `QuickLookWidget`.
- Payload cache keys include the redaction mode, so turning redaction on cannot serve a cached unredacted payload.
- A panel with Filament tenancy shows no graphs, quick looks, table actions or data until `->sharedAcrossTenants()`. The bundled tables have no tenant column.
- Search rejects non-string input, caps the length, is rate limited, and treats `%` and `_` literally.
- Responses send `private, no-cache` and honour weak and listed `If-None-Match` values.

After install, run `php artisan migrate` and `php artisan filament:assets`.
