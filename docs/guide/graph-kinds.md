# Graph kinds

A graph kind describes the shape of the relationship. The package ships three.

| Kind | Shape | Example |
| --- | --- | --- |
| `tree` | At most one parent per node. | Who invited whom. |
| `directed` | Many-to-many with a direction; cycles are allowed. | Who follows whom. |
| `shared` | Nodes are linked by what they share, weighted by how much. | Devices sharing accounts. |

## Register a graph

```php
NetworkGraph::tree('referrals')
    ->model(User::class)
    ->parentKey('referred_by_id');

NetworkGraph::directed('follows')
    ->pivot('follows', from: 'follower_id', to: 'followee_id');

NetworkGraph::shared('co-play')
    ->pivot('match_players', node: 'user_id', via: 'match_id')
    ->minShared(2);
```

A `tree` graph with a model and parent key resolves to the bundled
`Sources\ModelTreeGraphSource` without registering a source. The rebuild reads
the model table, expands the tree one level at a time in SQL and stores
per-node aggregates. Point the explorer at it with
`network-explorer.referral_graph`.

Register graphs in a service provider's `boot()` method. The plugin picks them
up by name:

```php
NetworkExplorerPlugin::make()->graphs(['referrals', 'follows']);
```

## Model-bound tree graphs

```php
NetworkGraph::tree('referrals')
    ->model(User::class)
    ->parentKey('referred_by_id')
    ->signupKey('created_at');
```

`network-graph:rebuild referrals` reads the table in chunks and writes:

- `network_graph_nodes`: one row per node with root, depth, direct count,
  downstream count, network id, self-referral, cycle and shared-detail flags;
- `network_graph_networks`: one row per network at or above
  `rebuild.min_network_size`;
- `network_graph_meta`: the watermark used by the next incremental run;
- `network_graph_insights`: cached overview insights.

Depth and membership are propagated level by level (a temporary frontier
table), never with a recursive CTE. Downstream counts are rolled up bottom up.
A submission whose parent is missing becomes a root; a self-parent is flagged
as a self-referral; nodes whose parent chain loops are grouped into a cycle
network and flagged. A closure table is not required.

Incremental runs recompute only the networks that contain changed rows. The
watermark is the model's `updated_at` (and numeric key when available); a model
without either rebuilds fully every time. Deletes are not visible through
either signal, so run `--full` after deleting rows.

## Directed graphs

```php
NetworkGraph::directed('follows')
    ->pivot('follows', from: 'follower_id', to: 'followee_id')
    ->occurredKey('created_at');
```

`network-graph:rebuild follows` streams the pivot in chunks and writes:

- `network_graph_edges`: one row per edge, with a `mutual` flag and the edge
  time;
- `network_graph_directed_nodes`: in-degree, out-degree, mutual count and the
  community id per person;
- `network_graph_communities`: one row per connected community (the connected
  components of the undirected projection);
- `network_graph_insights` (key `follows`): most followed, fastest growing,
  spam-like accounts and complete mutual rings.

A directed source implements `Contracts\FollowGraphSource`, which adds
`communities()`, `ego()` and `insights()`. The ego endpoint expands one level at
a time, keeps at most `follow.ego.fanout` neighbours per node and caps the whole
payload with `max_nodes_per_view`. Never send the whole directed graph.

## Add a source

1. Implement `Contracts\GraphSource`.
2. Return a cheap `revision()` value. It must change when the data changes.
3. Rebuild the read model in `rebuild()`. Chunk the work and keep memory flat.
4. Bind it per graph with `registerSource()`, or per kind with `extend()`:

```php
NetworkGraph::extend('tree', fn (GraphDefinition $graph) => new MyTreeSource($graph));

NetworkGraph::registerSource('referrals', new MyReferralSource());
```

The per-graph source wins over the kind factory. An unbound graph uses
`Sources\NullGraphSource`, which returns an empty marker instead of failing.

## Add a new kind

A custom kind is a string plus a builder and a source.

1. Pick a lowercase name, for example `timeline`.
2. Register the definition with `NetworkGraph::define('timeline', 'history')`.
3. Add options with the builder's `option()` method.
4. Bind a source with `NetworkGraph::extend('timeline', ...)`.
5. Add an arch test if the kind introduces a new core namespace.
6. Document the shape and its rebuild rules in this file.

The bundled kinds are enums (`Graph\GraphKind`). A custom kind is deliberately
just a string so the package never needs a new release for an application
shape.
