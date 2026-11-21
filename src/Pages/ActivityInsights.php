<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Pages;

use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use SolutionForest\FilamentNetworkExplorer\Activity\ActivityReport;
use SolutionForest\FilamentNetworkExplorer\Activity\ActivityTimeline;
use SolutionForest\FilamentNetworkExplorer\Facades\NetworkGraph;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\Pages\Concerns\HasNetworkExplorerNavigation;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;

/**
 * Yearly activity for every registered activity stream, with a per-actor
 * lookup ("how many rewards did this user redeem each year").
 */
class ActivityInsights extends Page
{
    use HasNetworkExplorerNavigation;

    protected static ?string $navigationLabel = 'Activity insights';

    protected static ?string $title = 'Activity insights';

    protected static ?string $slug = 'network-activity-insights';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?int $navigationSort = 60;

    protected string $view = 'network-explorer::pages.activity-insights';

    #[Url]
    public ?string $activity = null;

    #[Url]
    public int $years = 5;

    #[Url]
    public string $actor = '';

    public static function canAccess(): bool
    {
        $plugin = static::networkExplorerPlugin();

        if (! $plugin instanceof NetworkExplorerPlugin || ! $plugin->hasActivityInsights() || NetworkGraph::activities() === []) {
            return false;
        }

        $ability = app(NetworkExplorerConfig::class)->authorizationAbility();

        return $ability === null || Gate::allows($ability);
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    /**
     * @return array<string, string> name => title
     */
    public function getActivityOptions(): array
    {
        $options = [];

        foreach (NetworkGraph::activities() as $definition) {
            $options[$definition->name] = $definition->title();
        }

        return $options;
    }

    public function getActivityName(): ?string
    {
        $options = $this->getActivityOptions();

        if (is_string($this->activity) && isset($options[$this->activity])) {
            return $this->activity;
        }

        return array_key_first($options);
    }

    public function getYears(): int
    {
        return max(1, min(ActivityTimeline::MAX_YEARS, $this->years));
    }

    public function getReport(): ?ActivityReport
    {
        $activity = $this->getActivityName();

        return $activity === null ? null : NetworkGraph::activityReport($activity, $this->getYears(), null, 20);
    }

    /**
     * Per-actor lookups name a person, so client panels do not offer them.
     */
    public function canLookUpActors(): bool
    {
        return ! (static::networkExplorerPlugin()?->isClientView() ?? true);
    }

    public function getActorReport(): ?ActivityReport
    {
        $activity = $this->getActivityName();
        $actor = mb_substr(trim($this->actor), 0, 191);

        if ($activity === null || $actor === '' || ! $this->canLookUpActors()) {
            return null;
        }

        return NetworkGraph::activityReport($activity, $this->getYears(), $actor, 20);
    }
}
