<?php

declare(strict_types=1);

namespace Workbench\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * One row per person in the demo follow graph, so the workbench has a plain
 * host table that the related graph action can be attached to.
 */
final class FollowPeopleSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('follow_people')->delete();

        $ids = [
            ...DB::table('follows')->distinct()->pluck('follower_id')->all(),
            ...DB::table('follows')->distinct()->pluck('followee_id')->all(),
        ];

        $unique = array_values(array_unique(array_map(static fn (mixed $id): string => (string) $id, $ids)));
        sort($unique);

        $rows = [];

        foreach ($unique as $id) {
            $rows[] = [
                'id' => $id,
                'display_name' => ucfirst(str_replace('-', ' ', $id)),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('follow_people')->insert($chunk);
        }
    }
}
