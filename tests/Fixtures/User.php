<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Tests\Fixtures;

use Filament\Models\Contracts\HasName;
use Illuminate\Foundation\Auth\User as Authenticatable;

final class User extends Authenticatable implements HasName
{
    protected $table = 'users';

    protected $guarded = [];

    public function getFilamentName(): string
    {
        $name = $this->getAttribute('name');

        return is_string($name) ? $name : 'Test User';
    }
}
