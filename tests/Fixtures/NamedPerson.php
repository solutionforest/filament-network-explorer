<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

final class NamedPerson extends Model
{
    protected $table = 'named_people';

    protected $guarded = [];
}
