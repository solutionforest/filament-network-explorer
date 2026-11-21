<?php

declare(strict_types=1);

namespace Workbench\App\Filament\Resources\FollowPeople\Pages;

use Filament\Resources\Pages\ListRecords;
use Workbench\App\Filament\Resources\FollowPeople\FollowPersonResource;

final class ListFollowPeople extends ListRecords
{
    protected static string $resource = FollowPersonResource::class;
}
