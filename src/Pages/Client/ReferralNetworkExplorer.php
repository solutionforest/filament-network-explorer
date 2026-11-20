<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Pages\Client;

use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use SolutionForest\FilamentNetworkExplorer\Pages\Concerns\AuthorizesNetworkExplorerAccess;
use SolutionForest\FilamentNetworkExplorer\Pages\Concerns\HasNetworkExplorerNavigation;

class ReferralNetworkExplorer extends Page
{
    use AuthorizesNetworkExplorerAccess;
    use HasNetworkExplorerNavigation;

    protected static ?string $navigationLabel = 'Referral report';

    protected static ?string $title = 'Referral report';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-share';

    protected static ?int $navigationSort = 20;

    protected string $view = 'network-explorer::pages.referral-network-explorer';

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    protected static function expectsClientView(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'mode' => 'client',
            'redactIdentifiers' => true,
        ];
    }
}
