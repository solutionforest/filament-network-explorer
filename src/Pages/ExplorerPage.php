<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Widgets\Widget;
use Illuminate\Contracts\Support\Htmlable;
use LogicException;
use SolutionForest\FilamentNetworkExplorer\Explorers\Explorer;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\Pages\Concerns\AcceptsFocus;
use SolutionForest\FilamentNetworkExplorer\Pages\Concerns\HasNetworkExplorerNavigation;
use SolutionForest\FilamentNetworkExplorer\Support\Authorization;

/**
 * The page of one explorer. A subclass only names the explorer; labels, icon,
 * access and the widget all come from the panel's {@see Explorer}.
 */
abstract class ExplorerPage extends Page
{
    use AcceptsFocus;
    use HasNetworkExplorerNavigation;

    protected string $view = 'network-explorer::pages.explorer';

    abstract public static function getExplorerId(): string;

    /**
     * The panel mode this page is for, or null when it serves both.
     */
    protected static function expectsClientView(): ?bool
    {
        return null;
    }

    public static function canAccess(): bool
    {
        $plugin = NetworkExplorerPlugin::current();

        if (! $plugin instanceof NetworkExplorerPlugin || ! $plugin->isExplorerEnabled(static::getExplorerId())) {
            return false;
        }

        $mode = static::expectsClientView();

        if ($mode !== null && $mode !== $plugin->isClientView()) {
            return false;
        }

        return app(Authorization::class)->allows();
    }

    public static function getExplorer(): ?Explorer
    {
        return NetworkExplorerPlugin::current()?->getExplorer(static::getExplorerId());
    }

    public static function getNavigationLabel(): string|Htmlable
    {
        return static::getExplorer()?->getNavigationLabel(static::isClientPanel()) ?? parent::getNavigationLabel();
    }

    public static function getNavigationIcon(): string|BackedEnum|Htmlable|null
    {
        return NetworkExplorerPlugin::current()?->getNavigationIcon()
            ?? static::getExplorer()?->getNavigationIcon()
            ?? parent::getNavigationIcon();
    }

    public static function getNavigationSort(): ?int
    {
        $explorer = static::getExplorer();

        return $explorer?->getNavigationSort()
            ?? NetworkExplorerPlugin::current()?->getNavigationSort()
            ?? $explorer?->getDefaultNavigationSort()
            ?? parent::getNavigationSort();
    }

    public function getTitle(): string|Htmlable
    {
        return static::getExplorer()?->getTitle(static::isClientPanel()) ?? parent::getTitle();
    }

    public function getSubheading(): string|Htmlable|null
    {
        return static::getExplorer()?->getDescription(static::isClientPanel());
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    /**
     * @return class-string<Widget>
     */
    public function getGraphWidget(): string
    {
        return static::getExplorer()?->getWidget()
            ?? throw new LogicException('Explorer ['.static::getExplorerId().'] is not registered on this panel.');
    }

    protected static function isClientPanel(): bool
    {
        return NetworkExplorerPlugin::current()?->isClientView() ?? false;
    }
}
