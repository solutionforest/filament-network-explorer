# Filament Network Explorer

A Filament plugin that shows **how things in your data are connected**, as an
interactive 3D picture.

It gives you four pages:

- **Relationship map**: groups of *items* that share the same *details*. For
  example, phones that share user accounts, orders that share an address, or
  customers that share a payment card. The more two items share, the stronger
  the line between them.
- **Referral explorer**: *who invited whom*. Each person points to the people
  they brought in, so you can see big referral trees, the top referrers, and
  suspicious patterns such as people who referred themselves.
- **Following explorer**: *who follows whom*. It starts with a community
  overview, then opens a bounded two-hop network around one person. Arrows
  point from follower to followee, and mutual follows are highlighted.
- **Co-play explorer**: *who plays with whom*. Players are linked by the
  matches they played together, weighted by how often. It shows regular squads,
  pairs that are always together, accounts that only ever play with one other
  account, and players who also share a device.

You can use it for fraud checks, abuse reviews, community analysis, or any
data that has "shared" or "invited by" links.

## See it in action

![Walkthrough: relationship map, search, detail panel, referral explorer, client view](docs/network-explorer-walkthrough.gif)

[Download the full walkthrough video (MP4, about 40 seconds)](docs/network-explorer-walkthrough.mp4)

| Relationship map | Click or search to see details |
| --- | --- |
| ![Relationship map with groups of linked items](docs/screenshots/entity-map-admin.png) | ![Detail panel for one item and the details it shares](docs/screenshots/entity-detail-admin.png) |

| Referral networks | One referral network |
| --- | --- |
| ![List of referral networks](docs/screenshots/referral-overview-admin.png) | ![Referral tree: arrows point from inviter to invitee](docs/screenshots/referral-graph-admin.png) |

| Following insights | One person's ego network |
| --- | --- |
| ![Following overview: communities, most followed, fastest growing, spam-like accounts and follow rings](docs/screenshots/follow-overview-admin.png) | ![Two-hop ego network with arrows from follower to followee and green mutual edges](docs/screenshots/follow-ego-admin.png) |

| Co-play groups and insights | One co-play group |
| --- | --- |
| ![Co-play overview: regular squads, always-together pairs, single-partner accounts and shared-device overlap](docs/screenshots/shared-overview-admin.png) | ![One co-play group with dot size by matches played and line strength by matches together](docs/screenshots/shared-group-admin.png) |

| Client view: relationship map | Client view: referral network | Client view: following insights | Client view: co-play group |
| --- | --- | --- | --- |
| ![Client view of the relationship map with ids hidden](docs/screenshots/entity-map-client.png) | ![Client view of a referral network with ids hidden](docs/screenshots/referral-graph-client.png) | ![Client view of the following overview with ids hidden](docs/screenshots/follow-overview-client.png) | ![Client view of a co-play group with ids hidden](docs/screenshots/shared-group-client.png) |

**How to read the pictures**

- Each **dot** is one item (or one person in the referral explorer). Bigger dots
  share more details, or brought in more people.
- **Red** and **amber** dots are items above the "critical" and "warning"
  limits you configure.
- In the referral explorer, **purple** is the person who started the tree,
  **red** marks a self-referral, and **blue** marks a person who also appears in
  the relationship map.
- In the following explorer, **purple** is the person at the centre, **green**
  means mutual follows, and **red** means the person follows many accounts that
  do not follow back. Green lines are mutual; grey arrows point from follower
  to followee.
- In the co-play explorer, **dot size** is the number of matches a player
  played, **green** marks players who keep meeting the same partners, **red**
  marks accounts that only ever play with one other account, and **line
  strength** is how many matches the pair played together.
- Drag to rotate, scroll or pinch to zoom, hover for a quick summary, and click
  for full details.

## How it works

```mermaid
flowchart LR
    A[(Your app's data)] -->|scheduled job or import| B[(Summary tables)]
    B --> C[Plugin reads only<br/>what the page needs]
    C --> D{Who is looking?}
    D -->|Admin panel| E[Full details]
    D -->|Client panel| F[Ids hidden]
    E --> G[Browser draws the<br/>3D picture]
    F --> G
```

1. **Prepare the data once.** A job (or the demo importer) turns your raw data
   into a few small summary tables: groups, items, links, and referral trees.
   The heavy work happens here, not when someone opens a page.
2. **Load only what's needed.** The page first asks for a short list of groups
   or networks. It loads the full detail of a group or network only when you
   open it. Answers are cached and reused until the data changes.
3. **Show the right amount.** Admins see everything. Client panels see the same
   picture with ids, fingerprints and shared details hidden.
4. **Draw it in the browser.** A built-in 3D viewer draws the picture. If the
   browser can't do 3D, it falls back to a flat 2D view with the same data.

### What happens when you open a page

```mermaid
sequenceDiagram
    participant You as Browser
    participant Page as Filament page
    participant Data as Plugin data endpoint
    participant Cache
    participant DB as Summary tables

    You->>Page: Open the relationship map, referral or following explorer
    Page-->>You: Page with the 3D viewer
    You->>Data: Ask for the overview (short list)
    Data->>Cache: Already have this answer?
    alt Cached
        Cache-->>Data: Yes, reuse it
    else Not cached
        Data->>DB: Read the summary rows
        DB-->>Data: Rows
        Data->>Cache: Keep it for next time
    end
    Data-->>You: Overview (ids hidden on client panels)
    You->>Data: Open one group, network or person
    Data-->>You: Only that group, network or a bounded ego network
```

## Why it's faster than a static file

The original demos put the whole dataset into one big JSON file. This plugin
does not:

- **Small first load**: the overview is a short list, and the details arrive
  only when you open something.
- **Prepared in advance**: counts such as "how many people did this person bring
  in" are stored ahead of time, so nothing is recalculated on each visit.
- **Cached**: answers are reused until the data changes. Browsers also get a
  "nothing changed" reply instead of downloading the same data again.
- **Light drawing**: all dots are drawn in one go and all lines in one go,
  so big graphs stay smooth.

## Features

- Four ready-made pages: relationship map, referral explorer, following
  explorer and co-play explorer.
- **Quick look**: a dialog, a widget and a page that show one person's nearest
  relationships and numbers, with a link to the full picture.
- **Activity insights**: count any activity per year, for example how many
  rewards were redeemed each year, overall or for one person.
- Works with **several panels**: for example a full admin panel plus a
  read-only client panel, each with its own settings.
- **Client view**: hides ids, fingerprints and shared details, and client search
  only looks at safe fields (model and OS).
- **Works on phones and tablets**: the detail panel becomes a bottom sheet on
  small screens, and buttons are large enough to tap.
- Follows Filament's **dark mode**, and respects the "reduce motion" setting.
- **Laravel Octane ready**: nothing is stored between requests.
- **Multi-tenant panels**: data endpoints sit inside the tenant URL, and caches
  are kept apart per panel and per tenant.
- **Bounded ego networks**: opening a person with a million followers returns a
  small sample plus explicit "+N more" counts, never the whole graph.
- **Bounded co-play pairs**: a large match is capped at a documented number of
  players before pairs are generated, so a 100-player lobby stays cheap.
- **Bring your own data**: use the bundled summary tables, or connect your own
  tables by writing a small data source class.

## Requirements

- PHP 8.3+
- Laravel 13+
- Filament 5.7+

## Quick start

1. Install the package (it lives in the private repository
   `solutionforest/filament-network-explorer`, so add it as a VCS repository
   first):

   ```bash
   composer require solutionforest/filament-network-explorer
   php artisan migrate
   php artisan filament:assets
   ```

2. Add the plugin to a panel:

   ```php
   use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;

   public function panel(Panel $panel): Panel
   {
       return $panel
           ->id('admin')
           ->path('admin')
           ->plugin(NetworkExplorerPlugin::make());
   }
   ```

3. Load some sample data and open the panel:

   ```bash
   php artisan network-explorer:import-demo
   ```

You should now see **Entity relationship map** and **Referral network
explorer** in the panel's navigation.

### Add a client panel

Use a second panel for people who should only see a safe, read-only view:

```php
public function panel(Panel $panel): Panel
{
    return $panel
        ->id('client')
        ->path('client')
        ->plugin(
            NetworkExplorerPlugin::make()
                ->clientView()
                ->navigationGroup('Reports')
        );
}
```

In a client panel:

- ids are replaced with tokens that can't be reversed (keyed on your `APP_KEY`);
- clicks still work, because each item gets an encrypted handle that only the
  server can read; raw ids are refused;
- fingerprints and shared details are hidden, and the top-referrer lists show
  tokens instead of ids;
- search only matches model and OS.

## Settings

Set options on the plugin when you build the panel. Each panel keeps its own
settings.

| Method | What it does |
| --- | --- |
| `clientView()` | Use the safe, read-only client pages in this panel. |
| `entityMap(false)` | Hide the relationship map. |
| `referralExplorer(false)` | Hide the referral explorer. |
| `followExplorer(true)` | Show or hide the following explorer. It is also switched on when `graphs()` contains `follows`. |
| `sharedExplorer(true)` | Show or hide the co-play explorer. It is also switched on when `graphs()` contains the configured shared graph. |
| `navigationGroup('Fraud')` | Put both pages under a navigation group. |
| `navigationIcon(...)` | Change the navigation icon. |
| `navigationSort(10)` | Change the navigation order. |
| `cacheTtl(300)` | How long answers are cached, in seconds. |
| `sharedAttributeThreshold(2)` | How many shared details make a link. |
| `maxNodesPerView(5000)` | The most dots shown in one picture. |
| `graphs(['referrals'])` | Show only the named graphs in this panel. |
| `quickLookPage(false)` | Hide the quick look page. |
| `activityInsights(false)` | Hide the activity insights page. It only shows when an activity is registered. |

A data endpoint only answers when its page is switched on in that panel, and
the optional permission (`authorization.ability`) applies to the pages as well
as to the data endpoints.

For app-wide defaults, publish the config file:

```bash
php artisan vendor:publish --tag=filament-network-explorer-config
```

`config/network-explorer.php` covers: which pages are on, table names, the
link and warning/critical limits, the dot limit, the cache store, time and key
prefix, client privacy, an optional permission (Gate ability) for the data
endpoints, the following explorer's ego hops and sampling, and the demo dataset
path.

## Quick look and activity insights

### Quick look

A quick look is a small summary of one person (or device, or player): their
key numbers, who they are linked to, and their activity per year. It reads
only the summary tables, so it is a few small, indexed lookups.

![Quick look dialog with partners and yearly reward redemptions](docs/screenshots/quick-look-dialog-admin.png)

Add it to any Filament table as a row action. The row's key is used as the id:

```php
use SolutionForest\FilamentNetworkExplorer\Actions\QuickLookAction;

public static function table(Table $table): Table
{
    return $table->recordActions([
        QuickLookAction::make()->graph('referrals'),
    ]);
}
```

Use another column as the id with `->node(fn (User $record) => $record->uuid)`.

The dialog's **Open full view** button opens the matching explorer page on
that person's network, ego view or group (it adds `?focus=` to the page URL).

To pick someone from a dashboard, add the widget. It lists the busiest people
first and can search by id:

```php
use SolutionForest\FilamentNetworkExplorer\Widgets\QuickLookWidget;

QuickLookWidget::make(['graph' => 'follows']);
```

The **Quick look** page shows one widget for each explorer that is switched on
in the panel.

From code:

```php
$look = NetworkGraph::quickLook('referrals', '42');

$look->stats;                      // ['Depth' => 1, 'Direct referrals' => 3, ...]
$look->relationsOfType('child');   // nearest people they referred
$look->activity[0]->items;         // their activity per year
```

In a client panel the widget passes encrypted handles, and the dialog shows
tokens instead of ids.

### Activity insights

![Activity insights page with yearly reward redemptions](docs/screenshots/activity-insights-admin.png)

Register an activity table: who did it (`actor`), to what (`item`), and when.
Here is reward redemption:

```php
NetworkGraph::activity('reward-redemptions')
    ->label('Reward redemptions')
    ->table('reward_redemptions')   // or ->model(RewardRedemption::class)
    ->actor('user_id')
    ->item('reward_id')
    ->occurredAt('redeemed_at')
    ->quantity('quantity')          // optional: sum units instead of rows
    ->labels('rewards', 'id', 'name')
    ->showOn('referrals');          // also show it in the quick look of these graphs
```

This gives you:

- the **Activity insights** page: a stacked bar chart per year, a table of
  the top items per year, and a box to look up one person's yearly numbers
  (admin panels only);
- the `ActivityTrendWidget` chart for dashboards:
  `ActivityTrendWidget::make(['activity' => 'reward-redemptions', 'years' => 5])`;
- `NetworkGraph::activityReport('reward-redemptions', years: 5, actor: '42')` in code.

Each year is one range query (`redeemed_at >= 1 Jan AND < next 1 Jan`) grouped
by item. That works the same on SQLite, MySQL and Postgres and can use an
index, and reports are cached for `cacheTtl`. For big tables, add an
`(user_id, redeemed_at)` index for per-person lookups and a `(redeemed_at)`
index for the yearly totals.

## Graph library API

The explorers are three shapes of one idea: a **relationship graph**. You
describe a graph once in a service provider, and the package handles caching,
rebuilding and serving it.

```php
use SolutionForest\FilamentNetworkExplorer\Facades\NetworkGraph;

// Who invited whom (one parent per person).
NetworkGraph::tree('referrals')
    ->model(User::class)
    ->parentKey('referred_by_id');

// Who follows whom (direction matters, cycles are allowed).
NetworkGraph::directed('follows')
    ->pivot('follows', from: 'follower_id', to: 'followee_id')
    ->occurredKey('created_at');

// Who shares what (players sharing matches, devices sharing accounts).
NetworkGraph::shared('co-play')
    ->pivot('match_players', node: 'user_id', via: 'match_id')
    ->minShared(2);
```

Pick the graphs a panel shows by name:

```php
NetworkExplorerPlugin::make()->graphs(['referrals', 'follows']);
```

Rebuild one graph, or every graph, from the CLI:

```bash
php artisan network-graph:rebuild referrals --sync
php artisan network-graph:rebuild
```

A directed graph also serves the following explorer. Add `follows` to the
panel's graph list (or call `followExplorer()`) to show the page, and point
`network-explorer.follow_graph` at a different name if yours is not called
`follows`.

A pivot-backed `shared` graph serves the co-play explorer. Add its name to the
panel's graph list (or call `sharedExplorer()`), and point
`network-explorer.shared_graph` at it. The same contract serves the existing
entity map, so devices sharing accounts and players sharing matches use one
code path.

A rebuild bumps the graph revision, clears that graph's cache and fires
`Events\GraphRebuilt`. The queued `Jobs\RebuildGraph` job does the same work
in the background.

The core is Filament-free: definitions, sources, cache, jobs and JSON work in
any Laravel app. See [docs/guide](docs/guide/README.md) for architecture, naming,
PHPStan, testing and performance rules.

## Use your own data

The plugin does not expect any particular database design. Pick one of these:

1. **Fill the bundled tables.** Run the migrations and have a job copy your data
   into the summary tables (listed below). Nothing else to write.
2. **Rename the tables.** If you already have tables with the same shape, point
   the `tables.*` config at them.
3. **Write a data source.** Implement `EntityGraphSource` and/or
   `ReferralGraphSource` against your own tables and bind it in a service
   provider:

   ```php
   use SolutionForest\FilamentNetworkExplorer\Contracts\EntityGraphSource;

   $this->app->bind(EntityGraphSource::class, App\Graph\MyEntityGraphSource::class);
   ```

| Contract | Provides | Default |
| --- | --- | --- |
| `Contracts\EntityGraphSource` | Groups, items, their details and links | `Sources\ReadModelEntityGraphSource` |
| `Contracts\ReferralGraphSource` | Referral networks, people, invite links, top lists | `Sources\ReadModelReferralGraphSource` |
| `Contracts\GraphSearch` | Search and single-item lookup | `Sources\ReadModelGraphSearch` |
| `Contracts\GraphSource` | Read model and rebuild for one graph | `Sources\ReadModelGraphSource` |
| `Contracts\GraphCache` | Caching answers | `Support\CacheGraphCache` |
| `Contracts\GraphRevision` | Per-graph revision markers | `Support\GraphRevision` |
| `Contracts\GraphInsightSource` | Cached overview insights for a graph | Built into model tree graphs |
| `Contracts\FollowGraphSource` | Communities, a bounded ego network and following insights | `Sources\DirectedGraphSource` |
| `Contracts\SharedGraphSource` | Groups, bounded members/pairs, co-play insights, overlap lookup | `Sources\PivotSharedGraphSource` |

If the tables don't exist yet, the default sources return empty pictures
instead of errors.

### Start with your own table

If your users table already has a "who invited me" column, you do not need an
import job or a closure table. Register the graph once and run the rebuild:

```php
// app/Providers/AppServiceProvider.php
use SolutionForest\FilamentNetworkExplorer\Facades\NetworkGraph;

public function boot(): void
{
    NetworkGraph::tree('referrals')
        ->model(User::class)
        ->parentKey('referred_by_id');
}
```

```bash
php artisan migrate
php artisan network-graph:rebuild referrals --sync
```

That is the whole setup. The plugin writes per-node aggregates (root, depth,
direct count, downstream count, network id, self-referral and cycle flags) into
`network_graph_nodes` and one summary row per network into
`network_graph_networks`. Requests read those rows only; nothing walks the
referral tree while a page is open. The optional `referral_closure` table is
not needed by these graphs.

Add the trait if you want per-model helpers:

```php
use SolutionForest\FilamentNetworkExplorer\Concerns\HasReferralGraph;

final class User extends Authenticatable
{
    use HasReferralGraph;
}

$user->downstreamCount();       // everyone below this user
$user->directReferralCount();   // direct invitees only
$user->referralDepth();         // 0 for a network root
$user->referralNetwork()->get(); // all models in the same network
```

Use a different graph name and point the explorer at it with
`network-explorer.referral_graph`. Use `->signupKey('registered_at')` when your
timestamp column is not `created_at`.

**Incremental by default.** After the first run, the command only recomputes
the networks whose rows changed since the previous run (it watches
`updated_at` and the numeric key). Pass `--full` to recompute everything, for
example after deleting rows or changing the parent column definition.

**Insights are computed by the rebuild.** Top referrers, biggest networks,
average signup-to-referral time, referral bursts (many signups under one
referrer inside a time window), self-referral rate and shared-detail overlap
rate are stored in `network_graph_insights` and shown on the referral explorer
overview. Tune the window and thresholds under `insights.*` in the config.

The same rebuild runs on MySQL 8, PostgreSQL 15+ and SQLite. It expands the
tree one level at a time in SQL instead of using a recursive CTE, so MySQL's
`cte_max_recursion_depth` cannot break a deep chain.

### Following a directed pivot

If your follows live in a pivot table, register a `directed` graph and rebuild
it:

```php
NetworkGraph::directed('follows')
    ->pivot('follows', from: 'follower_id', to: 'followee_id')
    ->occurredKey('created_at');
```

```bash
php artisan network-graph:rebuild follows --sync
```

The rebuild streams the pivot in chunks, stores one row per edge (with the
reciprocal edge marked as mutual), aggregates in-degree, out-degree and mutual
counts in SQL, and assigns connected communities with a chunked union-find. It
writes `network_graph_edges`, `network_graph_directed_nodes`,
`network_graph_communities` and the following insights in
`network_graph_insights`.

The following overview shows:

- **most followed** — highest in-degree;
- **fastest growing** — new followers inside `follow.insights.growth_window_days`;
- **follows many, few follow back** — at least `spam_min_following` follows and a
  follow-back rate at or below `spam_max_follow_back_rate`;
- **tight follow rings** — complete mutual groups of 3 to `max_ring_size` people.

Opening a person requests a k-hop ego network (`follow.ego.hops`, default 2).
Each node contributes at most `follow.ego.fanout` followers and followees, and
the whole payload is capped by `maxNodesPerView`. The response counts what was
left out (`more_in`, `more_out`, `omitted_nodes`, `omitted_edges`), so the page
can say "+N more". The full graph is never sent.

### Co-play from a pivot

If matches and their players live in a pivot table, register a `shared` graph
and rebuild it:

```php
NetworkGraph::shared('co-play')
    ->pivot('match_players', node: 'user_id', via: 'match_id')
    ->minShared(2)
    ->occurredKey('created_at')
    ->windowDays(90)
    ->overlapGraph('shared-devices');
```

```bash
php artisan network-graph:rebuild co-play shared-devices --sync
```

The rebuild streams the pivot ordered by match and player, forms pairs inside
each match, and aggregates them in SQL. It writes `network_graph_pairs`
(weighted, pruned below `minShared`), `network_graph_shared_nodes` (matches
played, distinct partners, repeat partners, group) and
`network_graph_shared_groups`. The co-play insights live in
`network_graph_insights` under the `shared` key:

- **regular squads** — dense groups of 3 to `max_squad_size` players;
- **always together** — pairs with many shared matches and few other partners,
  a possible win-trading or boosting signal;
- **only play with one account** — a likely smurf or alt;
- **also on a shared device** — overlap with the node ids of `overlapGraph()`,
  checked over the top players by activity.

**Pairs are bounded per match.** At most `shared.max_group_size` players (default
200) are paired from one match, so the work is at most n(n-1)/2: a 100-player
lobby is 4,950 pairs, and a larger event is sampled in node-id order. Group
payloads are capped by `shared.group_members` and `shared.group_edges`.

### The summary tables

| Table | Holds |
| --- | --- |
| `entity_clusters` | One row per group, with its counts and level (low, warning, critical). |
| `entity_cluster_members` | The items in each group and the details each item has. |
| `entity_links` | Pairs of items in a group and how many details they share. |
| `entity_attribute_links` | A fast item-to-detail lookup. |
| `referral_stats` | One row per referral network: size, depth, top counts (imported read model). |
| `referral_closure` | Who is above whom in each referral tree, and how many steps apart (imported read model, optional). |
| `network_graph_nodes` | Per-person aggregates for a model-bound tree graph. |
| `network_graph_networks` | One summary row per network above `rebuild.min_network_size`. |
| `network_graph_meta` | Rebuild watermark so the next run can be incremental. |
| `network_graph_insights` | The cached insights shown on the overview (referral and following). |
| `network_graph_edges` | One row per directed edge, with a mutual flag and edge time. |
| `network_graph_directed_nodes` | Per-person in-degree, out-degree, mutual count and community. |
| `network_graph_communities` | One summary row per connected community. |
| `network_graph_pairs` | One weighted, pruned pair row per two nodes in a `shared` graph. |
| `network_graph_shared_nodes` | Matches played, partners, repeat partners and group id per node. |
| `network_graph_shared_groups` | One summary row per connected group. |

After your job writes new data, call
`app(\SolutionForest\FilamentNetworkExplorer\Contracts\GraphRevision::class)->bump()` so
cached answers refresh straight away. To invalidate one graph only, pass its
name: `->bump('referrals')`.

### Things to know

- **Multi-tenant apps**: caches are kept separate per panel and per Filament
  tenant, and your data source receives the tenant id. The bundled tables have
  no tenant column, so to separate tenants' data, write a data source that
  filters by tenant.
- **Search** uses simple "contains" matching. That is fine for small and medium
  data. For very large data, connect `GraphSearch` to a proper search index.

## Data endpoints

Each panel gets its own data endpoints under `/{panel-path}/network-explorer`.
They require login, plus the optional Gate ability from the config. They
support caching headers (ETag, 304), and return 404 for unknown ids.

| Path | Returns |
| --- | --- |
| `overview` | Short lists of groups and referral networks, plus top referrers and cached insights. |
| `clusters/{cluster}` | One group with its items and links. |
| `networks/{network}` | One referral network with its people and invite links. |
| `entities/{entity}/attributes` | One item and the details it has. |
| `search?q=` | Search results. |
| `follows/overview` | Communities and the following insights. |
| `follows/people/{person}/ego?hops=2` | A bounded ego network around one person. |
| `shared/overview` | Co-play group summaries and insights. |
| `shared/groups/{group}` | One co-play group with bounded players and pairs. |

## Try the demo

The repository includes a small demo app with an admin panel, a client panel,
and sample data (36 groups, 12 referral networks, a 94-person follow graph with a creator,
mutual groups and promotional accounts, and a co-play dataset with regular
squads, an always-together pair, a 100-player lobby and a shared-device
overlap). You are signed in automatically.

```bash
composer install
vendor/bin/testbench workbench:build
vendor/bin/testbench serve --host=127.0.0.1 --port=8123
```

- Admin panel: <http://127.0.0.1:8123/admin>
- Client panel: <http://127.0.0.1:8123/client>

### Refresh the screenshots and video

With the demo running:

```bash
npm ci
npx playwright install chromium
npm run docs:capture
```

This opens both panels in a headless browser, saves the screenshots to
`docs/screenshots/`, and records the walkthrough. It writes an MP4 and a GIF
preview to `docs/`, which needs `ffmpeg`; without it, you get a WebM. It also
fails if a page shows an error or the 3D viewer doesn't start, so it doubles as
a smoke test.

## Development

```bash
composer install
composer test        # Pest tests + PHPStan level 10
composer pint        # code style

npm install
npm test             # tests for the layout and drawing helpers
npm run build        # rebuild resources/dist/network-explorer.js after JS changes
```

- PHPStan runs at level 10 with an empty baseline over `src` and `database`.
- Tests run on Pest, so there's no static analysis on the test files.
- The built JavaScript file is committed, so apps that install the plugin don't
  need a JavaScript build step.

### Manual browser check

Automated tests can't see the 3D picture itself, so before a release, check
these in a real browser with the demo running:

- [ ] Both pages draw a picture in the admin and client panels.
- [ ] Drag rotates, scroll and pinch zoom, hover shows a summary, click opens
      details.
- [ ] Search finds an item (for example `Pixel`) and opens its details.
- [ ] Opening a referral network shows arrows from inviter to invitee, and
      "Back to networks" returns to the list.
- [ ] The picture resizes with the window and when the sidebar is toggled.
- [ ] Dark mode switches the picture's colours.
- [ ] On a narrow screen, details open as a bottom sheet.
- [ ] With "reduce motion" on, auto-rotate and pulsing stop.
- [ ] With WebGL turned off, the 2D view appears with a note.
- [ ] The client panel shows no raw ids.

## Continuous integration

`.github/workflows/ci.yml` runs on the self-hosted runners. It runs:

1. `composer install`
2. Pint
3. PHPStan
4. Pest
5. `npm ci`
6. `npm test`

To use different runner labels, set the repository variable `CI_RUNNER_LABELS`
(a JSON array). No file edit is needed.

## License

MIT. See [LICENSE.md](LICENSE.md).
