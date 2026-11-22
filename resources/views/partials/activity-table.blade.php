@php
    /** @var \SolutionForest\FilamentNetworkExplorer\Activity\ActivityReport $report */
@endphp

@if ($report->isEmpty())
    <p class="fi-ne-muted">{{ \SolutionForest\FilamentNetworkExplorer\Support\Text::get('activity.empty', ['years' => count($report->years)]) }}</p>
@else
    <div class="fi-ne-table-wrap">
        <table class="fi-ne-table">
            <thead>
                <tr>
                    <th scope="col">{{ \SolutionForest\FilamentNetworkExplorer\Support\Text::get('activity.item') }}</th>
                    @foreach ($report->years as $year)
                        <th scope="col">{{ $year }}</th>
                    @endforeach
                    <th scope="col">{{ \SolutionForest\FilamentNetworkExplorer\Support\Text::get('activity.total') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report->items as $item)
                    <tr>
                        <td>{{ $item['label'] }}</td>
                        @foreach ($report->years as $year)
                            <td>{{ number_format($item['by_year'][$year] ?? 0) }}</td>
                        @endforeach
                        <td>{{ number_format($item['count']) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td>{{ \SolutionForest\FilamentNetworkExplorer\Support\Text::get('activity.all') }}</td>
                    @foreach ($report->years as $year)
                        <td>{{ number_format($report->yearTotal($year)) }}</td>
                    @endforeach
                    <td>{{ number_format($report->total()) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
@endif
