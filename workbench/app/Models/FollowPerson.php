<?php

declare(strict_types=1);

namespace Workbench\App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A demo host resource: one row per person in the follow graph.
 */
final class FollowPerson extends Model
{
    protected $table = 'follow_people';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];
}
