# Performance

The package exists because a static JSON file does not scale. These rules keep
that promise.

## Never walk the graph per request

A request may read aggregates, never traverse edges. Depth, reach, degree and
pair weights are computed by a rebuild and stored in a read model.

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
