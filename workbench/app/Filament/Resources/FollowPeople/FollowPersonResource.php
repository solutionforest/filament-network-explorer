<?php

declare(strict_types=1);

namespace Workbench\App\Filament\Resources\FollowPeople;

use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use SolutionForest\FilamentNetworkExplorer\Actions\RelatedGraphAction;
use Workbench\App\Filament\Resources\FollowPeople\Pages\ListFollowPeople;
use Workbench\App\Models\FollowPerson;

/**
 * Demo host resource: a plain table where every row is a node in the follow
 * graph. The two row actions open that person's ego network.
 */
final class FollowPersonResource extends Resource
{
    protected static ?string $model = FollowPerson::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Fraud';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static ?string $navigationLabel = 'Follow people';

    protected static ?int $navigationSort = 5;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('display_name')->label('Person')->searchable()->sortable(),
                TextColumn::make('id')->label('Node id')->searchable(),
            ])
            ->recordActions([
                RelatedGraphAction::make()->graph('follows'),
                RelatedGraphAction::make('openFollowGraph')
                    ->label('Open full view')
                    ->icon('heroicon-o-arrows-pointing-out')
                    ->graph('follows')
                    ->page(),
            ]);
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListFollowPeople::route('/'),
        ];
    }
}
