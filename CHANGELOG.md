# Changelog

All notable changes to `filament-network-explorer` are documented here.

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
