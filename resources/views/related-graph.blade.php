@php
    /** @var \SolutionForest\FilamentNetworkExplorer\Http\RelatedGraphTarget|null $target */
@endphp

@if ($target === null)
    <p style="opacity: .75;">This node is not in the graph yet. Rebuild the graph or check the id.</p>
@else
    <div class="fi-network-related-graph">
        @livewire($target->widget, ['focus' => $target->displayFocus])
    </div>
@endif
