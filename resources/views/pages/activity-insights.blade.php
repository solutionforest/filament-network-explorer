@php
    $report = $this->getReport();
    $actorReport = $this->getActorReport();
    $options = $this->getActivityOptions();
@endphp

<x-filament-panels::page>
    <div style="display: flex; flex-wrap: wrap; gap: .75rem; align-items: end;">
        @if (count($options) > 1)
            <label style="display: grid; gap: .25rem;">
                <span style="font-size: .875rem; font-weight: 500;">Activity</span>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="activity">
                        @foreach ($options as $name => $title)
                            <option value="{{ $name }}">{{ $title }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
        @endif

        <label style="display: grid; gap: .25rem;">
            <span style="font-size: .875rem; font-weight: 500;">Years</span>
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="years">
                    @foreach ([3, 5, 10] as $option)
                        <option value="{{ $option }}">Last {{ $option }} years</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </label>
    </div>

    @livewire(
        \SolutionForest\FilamentNetworkExplorer\Widgets\ActivityTrendWidget::class,
        ['activity' => $this->getActivityName(), 'years' => $this->getYears()],
        key('activity-trend-'.$this->getActivityName().'-'.$this->getYears())
    )

    @if ($report)
        <x-filament::section :heading="'Top items · '.$report->title">
            @include('network-explorer::partials.activity-table', ['report' => $report])
        </x-filament::section>
    @endif

    @if ($this->canLookUpActors())
        <x-filament::section heading="Look up one user" description="Enter the user id to see what they did each year.">
            <x-filament::input.wrapper prefix-icon="heroicon-o-user">
                <x-filament::input type="search" wire:model.live.debounce.400ms="actor" placeholder="User id" aria-label="User id" />
            </x-filament::input.wrapper>

            @if ($actorReport)
                <div style="margin-top: 1rem;">
                    @include('network-explorer::partials.activity-table', ['report' => $actorReport])
                </div>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
