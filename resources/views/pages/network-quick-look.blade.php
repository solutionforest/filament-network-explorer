<x-filament-panels::page>
    <div style="display: grid; gap: 1.5rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr));">
        @foreach ($this->getGraphs() as $graph)
            @livewire(\SolutionForest\FilamentNetworkExplorer\Widgets\QuickLookWidget::class, ['graph' => $graph], key('quick-look-'.$graph))
        @endforeach
    </div>
</x-filament-panels::page>
