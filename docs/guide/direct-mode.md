# Direct-source mode

Direct mode serves a graph **without building the `network_graph_*` read
model**. The bundled sources read the host's own Eloquent model or pivot table
on each request instead. It is the lighter option for small and medium
datasets.

```php
NetworkGraph::tree('referrals')
    ->model(User::class)
    ->parentKey('referred_by_id')
    ->direct();

NetworkGraph::directed('follows')
    ->pivot('follows', from: 'follower_id', to: 'followee_id')
    ->direct();

NetworkGraph::shared('co-play')
    ->pivot('match_players', node: 'user_id', via: 'match_id')
    ->minShared(2)
    ->direct();
```

Names are a separate registration. `{id}` is the model key, and it is always
searchable. Extra columns match anywhere in the value. Client panels keep
their short handles and do not search those columns.

```php
NetworkGraph::nodes(User::class)
    ->label('{id} ({username})')
    ->search('username');
```

Nothing else changes: point `network-explorer.referral_graph`,
`follow_graph` or `shared_graph` at the graph and add it to the panel's graph
list. There is no migration to run for it and `network-graph:rebuild` is a
no-op for a direct graph.

The `GraphSource` / `SharedGraphSource` contracts stay the seam. Direct mode is
a bundled implementation of those contracts, not a new contract and not a
breaking change to read-model mode.

## What stays live

These are indexed lookups or bounded scans, so they are served directly:

| Kind | Live |
| --- | --- |
| `tree` | connected networks, roots, depth, direct counts, downstream reach, parent/child edges, direct referral leaderboard |
| `directed` | connected communities, in/out degree, mutual counts, a bounded k-hop ego network |
| `shared` | weighted pairs, connected groups, members, partner and repeat-partner counts, `known()` overlap lookup |

The quick-look dialog and the related-graph action also work: direct sources
implement `Contracts\GraphQuickLookSource`, so a row's numbers, nearest
relationships and the explorer focus id are answered from the host table. The
quick-look page's node picker still reads the read-model tables, so it stays
empty in direct mode; open a node from a host resource row instead.

Network ids and group ids are canonical in direct mode: the smallest node id in
the connected component. In read-model mode a network id is the stored root id.
Both modes are internally consistent; do not mix ids between them.

## What is bounded or omitted

These are the values the read model exists to precompute. Direct mode either
computes them on demand inside a hard cap or leaves them empty:

| Value | Direct mode |
| --- | --- |
| tree downstream reach | computed on demand for the opened network, inside `direct.max_nodes` |
| tree leaderboards | direct counts live; downstream leaderboard omitted |
| tree insights | omitted (no burst, timing or shared-entity analysis) |
| directed communities | computed on demand, inside `direct.max_edges` |
| directed insights | omitted (no most-followed, fastest-growing, spam or rings) |
| ego network | bounded; a hub keeps `follow.ego.fanout` neighbours and reports `+N more` |
| shared groups | computed on demand, inside `direct.max_edges` |
| shared insights | omitted (no squads, suspicious pairs, solo accounts or device overlap) |

## Caps

```php
// config/network-explorer.php
'direct' => [
    'max_nodes' => 20000,   // tree nodes read to derive a component
    'max_edges' => 100000,  // edges or pivot rows read per request
],
```

When the host table is larger than the cap, the overview returns an empty list
instead of loading the table. That is deliberate: direct mode is not a
scale-out mode. The dataset stays bounded by these caps, and the read-model
mode is what meets the 10M-user budgets (cached p95 < 100 ms, ≤ 5 queries,
cold p95 < 1 s).

## Revision and caching

A direct graph's revision is computed from the host table on every request:
row count plus the maximum of the columns that define the graph. Inserts and
deletes are visible immediately. An update that leaves both the row count and
those column maximums unchanged can stay cached until the payload TTL. Call
`GraphRevision::bump($graph)` after a bulk write that rewrites existing rows if
that matters.

Payloads are still cached by the same `GraphCache` and ETag flow as read-model
mode.

## When to use it

Use direct mode when:

- the dataset is small or medium and a full scan of the component is cheap;
- you want the explorer without new tables or a rebuild command;
- you only need the relationship shape and the cheap counts, not the
  precomputed fraud insights.

Use the default read-model mode when you need the 10M-user performance budgets,
the deep insights, or a stable id space shared with the summary tables.

## Tests

`tests/Feature/DirectSourceModeTest.php` covers all three kinds, the caps, the
live revision, and the omitted insights.
