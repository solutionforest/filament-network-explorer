@php
    /** @var \SolutionForest\FilamentNetworkExplorer\Activity\ActivityReport $report */
@endphp

@if ($report->isEmpty())
    <p style="font-size: .875rem; opacity: .75;">Nothing in the last {{ count($report->years) }} years.</p>
@else
    <div style="overflow-x: auto;">
        <table style="width: 100%; font-size: .875rem; border-collapse: collapse;">
            <thead>
                <tr>
                    <th style="text-align: left; padding: .375rem;">Item</th>
                    @foreach ($report->years as $year)
                        <th style="text-align: right; padding: .375rem;">{{ $year }}</th>
                    @endforeach
                    <th style="text-align: right; padding: .375rem;">Total</th>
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
                @if ($report->otherCount > 0)
                    <tr style="border-top: 1px solid rgb(127 127 127 / .15); opacity: .75;">
                        <td style="padding: .375rem;" colspan="{{ count($report->years) + 1 }}">Other items</td>
                        <td style="text-align: right; padding: .375rem;">{{ number_format($report->otherCount) }}</td>
                    </tr>
                @endif
            </tbody>
            <tfoot>
                <tr style="border-top: 2px solid rgb(127 127 127 / .3); font-weight: 600;">
                    <td style="padding: .375rem;">All</td>
                    @foreach ($report->years as $year)
                        <td style="text-align: right; padding: .375rem;">{{ number_format($report->totals[$year]['count'] ?? 0) }}</td>
                    @endforeach
                    <td style="text-align: right; padding: .375rem;">{{ number_format($report->total()) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
@endif
