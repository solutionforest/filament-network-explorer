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

Register graphs in a service provider's `boot()` method. The plugin picks them
up by name:

```php
NetworkExplorerPlugin::make()->graphs(['referrals', 'follows']);
```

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
