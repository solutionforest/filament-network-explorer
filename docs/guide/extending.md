# Extending

Everything in a panel is built from **explorers**. An explorer names a graph,
a page and a widget. Navigation, quick look and the related graph action read
that one class.

## Change a bundled explorer

```php
use Filament\Support\Icons\Heroicon;
use SolutionForest\FilamentNetworkExplorer\Explorers\FollowExplorer;

NetworkExplorerPlugin::make()->explorers([
    FollowExplorer::make()
        ->navigationLabel('Fans')
        ->navigationIcon(Heroicon::OutlinedStar)
        ->navigationSort(3)
        ->visible(fn (): bool => auth()->user()->can('viewFans')),
]);
```

Registering the same id replaces the bundled explorer, in that panel only.

## Add an explorer

Three small classes.

```php
class PaymentExplorer extends Explorer
{
    public function getId(): string { return 'payment-explorer'; }

    public function getGraph(): string { return 'payments'; }

    // Optional. With a kind you also get quick look and RelatedGraphAction.
    public function getKind(): string { return GraphKind::Directed->value; }

    public function getPage(bool $clientView): string { return PaymentExplorerPage::class; }

    public function getWidget(): string { return PaymentExplorerWidget::class; }
}

class PaymentExplorerPage extends ExplorerPage
{
    public static function getExplorerId(): string { return 'payment-explorer'; }
}

class PaymentExplorerWidget extends ExplorerWidget
{
    public static function getExplorerId(): string { return 'payment-explorer'; }

    public function getRenderer(): string { return Vite::asset('resources/js/payments.js'); }
}
```

```php
NetworkGraph::directed('payments')->pivot('payments', from: 'payer_id', to: 'payee_id');

NetworkExplorerPlugin::make()->explorers([PaymentExplorer::class]);
```

A custom widget brings its own renderer module and data endpoint. The bundled
endpoints only serve the four bundled explorers. In a client panel your
endpoint must mask ids itself, with `ClientIdCodec`.

`tests/Fixtures/Explorers` holds this example as tested code.

## Reuse the bundled interface

Your renderer does not have to start from zero. The published module exports
`createExplorer`, which gives you the toolbar, cards, 3D picture, labels, 2D
fallback and error handling. You describe the data.

```js
const { createExplorer } = await import('/js/filament-network-explorer/network-explorer.js')

export default createExplorer({
    id: 'payment-explorer',
    overviewEndpoint: 'payments', // a key in the widget's `endpoints`
    legend: ({ t }) => [{ color: '#3b82f6', label: t('legend.person') }],
    overview: (payload, { label }) => ({
        stats: [],
        heading: 'Payers',
        empty: 'No payments yet.',
        cards: payload.payers.map((payer) => ({ open: payer.id, title: label(payer.id), value: payer.total })),
    }),
    async open(id, ctx) {
        const scene = await ctx.get('payment', { __ID__: id })

        ctx.scene({ scene, title: ctx.label(id) }) // { nodes, segments, arrows, rings, bounds }
    },
})
```

Override `getRendererConfiguration()` in the widget to add your endpoint URLs.
The four bundled explorers in `resources/js/lib/explorers` are complete
examples.

## Filament conventions

- Setters are fluent and take a value or a Closure. The exceptions are
  `clientView()` and `graphs()`, which decide the pages when the panel
  registers.
- `NetworkExplorerPlugin::configureUsing(...)` and
  `FollowExplorer::configureUsing(...)` set app-wide defaults.
- `NetworkExplorerPlugin::get()` is the current panel's plugin.
- Publish the wording with
  `php artisan vendor:publish --tag=filament-network-explorer-translations`.
- Publish the views with
  `php artisan vendor:publish --tag=network-explorer-views`.
