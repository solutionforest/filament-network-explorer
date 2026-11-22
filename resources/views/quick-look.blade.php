@php
    /** @var \SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLook|null $look */
    $relationTypes = ['parent', 'child', 'follows', 'follower', 'partner'];
@endphp

<div class="fi-network-quick-look fi-ne-quick-look">
    @if ($look === null)
        <p class="fi-ne-muted">{{ \SolutionForest\FilamentNetworkExplorer\Support\Text::get('not_in_graph') }}</p>
    @else
        <dl class="fi-ne-stats">
            @foreach ($look->stats as $label => $value)
                <div class="fi-ne-stat">
                    <dt>{{ \SolutionForest\FilamentNetworkExplorer\Support\Text::getOr('quick_look.stats.'.str($label)->lower()->replace([' ', '-'], '_'), $label) }}</dt>
                    <dd>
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
                    <h3 class="fi-ne-subheading">{{ \SolutionForest\FilamentNetworkExplorer\Support\Text::get('quick_look.relations.'.$type) }}</h3>
                    <ul class="fi-ne-relations">
                        @foreach ($relations as $relation)
                            <li>
                                <x-filament::badge :color="$relation->mutual ? 'success' : 'gray'">
                                    {{ $display($relation->id) }}
                                    @if ($relation->weight > 0)
                                        <span class="fi-ne-muted">· {{ number_format($relation->weight) }}</span>
                                    @endif
                                </x-filament::badge>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        @endforeach

        @if ($look->moreRelations > 0)
            <p class="fi-ne-muted">{{ \SolutionForest\FilamentNetworkExplorer\Support\Text::get('quick_look.more', ['count' => number_format($look->moreRelations)]) }}</p>
        @endif

        @foreach ($look->activity as $report)
            <section>
                <h3 class="fi-ne-subheading">{{ \SolutionForest\FilamentNetworkExplorer\Support\Text::get('activity.per_year', ['title' => $report->title]) }}</h3>
                @include('network-explorer::partials.activity-table', ['report' => $report])
            </section>
        @endforeach
    @endif
</div>
