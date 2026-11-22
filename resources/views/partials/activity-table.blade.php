@php
    /** @var \SolutionForest\FilamentNetworkExplorer\Activity\ActivityReport $report */
@endphp

@if ($report->isEmpty())
    <p style="font-size: .875rem; opacity: .75;">{{ \SolutionForest\FilamentNetworkExplorer\Support\Text::get('activity.empty', ['years' => count($report->years)]) }}</p>
@else
    <div style="overflow-x: auto;">
        <table style="width: 100%; font-size: .875rem; border-collapse: collapse;">
            <thead>
                <tr>
                    <th style="text-align: left; padding: .375rem;">{{ \SolutionForest\FilamentNetworkExplorer\Support\Text::get('activity.item') }}</th>
                    @foreach ($report->years as $year)
                        <th style="text-align: right; padding: .375rem;">{{ $year }}</th>
                    @endforeach
                    <th style="text-align: right; padding: .375rem;">{{ \SolutionForest\FilamentNetworkExplorer\Support\Text::get('activity.total') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report->items as $item)
                    <tr style="border-top: 1px solid rgb(127 127 127 / .15);">
                        <td style="padding: .375rem;">{{ $item['label'] }}</td>
                        @foreach ($report->years as $year)
                            <td style="text-align: right; padding: .375rem;">{{ number_format($item['by_year'][$year] ?? 0) }}</td>
                        @endforeach
                        <td style="text-align: right; padding: .375rem; font-weight: 600;">{{ number_format($item['count']) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr style="border-top: 2px solid rgb(127 127 127 / .3); font-weight: 600;">
                    <td style="padding: .375rem;">{{ \SolutionForest\FilamentNetworkExplorer\Support\Text::get('activity.all') }}</td>
                    @foreach ($report->years as $year)
                        <td style="text-align: right; padding: .375rem;">{{ number_format($report->yearTotal($year)) }}</td>
                    @endforeach
                    <td style="text-align: right; padding: .375rem;">{{ number_format($report->total()) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
@endif
