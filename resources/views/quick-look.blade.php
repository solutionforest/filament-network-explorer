@php
    /** @var \SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLook|null $look */
    $relationTypes = ['parent', 'child', 'follows', 'follower', 'partner'];
@endphp

<div class="fi-network-quick-look" style="display: grid; gap: 1.25rem;">
    @if ($look === null)
        <p style="opacity: .75;">{{ \SolutionForest\FilamentNetworkExplorer\Support\Text::get('not_in_graph') }}</p>
    @else
        <dl style="display: grid; grid-template-columns: repeat(auto-fit, minmax(8rem, 1fr)); gap: .75rem;">
            @foreach ($look->stats as $label => $value)
                <div style="border: 1px solid rgb(127 127 127 / .2); border-radius: .5rem; padding: .5rem .75rem;">
                    <dt style="font-size: .75rem; opacity: .7;">{{ \SolutionForest\FilamentNetworkExplorer\Support\Text::getOr('quick_look.stats.'.str($label)->lower()->replace([' ', '-'], '_'), $label) }}</dt>
                    <dd style="font-weight: 600;">
                        @if (is_bool($value))
                            {{ \SolutionForest\FilamentNetworkExplorer\Support\Text::get($value ? 'quick_look.yes' : 'quick_look.no') }}
                        @else
                            {{ is_int($value) ? number_format($value) : $value }}
                        @endif
                    </dd>
                </div>
            @endforeach
        </dl>

        @foreach ($relationTypes as $type)
            @php($relations = $look->relationsOfType($type))
            @if ($relations !== [])
                <section>
                    <h3 style="font-weight: 600; margin-bottom: .25rem;">{{ \SolutionForest\FilamentNetworkExplorer\Support\Text::get('quick_look.relations.'.$type) }}</h3>
                    <ul style="display: flex; flex-wrap: wrap; gap: .375rem;">
                        @foreach ($relations as $relation)
                            <li>
                                <x-filament::badge :color="$relation->mutual ? 'success' : 'gray'">
                                    {{ $display($relation->id) }}
                                    @if ($relation->weight > 0)
                                        <span style="opacity: .7;">· {{ number_format($relation->weight) }}</span>
                                    @endif
                                </x-filament::badge>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        @endforeach

        @if ($look->moreRelations > 0)
            <p style="font-size: .875rem; opacity: .75;">{{ \SolutionForest\FilamentNetworkExplorer\Support\Text::get('quick_look.more', ['count' => number_format($look->moreRelations)]) }}</p>
        @endif

        @foreach ($look->activity as $report)
            <section>
                <h3 style="font-weight: 600; margin-bottom: .25rem;">{{ \SolutionForest\FilamentNetworkExplorer\Support\Text::get('activity.per_year', ['title' => $report->title]) }}</h3>
                @include('network-explorer::partials.activity-table', ['report' => $report])
            </section>
        @endforeach

        @if ($fullUrl)
            <div>
                <x-filament::button tag="a" :href="$fullUrl" icon="heroicon-o-arrows-pointing-out">
                    {{ \SolutionForest\FilamentNetworkExplorer\Support\Text::get('open_full_view') }}
                </x-filament::button>
            </div>
        @endif
    @endif
</div>
