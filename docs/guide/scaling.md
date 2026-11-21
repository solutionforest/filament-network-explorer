# Scaling

The package is meant to stay fast when the host data grows from thousands to
millions of users. This page explains how the dataset is generated, what the
harness measures, and which numbers count as "fast enough".

## Budgets

These are the floor, not a target to negotiate per release:

| Budget | Limit |
| --- | --- |
| Cached endpoint p95 | under 100 ms |
| Cold endpoint p95 (payload cache miss) | under 1 s |
| Database queries per request | at most 5 |
| Any payload, gzipped | at most 300 KB |
| Incremental rebuild after 1% changed rows | under 5 min |
| Full rebuild of every graph | under 1 h |

`benchmarks/RESULTS.md` is the committed record. Re-run the harness on the same
engine and dataset before claiming a change is faster; a laptop SQLite run and
a server PostgreSQL run are not comparable.

## Dataset shape

`network-graph:generate` writes three realistic shapes:

- **referrals** — a seeded chain of about 90 users for the deep case, then a
  popularity-skewed forest: a small hub pool owns most of the tree and most
  users refer nobody.
- **follows** — 50 outbound edges per user with a cubic popularity skew, plus a
  handful of celebrity accounts that attract about 1.2M followers each at 10M
  users.
- **co-play** — matches of ten players drawn from bounded communities, about
  100M match-player rows at 10M users, so repeat partners and squads exist
  without an n² blow-up.

Every row is produced from the requested index and a seeded generator, so the
same command gives the same shape on every machine.

## Generate

```bash
# 1M users, 50M follow edges, 10M match-player rows (a laptop run)
php benchmarks/generate.php --users=1000000 --follows-per-user=50 \
    --match-players=10000000 --chunk=100000

# resume after an interruption: it continues from the last written key
php benchmarks/generate.php --users=1000000 --follows-per-user=50 \
    --match-players=10000000 --resume
```

The command streams rows into the engine's native bulk path — `COPY FROM STDIN`
on PostgreSQL, `LOAD DATA LOCAL INFILE` on MySQL/MariaDB, batched inserts inside
a transaction on SQLite — and never uses Eloquent. `--chunk` is the number of
rows per durable commit; a crash loses at most one chunk. Progress is printed
every chunk, which keeps a long run observable in CI.

The host tables (`users` with `referred_by_id`, `follows`, `match_players`) are
owned by the application. `benchmarks/schema.php` creates a benchmark copy;
production apps create their own and point the graph definitions at them.

## Measure

```bash
php benchmarks/bench.php --users=1000000 --follows-per-user=50 \
    --match-players=10000000 --iterations=10
```

The harness boots the workbench panel so requests pass through the same
middleware as production. It records:

- full and incremental rebuild time and peak memory per graph;
- cold (cache flushed before every request) and cached p50/p95/p99 per endpoint;
- database queries per request;
- gzip payload size.

It writes `benchmarks/RESULTS.md` and `benchmarks/storage/last-run.json`.

The concurrent load test is `benchmarks/k6/load.js`; run it against
`vendor/bin/testbench serve` with a generated dataset:

```bash
BASE_URL=http://127.0.0.1:8000 NETWORK=<id> PERSON=<id> VUS=25 DURATION=3m \
    k6 run benchmarks/k6/load.js
```

## The 10M run

The full run does not belong on a laptop or the normal CI job. Dispatch
`.github/workflows/benchmark.yml` on the self-hosted runner; it takes the user
count (default `10000000`), generates, rebuilds, benchmarks and uploads
`RESULTS.md` as an artifact. The workflow is manual (`workflow_dispatch`) so a
multi-hour dataset load never blocks a pull request.

SQLite is the reference for the CI dataset because it needs no service
containers. MySQL 8 and PostgreSQL 15+ use the same code paths; set
`BENCH_DRIVER` and the `BENCH_DB_*` variables, and create the benchmark schema
in an empty database before the first run.

## What keeps it linear

- **Never walk the graph per request.** Depth, reach, degree and pair weights
  are rebuilt into the read model; a request reads aggregates.
- **Stream and chunk.** Edges, pairs and communities are processed with keyset
  pagination and committed every 100k rows. Nothing loads a full edge set into
  PHP.
- **Bound every payload.** The overview is a summary; detail views are capped
  by `max_nodes_per_view` and `follows.ego.max_nodes`, and report what was
  omitted.
- **Index the access paths the pages actually use.** The stress run added
  composite indexes for ego followers, referral paging by depth, leaf networks
  by size, and shared-group members by weight
  (`2026_11_21_000017_add_performance_indexes`).
- **Cache with a revision.** A cache hit performs no queries, because the
  revision marker is cached too and old payloads are unreachable after a bump.

If a budget is missed, fix the bottleneck in its own commit (index, chunking,
payload cap) and record the before/after in `RESULTS.md`. If a miss cannot be
fixed without a design change, open a follow-up issue and explain it in the
results table instead of quietly rounding it away.
