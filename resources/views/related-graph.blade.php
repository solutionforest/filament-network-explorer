@php
    /** @var \SolutionForest\FilamentNetworkExplorer\Http\RelatedGraphTarget|null $target */
@endphp

@if ($target === null)
    <p style="opacity: .75;">{{ \SolutionForest\FilamentNetworkExplorer\Support\Text::get('not_in_graph') }}</p>
@else
    <div class="fi-network-related-graph">
        @livewire($target->widget, ['focus' => $target->displayFocus])
    </div>
@endif
