# Changelog

All notable changes to `filament-network-explorer` are documented here.

## 0.1.0 - 2026-11-20

### Added

- Filament v5 plugin scaffold on PHP 8.3 / Laravel 13 / Filament 5.7.
- `NetworkExplorerPlugin` with per-panel registration, client-view toggle, and
  fluent configuration.
- Service provider with config, views, migrations, commands, and safe default
  contract bindings.
- Source contracts: `DeviceGraphSource`, `ReferralGraphSource`, `GraphCache`.
- Typed data objects for devices, device clusters, referral networks, and graph
  payloads.
- Read-model migrations for `device_clusters`, `device_cluster_members`,
  `device_links`, `referral_closure`, and `referral_stats`.
- Demo seeder and `network-explorer:import-demo` command.
- Pest test suite (21 tests) and PHPStan level 10 with an empty baseline.
