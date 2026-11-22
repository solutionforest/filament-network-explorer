<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Explorers;

use BackedEnum;
use Closure;
use Filament\Pages\Page;
use Filament\Support\Components\Component;
use Filament\Widgets\Widget;
use Illuminate\Contracts\Support\Htmlable;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\Text;

/**
 * One explorer in a panel: the graph it reads, its page and its widget.
 *
 * The plugin, navigation, quick look and the related graph action all work
 * from this class, so a new explorer is one subclass:
 *
 * ```php
 * NetworkExplorerPlugin::make()->explorers([
 *     FollowExplorer::make()->navigationLabel('Fans'),   // change a bundled one
 *     PaymentExplorer::make(),                           // add your own
 * ]);
 * ```
 */
abstract class Explorer extends Component
{
    protected string $evaluationIdentifier = 'explorer';

    protected bool|Closure|null $isVisible = null;

    protected string|Htmlable|Closure|null $navigationLabel = null;

    protected string|Htmlable|Closure|null $title = null;

    protected string|Htmlable|Closure|null $description = null;

    protected string|BackedEnum|Htmlable|Closure|null $navigationIcon = null;

    protected int|Closure|null $navigationSort = null;

    final public function __construct(protected readonly NetworkExplorerConfig $config) {}

    public static function make(): static
    {
        return (new static(app(NetworkExplorerConfig::class)))->configure();
    }

    /**
     * A unique id. Registering the same id again replaces the explorer.
     */
    abstract public function getId(): string;

    /**
     * The name of the graph this explorer reads.
     */
    abstract public function getGraph(): string;

    /**
     * @return class-string<Page>
     */
    abstract public function getPage(bool $clientView): string;

    /**
     * @return class-string<Widget>
     */
    abstract public function getWidget(): string;

    /**
     * The graph kind, when a single node can be focused. An explorer with a
     * kind also gets quick look and the related graph action.
     */
    public function getKind(): ?string
    {
        return null;
    }

    /**
     * The names that switch this explorer on in `->graphs([...])`.
     *
     * @return list<string>
     */
    public function getGraphAliases(): array
    {
        return [$this->getGraph()];
    }

    public function isEnabledByDefault(): bool
    {
        return true;
    }

    public function visible(bool|Closure $condition = true): static
    {
        $this->isVisible = $condition;

        return $this;
    }

    public function hidden(bool|Closure $condition = true): static
    {
        return $this->visible($condition instanceof Closure
            ? fn (): bool => ! $this->evaluate($condition)
            : ! $condition);
    }

    /**
     * Null when the panel and the configuration decide.
     */
    public function getVisibility(): bool|Closure|null
    {
        return $this->isVisible;
    }

    public function navigationLabel(string|Htmlable|Closure|null $label): static
    {
        $this->navigationLabel = $label;

        return $this;
    }

    public function title(string|Htmlable|Closure|null $title): static
    {
        $this->title = $title;

        return $this;
    }

    /**
     * The line under the page title.
     */
    public function description(string|Htmlable|Closure|null $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function navigationIcon(string|BackedEnum|Htmlable|Closure|null $icon): static
    {
        $this->navigationIcon = $icon;

        return $this;
    }

    public function navigationSort(int|Closure|null $sort): static
    {
        $this->navigationSort = $sort;

        return $this;
    }

    public function getNavigationLabel(bool $clientView = false): string|Htmlable
    {
        $label = $this->evaluate($this->navigationLabel);

        return is_string($label) || $label instanceof Htmlable ? $label : $this->getDefaultNavigationLabel($clientView);
    }

    public function getTitle(bool $clientView = false): string|Htmlable
    {
        $title = $this->evaluate($this->title) ?? $this->evaluate($this->navigationLabel);

        return is_string($title) || $title instanceof Htmlable ? $title : $this->getDefaultTitle($clientView);
    }

    public function getDescription(bool $clientView = false): string|Htmlable|null
    {
        $description = $this->evaluate($this->description);

        if (is_string($description) || $description instanceof Htmlable) {
            return $description;
        }

        $default = Text::getOr('explorers.'.$this->getId().($clientView ? '.client' : '.admin').'.description', '');

        return $default === '' ? null : $default;
    }

    public function getNavigationIcon(): string|BackedEnum|Htmlable|null
    {
        $icon = $this->evaluate($this->navigationIcon);

        return is_string($icon) || $icon instanceof BackedEnum || $icon instanceof Htmlable
            ? $icon
            : $this->getDefaultNavigationIcon();
    }

    public function getNavigationSort(): ?int
    {
        $sort = $this->evaluate($this->navigationSort);

        return is_int($sort) ? $sort : null;
    }

    public function getDefaultNavigationSort(): ?int
    {
        return null;
    }

    protected function getDefaultNavigationLabel(bool $clientView): string
    {
        return Text::getOr(
            'explorers.'.$this->getId().($clientView ? '.client' : '.admin').'.label',
            str($this->getId())->headline()->toString(),
        );
    }

    protected function getDefaultTitle(bool $clientView): string
    {
        return Text::getOr(
            'explorers.'.$this->getId().($clientView ? '.client' : '.admin').'.title',
            str($this->getId())->headline()->toString(),
        );
    }

    protected function getDefaultNavigationIcon(): string|BackedEnum|Htmlable|null
    {
        return null;
    }
}
