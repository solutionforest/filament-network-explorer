<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use SolutionForest\FilamentNetworkExplorer\Concerns\HasReferralGraph;

final class ReferralUuidMember extends Model
{
    use HasReferralGraph;

    protected $table = 'referral_uuids';

    protected $primaryKey = 'uuid';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected static function referralGraphName(): string
    {
        return 'uuid-referrals';
    }
}
