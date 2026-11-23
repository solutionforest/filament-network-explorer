# Changelog

All notable changes to `filament-network-explorer` are documented here.

## Unreleased

### Added

- Laravel 12 is supported alongside Laravel 13.
- Direct mode reads SQL views, so a graph can point at a filtered view of a host table.
- The follow and shared endpoints accept `?graph=` naming another graph of the same kind that an explorer of the same panel shows, so one panel can show more than one follow or shared graph. Any other graph answers 404.
- The entity map draws the focused ring, including a ring of one.
- A tree graph can mark self-referrals with `selfKey()` without making a node its own parent. `selfReasonKey()` supplies the text shown instead of "Yes".
- `NetworkGraph::nodes()` prints a label such as `26 (ada)` on graphs, quick look and the related-graph slide-over, and each explorer search box matches the id plus every column passed to `search()`.

## 0.14.0 - 2026-11-23

### Security

- A panel with Filament tenancy shows no graphs, quick looks, table actions or
  data until it calls `->sharedAcrossTenants()`. Before, every tenant saw the
  same graph, because the bundled tables have no tenant column.

### Upgrade notes

- Tenant panels: add `->sharedAcrossTenants()` if every tenant should keep
  seeing the shared graph. Panels without tenancy are unchanged.

## 0.13.0 - 2026-11-22

### Changed

- Frontend rewritten as one module per explorer on a shared shell, exported as
  `createExplorer` for custom explorers.
- The picture fits the screen at every rotation, with the legend above it, zoom
  buttons, keyboard controls and names on the main dots.
- Referral networks are a radial tree, so branches no longer cross.
- The entity map only draws groups that have loaded.
- Client panels show one short label per person (`#c04e5f92`) on every screen,
  instead of long handles.
- Quick look: "Open full view" is in the dialog footer, and wide tables scroll.
- Styles are a Filament CSS asset and follow the panel's colours.
- All browser wording is translatable.

### Fixed

- Search can open an entity whose group is not drawn yet.
- Failed requests show "Try again" instead of a dead end.
- The slide-over no longer focuses the id box; the 2D fallback matches the 3D
  layout; a still picture no longer re-renders every frame.

### Upgrade notes

- Run `php artisan filament:assets`: there is a new CSS asset.
- Client payloads have a `labels` map. The shape is otherwise unchanged.
- Republish customised quick look views.

## 0.12.0 - 2026-11-22

### Added

- `Explorers\Explorer`: change or add an explorer with one class. See
  `docs/guide/extending.md`.
- Plugin options accept Closures. `configureUsing()`, `get()` and `current()`.
- Publishable translations for pages, actions and dialogs.

### Changed

- The four explorers share one page, widget and view base. Class names, URLs
  and JSON payloads are unchanged.
- `GraphPayloadFactory` delegates to one builder per explorer.

### Upgrade notes

- Removed the internal `AuthorizesNetworkExplorerAccess` and
  `InteractsWithNetworkExplorerPlugin` traits. Use `ExplorerPage` and
  `NetworkExplorerPlugin::current()`.
- The four page views are now `pages/explorer.blade.php`. Republish them if
  you customised them.
- `NetworkExplorerPlugin::make()` takes no arguments.

## 0.11.1 - 2026-11-22

### Security

- A panel only receives data for the explorers it shows. `overview`,
  `networks/{id}` and `search` used to return referral or entity data for
  explorers the panel had switched off.
- `QuickLookWidget`: `graph` and `limit` are locked, and a client panel only
  accepts handles. A browser could switch the widget to any registered graph
  or look up a guessed raw id.
- `authorization.ability` now also guards `QuickLookAction`,
  `RelatedGraphAction` and `QuickLookWidget`.
- Payload cache keys include the redaction mode, so turning redaction on cannot
  serve a cached unredacted payload.

### Fixed

- `config/network-explorer.php` is now merged and publishable. It never loaded,
  so `vendor:publish --tag=filament-network-explorer-config` published nothing.
- Quick look and related graph work on the imported referral graph.
- Long-running workers notice tables created after their first request, and
  configuration is read from the current Octane sandbox.
- The test suite passes on Filament 5.12.

### Upgrade notes

- Package config defaults now really apply. They match the previous in-code
  fallbacks, so behaviour only changes if you relied on the broken switches.
- `NetworkExplorerConfig` no longer takes a container in its constructor.
- An entity-map-only panel can no longer fetch referral networks.

## 0.11.0 - 2026-11-22

### Added

- Direct-source mode: `->direct()` on a `tree`, `directed` or `shared` graph
  serves it live from the host's model or pivot table, without the
  `network_graph_*` read model or a rebuild. `DirectTreeGraphSource`,
  `DirectDirectedGraphSource` and `DirectSharedGraphSource` implement the
  existing `GraphSource` / `ReferralGraphSource` / `FollowGraphSource` /
  `SharedGraphSource` contracts.
- `Contracts\GraphQuickLookSource`: direct sources answer a node's quick look
  and the explorer focus id live, so `QuickLookAction` and `RelatedGraphAction`
  keep working. The quick-look node picker still reads the read model.
- `network-explorer.direct.max_nodes` and `direct.max_edges` cap the live
  scans; a larger dataset serves an empty overview instead of loading it.
- `docs/guide/direct-mode.md` documents what stays live, what is omitted and
  when to use the read model instead.

## 0.10.0 - 2026-11-21

### Added

- `Actions\RelatedGraphAction`: a table row action that opens a node's graph
  in a slide-over (`->drawer()`, the default) or on the explorer page
  (`->page()`). Works for `tree`, `directed` and `shared` graphs, resolves
  tree/group focus ids, keeps client handles, and hides itself when the panel
  does not show that explorer.
- A workbench **Follow people** demo resource with both presentations.
- `QuickLookService::focusId()` for the node-to-focus-id lookup, shared with
  the quick look "Open full view" link.

## 0.9.0 - 2026-11-21

### Removed

- The **Activity insights** page, `ActivityTrendWidget`, the
  `activityInsights()` plugin option, `NetworkGraph::activityReport()`,
  `NetworkGraph::hasActivity()` and the activity `quantity()` option. A
  person's yearly activity stays in the quick look dialog.
- The PostgreSQL `COPY` and MySQL `LOAD DATA LOCAL INFILE` bulk loaders. The
  data generator uses multi-row inserts on every engine.

### Changed

- A quick look's yearly activity is one query per person, not one per year.
- The explorers no longer show the "admin · full identifiers · thresholds"
  line; client panels show "Client view · identifiers are hidden" instead.
- Card names stay on one line, the card list has more room, and every explorer
  says "Back to overview".
- The README is shorter, with badges and a captioned tutorial video
  (`docs/tutorial.mp4`). The detailed reference moved to
  `docs/guide/reference.md`.

### Fixed

- CI failed on PHP 8.3 because the bulk loader used the PHP 8.4-only
  `Pdo\Pgsql` class. CI now tests PHP 8.3 and 8.4 and checks that the committed
  bundle is up to date.

## 0.8.0 - 2026-11-21

### Added

- Quick look: `QuickLookAction` (a dialog for table rows and pages),
  `QuickLookWidget`, a **Quick look** page and `NetworkGraph::quickLook()`.
  It shows a node's key numbers, nearest relationships and yearly activity,
  with an "Open full view" link that deep-links the explorer via `?focus=`.
- Activity insights: `NetworkGraph::activity()` registers an activity stream
  (for example reward redemptions). Adds `NetworkGraph::activityReport()`,
  the `ActivityTrendWidget` stacked yearly chart, and an **Activity insights**
  page with a per-person lookup.
- `(graph, depth)` index for the tree count roll-up.

### Fixed

- Tree rebuild: referral cycles could loop the level walk up to its 100k
  guard and leave nodes without a network. The walk now visits each node once,
  and every cycle member is seeded.
- Incremental tree rebuilds now reset the networks they touch, remove deleted
  rows, keep counts and flags of untouched networks, and read the watermark
  before scanning. Rebuilds of one graph no longer run at the same time.
- Client mode: raw root ids no longer leak in the overview insights. Handles
  are now short, deterministic and tamper-proof, so ETags stay stable.
- Tenancy: endpoints are tenant routes and answer 404 without a tenant.
- Endpoints answer 404 for explorers the panel switched off, and the permission
  setting now applies to the pages too.
- Search: rejects non-string input, caps the length, is rate limited, and
  treats `%` and `_` literally on every database.
- Ego endpoint no longer fails with numeric ids at two or more hops; hops are
  capped at 4.
- ETags match weak and listed `If-None-Match` values; responses send
  `private, no-cache`.
- Explorer: stale requests are cancelled, hidden canvases stop rendering, fog
  scales with graph size, the tooltip clears with the scene, the WebGL context
  is released, and very large networks no longer overflow the call stack.

## 0.7.0 - 2026-11-21

### Added

- Following explorer for `directed` graphs built from a pivot table
  (`NetworkGraph::directed('follows')->pivot(...)->occurredKey(...)`), as an
  admin page and a client page.
- Batch directed read model: one row per edge with a mutual flag, per-person
  in-degree / out-degree / mutual degree, and connected communities. Stored in
  `network_graph_edges`, `network_graph_directed_nodes` and
  `network_graph_communities`.
- Following insights: most followed, fastest growing, accounts that follow many
  with few follow-backs, and complete mutual follow rings.
- Bounded k-hop ego network endpoint with per-node fan-out sampling and explicit
  "+N more" counts, so a person with a million followers still returns a small
  payload. Arrows point from follower to followee and mutual edges are
  highlighted.
- Workbench follow dataset, new admin and client screenshots, README section and
  Pest coverage for the following insights and ego bounds.

## 0.6.0 - 2026-11-21

### Added

- Public graph library API: `NetworkGraph` facade over `GraphManager`, with
  fluent `tree()`, `directed()` and `shared()` builders. Graphs are registered
  once by name and can be restricted per panel with `->graphs([...])`.
- `Contracts\GraphSource`, `Contracts\GraphRevision` and an updated
  `Contracts\GraphCache`. Cache keys now carry the panel, tenant, graph and
  revision; stores that support tags get one tag per graph.
- `network-graph:rebuild` command, `Jobs\RebuildGraph` queued job and
  `Events\GraphRebuilt` event. A rebuild bumps the graph revision, clears its
  cache and can run in the foreground with `--sync`.
- `docs/guide/` with architecture, graph kinds, naming, PHPStan, testing and
  performance rules, plus arch tests that keep the core Filament-free.

### Changed

- The JSON payload layer no longer imports Filament; the panel controller builds
  the scope and passes it in.
- Revision markers are tracked per graph, with a global marker for importers.

## 0.5.1 - 2026-11-21

### Fixed

- The 3D viewer now draws a scene the first time it opens. Before this, a
  referral network stayed black until "Reset view" was clicked.

### Changed

- README rewritten in plain language, with "how it works" flow charts, new
  screenshots and an inline GIF walkthrough.
- The demo app seeds a larger showcase dataset (36 groups, 12 referral
  networks). Tests still use the small `DemoGraphSeeder`.
- `npm run docs:capture` records orbit, zoom, search and the detail panel. It
  writes an MP4 plus a GIF preview instead of a WebM.

## 0.5.0 - 2026-11-21

### Changed

- Cache keys are scoped by panel id and Filament tenant id; `GraphScope` carries
  the tenant id for tenant-aware source implementations. Built-in read-model
  sources document that they need a tenant column/filter for real isolation.
- `overview` now returns cluster summaries only. New `clusters/{cluster}`
  endpoint; the entity map loads rings in batches with a "Load more rings"
  action instead of embedding the full dataset.
- Referral node paging happens in SQL; leaderboards use SQL ordering/limit;
  network edges are filtered to the loaded node set so truncation stays
  connected.
- `GraphRevision` caches COUNT/MAX revisions per table set with a bump hook for
  writers, `updated_at` is indexed, and revisions no longer scan every table on
  every request.
- Added the indexed `entity_attribute_links` read-model table; shared-entity
  flags are resolved only for the requested network's nodes.
- User search reports the matching descendant instead of its ancestor.
- Documented the substring-LIKE search limitation and the recommended search
  index path.

## 0.4.1 - 2026-11-21

### Fixed

- Linux case-sensitive autoload: added the explicit
  `...\Database\Seeders\` → `database/seeders/` PSR-4 mapping.
- Client-mode privacy: overview leaderboards are redacted; display ids use a
  keyed HMAC (not plain `sha256`); client search no longer probes raw ids,
  fingerprints, attributes, or network/root ids.
- Client entity detail: entity ids are encrypted handles resolved by the
  controller; raw ids are rejected in client mode, so node/search detail works
  end to end.
- `NetworkExplorerConfig` resolves the config repository lazily so Octane
  request-scoped config changes are observed.
- `Cache-Control` max-age uses the per-panel `->cacheTtl()` instead of the global
  config value.

Tenant scoping and the overview/aggregation rework remain for the next round.

## 0.4.0 - 2026-11-21

### Changed (breaking)

- Renamed the device/account vocabulary to entity/attribute throughout the
  package, since the map is not device-specific:
  - `DeviceGraphSource` → `EntityGraphSource`, `DeviceCluster`/`DeviceNode`/`DeviceLink` → `Entity*`.
  - Read-model tables `device_clusters`/`device_cluster_members`/`device_links` → `entity_*`.
  - Config keys `views.device_map`, `tables.device_*`, `shared_account_threshold` → entity/attribute equivalents.
  - Pages and widgets `DeviceRelationshipMap*` → `EntityRelationshipMap*`.
  - Endpoint `entities/{entity}/attributes`; payload `entity_map`, `entities`, `attributes`, `attribute_count`, `shared_attribute_count`.
  - Referral payload `on_entity` / `ent` and `on_entity_count`.
  - Frontend kind `entity-map`; rebuilt `resources/dist/network-explorer.js`.
- Updated tests, demo app, README, and regenerated the screenshots/walkthrough.
- No backward-compatibility shims (unreleased).

## 0.3.0 - 2026-11-21

### Added

- Orchestra Workbench demo app (`testbench.yaml`, `workbench/`) with an admin
  panel, a client panel, a seeded demo analyst, and demo graph data.
- Playwright capture script (`docs/capture.mjs`) producing README screenshots
  for both explorers in admin and client modes plus a walkthrough video.
- README screenshots, demo instructions, and walkthrough link.

### Changed

- Demo seeder is idempotent (upserts clusters/stats and replaces members,
  links, and closure rows) so the workbench build can be re-run safely.
- Client-mode referral summaries keep the network id so the client explorer can
  fetch a network by id; user roots and node ids stay redacted.

## 0.2.2 - 2026-11-21

### Added

- `.github/workflows/ci.yml` for the self-hosted runner: PHP 8.3 + Node 22,
  Composer install, Pint, PHPStan, Pest, `npm ci`, and frontend unit tests.
- The runner labels come from the `CI_RUNNER_LABELS` repository variable (JSON),
  defaulting to `["self-hosted","Linux"]`, so the private action/reusable
  workflow can be swapped in one place.
- Committed `package-lock.json` for reproducible `npm ci`.

## 0.2.1 - 2026-11-21

### Fixed

- `ReadModelReferralGraphSource` now populates per-node `selfReferral` from
  self-referral closure rows and `onSharedDevice` from referral user ids that
  appear on devices linked by `device_links`.
- Self-referral rows are excluded from graph edges and direct/downstream
  leaderboards.
- The demo seeder now emits both flags so the frontend colours appear with the
  default source; device demo accounts use referral ids to exercise device
  overlap.
- `referral_closure` uniqueness now includes `network_id` and `depth`, allowing
  a self-referral edge to coexist with the depth-0 closure row.

## 0.2.0 - 2026-11-21

### Added

- Panel-scoped HTTP data endpoints: overview, network by id, device ring
  accounts, and server-side search.
- ETag / `304 Not Modified` handling, revision-keyed caching, and an optional
  Gate ability for endpoint authorization.
- `/overview` payload with device clusters (indices for shared-account edges)
  and referral summaries/leaderboards; network payloads with integer edge
  indexes and omitted zero fields.
- `GraphSearch` contract and `ReadModelGraphSearch` generic implementation.
- `HasJsRenderer` widgets for both explorers with `getRendererConfiguration()`
  passing endpoint URLs, thresholds, mode, and the redaction flag.
- Placeholder JS renderer registered through `FilamentAsset` (three.js lands in
  milestone 4).
- HTTP feature tests covering auth, optional Gate access, client redaction,
  404s, ETag/304, renderer configuration, and page rendering.

## 0.1.0 - 2026-11-20

### Added

- Filament v5 plugin scaffold on PHP 8.3 / Laravel 13 / Filament 5.7.
- `NetworkExplorerPlugin` with per-panel registration, client-view toggle, and
  fluent configuration.
- Service provider with config, views, migrations, commands, and safe default
  contract bindings.
- Source contracts: `DeviceGraphSource`, `ReferralGraphSource`, `GraphCache`.
- Generic default sources (`ReadModelDeviceGraphSource`,
  `ReadModelReferralGraphSource`) that serve the shipped read-model tables and
  degrade to empty graphs when the tables are absent.
- Typed data objects for devices, device clusters, referral networks, and graph
  payloads.
- Read-model migrations for `device_clusters`, `device_cluster_members`,
  `device_links`, `referral_closure`, and `referral_stats`.
- Demo seeder and `network-explorer:import-demo` command, plus end-to-end demo
  source tests covering the seeded device and referral graphs.
- README architecture, request-flow, and data-refresh diagrams.
- Pest test suite (25 tests) and PHPStan level 10 with an empty baseline.
