<x-filament-widgets::widget>
    <x-filament::section :heading="$this->getHeading()">
        <div style="display: grid; gap: .75rem;">
            @if ($this->canSearch())
                <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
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
                <p style="font-size: .875rem; opacity: .75;">{{ \SolutionForest\FilamentNetworkExplorer\Support\Text::get('quick_look.empty') }}</p>
            @else
                <ul style="display: grid; gap: .25rem;">
                    @foreach ($nodes as $node)
                        <li wire:key="quick-look-{{ $node['key'] }}" style="display: flex; align-items: center; justify-content: space-between; gap: .5rem;">
                            <x-filament::link
                                tag="button"
                                type="button"
                                icon="heroicon-o-eye"
                                wire:click="mountAction('quickLook', { node: {{ \Illuminate\Support\Js::from($node['key']) }} })"
                            >
                                {{ $node['label'] }}
                            </x-filament::link>
                            <x-filament::badge color="gray">{{ number_format($node['metric']) }}</x-filament::badge>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </x-filament::section>

    <x-filament-actions::modals />
</x-filament-widgets::widget>
