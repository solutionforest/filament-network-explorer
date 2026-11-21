<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use SolutionForest\FilamentNetworkExplorer\Concerns\HasReferralGraph;

final class ReferralMember extends Model
{
    use HasReferralGraph;

    protected $table = 'referral_members';

    protected $guarded = [];
}
