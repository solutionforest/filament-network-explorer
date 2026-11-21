# Performance

The package exists because a static JSON file does not scale. These rules keep
that promise.

## Never walk the graph per request

A request may read aggregates, never traverse edges. Depth, reach, degree and
pair weights are computed by a rebuild and stored in a read model.

## Build model trees without recursion

- Expand the tree one level at a time with a temporary frontier table. This
  works on MySQL 8, PostgreSQL 15+ and SQLite and avoids
  `cte_max_recursion_depth`.
- Roll direct and downstream counts up from the deepest level, which only
  touches indexed subsets.
- Store per-node aggregates. Do not build a closure table: it grows with
  depth times nodes.
- Keep a watermark per graph so an incremental rebuild only recomputes the
  networks touched since the previous run.

## Directed graphs

- Store one row per edge and aggregate in/out/mutual degree in SQL.
- Find communities with a union-find fed by chunked edge reads. Do not load the
  edge set into PHP.
- Compute follow rings on the mutual-only subgraph, which is much smaller.
- Serve ego networks level by level: two indexed queries per frontier level with
  a per-node fan-out window, never a full traversal.
- Always cap the ego payload and report what was omitted.

## Shared graphs

- Pair generation is quadratic per shared thing: cap it with
  `shared.max_group_size` (default 200) and document the cap for your data.
  A 100-player match is 4,950 pairs; a 10,000-player event must not explode.
- Stream the pivot ordered by `(via, node)` and aggregate raw pairs in a
  temporary table, then `GROUP BY` them into weights. Never hold the pair list
  in PHP.
- Prune below `minShared` before counting partners or building groups.
- Compute connected groups with the same chunked union-find used by directed
  graphs.
- Cap members and pairs in a group payload (`shared.group_members`,
  `shared.group_edges`).

## Aggregate in SQL

- Use `GROUP BY ... ORDER BY ... LIMIT` for leaderboards.
- Page in SQL with `LIMIT`/`OFFSET`; never load a full set and `array_slice`.
- Filter by the requested graph or network before joining, not after.
- Chunk large `whereIn` lists (the package uses 400 ids).

## Keep payloads bounded

- The overview returns summaries, not full graphs.
- A detail endpoint is capped by `max_nodes_per_view`.
- Truncate nodes and edges to the same subgraph so the picture stays connected.
- Omit zero and empty fields in JSON.

## Insights

- Compute insights during the rebuild, store them in the read model and read
  one row at request time.
- Use aggregate SQL for leaderboards, rates and signup timing.
- Use a window function for referral bursts; streaming millions of rows into
  PHP defeats the point of the read model.

## Cache

- A cache hit must not query the tables. The revision marker is cached too.
- Include the panel and tenant in the key so panels never share a payload.
- Use tags only when the store supports them; always make old keys unreachable
  by bumping the revision.
- Never cache an unbounded payload.

## Rebuild

- Rebuild in chunks and in a queued job (`Jobs\RebuildGraph`).
- Measure time and memory in tests or benchmarks, not in production logs.
- A rebuild must be safe to run twice.

## Budgets

The stress-test sub-issue owns the numeric budgets. Until it lands, treat these
as the design targets in code review:

- cached endpoint p95 under 100 ms;
- at most 5 queries per request;
- any payload under 300 KB gzipped.
