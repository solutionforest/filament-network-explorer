<x-filament-widgets::widget>
    <x-filament::section :heading="$this->getHeading()" :description="$this->getDescription()">
        <div class="fi-ne-picker">
            @if ($this->canSearch())
                <x-filament::input.wrapper :prefix-icon="\Filament\Support\Icons\Heroicon::OutlinedMagnifyingGlass">
                    <x-filament::input
                        type="search"
                        wire:model.live.debounce.300ms="search"
                        :placeholder="\SolutionForest\FilamentNetworkExplorer\Support\Text::get('quick_look.search')"
                        :aria-label="\SolutionForest\FilamentNetworkExplorer\Support\Text::get('quick_look.search_label')"
                    />
                </x-filament::input.wrapper>
            @endif

            @php($nodes = $this->getNodes())

            @if ($nodes === [])
                <p class="fi-ne-muted">{{ \SolutionForest\FilamentNetworkExplorer\Support\Text::get($this->search === '' ? 'quick_look.empty' : 'quick_look.no_match') }}</p>
            @else
                <ul>
                    @foreach ($nodes as $node)
                        <li wire:key="quick-look-{{ $node['key'] }}">
                            <button
                                type="button"
                                class="fi-ne-picker-item"
                                wire:click="mountAction('quickLook', { node: {{ \Illuminate\Support\Js::from($node['key']) }} })"
                            >
                                <span class="fi-ne-picker-name">{{ $node['label'] }}</span>
                                <x-filament::badge color="gray">{{ number_format($node['metric']) }}</x-filament::badge>
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </x-filament::section>

    <x-filament-actions::modals />
</x-filament-widgets::widget>
