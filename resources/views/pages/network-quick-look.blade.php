<x-filament-panels::page>
    <div class="fi-ne-picker-grid">
        @foreach ($this->getGraphs() as $graph)
            @livewire(\SolutionForest\FilamentNetworkExplorer\Widgets\QuickLookWidget::class, ['graph' => $graph], key('quick-look-'.$graph))
        @endforeach
    </div>
</x-filament-panels::page>
