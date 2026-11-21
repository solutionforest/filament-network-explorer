@php
    /** @var \SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLook|null $look */
    $labels = [
        'parent' => 'Referred by',
        'child' => 'Referred',
        'follows' => 'Follows',
        'follower' => 'Followed by',
        'partner' => 'Shares with',
    ];
@endphp

<div class="fi-network-quick-look" style="display: grid; gap: 1.25rem;">
    @if ($look === null)
        <p style="opacity: .75;">This node is not in the graph yet. Rebuild the graph or check the id.</p>
    @else
        <dl style="display: grid; grid-template-columns: repeat(auto-fit, minmax(8rem, 1fr)); gap: .75rem;">
            @foreach ($look->stats as $label => $value)
                <div style="border: 1px solid rgb(127 127 127 / .2); border-radius: .5rem; padding: .5rem .75rem;">
                    <dt style="font-size: .75rem; opacity: .7;">{{ $label }}</dt>
                    <dd style="font-weight: 600;">
                        @if (is_bool($value))
                            {{ $value ? 'Yes' : 'No' }}
                        @else
                            {{ is_int($value) ? number_format($value) : $value }}
                        @endif
                    </dd>
                </div>
            @endforeach
        </dl>

        @foreach ($labels as $type => $heading)
            @php($relations = $look->relationsOfType($type))
            @if ($relations !== [])
                <section>
                    <h3 style="font-weight: 600; margin-bottom: .25rem;">{{ $heading }}</h3>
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
            <p style="font-size: .875rem; opacity: .75;">and {{ number_format($look->moreRelations) }} more in the full view.</p>
        @endif

        @foreach ($look->activity as $report)
            <section>
                <h3 style="font-weight: 600; margin-bottom: .25rem;">{{ $report->title }} per year</h3>
                @include('network-explorer::partials.activity-table', ['report' => $report])
            </section>
        @endforeach

        @if ($fullUrl)
            <div>
                <x-filament::button tag="a" :href="$fullUrl" icon="heroicon-o-arrows-pointing-out">
                    Open full view
                </x-filament::button>
            </div>
        @endif
    @endif
</div>
