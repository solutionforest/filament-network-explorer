<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

function createGenerationTables(): void
{
    Schema::create('users', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('referred_by_id')->nullable()->index();
        $table->timestamps();
    });

    Schema::create('follows', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('follower_id');
        $table->unsignedBigInteger('followee_id');
        $table->timestamps();

        $table->unique(['follower_id', 'followee_id']);
    });

    Schema::create('match_players', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('match_id');
        $table->unsignedBigInteger('user_id');
        $table->timestamps();

        $table->unique(['match_id', 'user_id']);
    });
}

beforeEach(function (): void {
    createGenerationTables();
});

it('generates a referral tree with a deep seeded chain', function (): void {
    $this->artisan('network-graph:generate', [
        '--users' => 200,
        '--follows-per-user' => 0,
        '--graph' => ['referrals'],
    ])->assertSuccessful();

    expect(DB::table('users')->count())->toBe(200)
        ->and(DB::table('users')->whereNull('referred_by_id')->count())->toBe(1);

    $chain = DB::table('users')->where('id', '<=', 91)->orderBy('id')->pluck('referred_by_id', 'id');

    expect($chain[1])->toBeNull()
        ->and((int) $chain[91])->toBe(90)
        ->and(DB::table('users')->where('id', 90)->value('referred_by_id'))->toEqual(89);
});

it('is deterministic for a seed', function (): void {
    $this->artisan('network-graph:generate', [
        '--users' => 500,
        '--follows-per-user' => 20,
        '--match-players' => 2000,
        '--seed' => 7,
        '--truncate' => true,
    ])->assertSuccessful();

    $first = [
        DB::table('users')->orderBy('id')->pluck('referred_by_id')->all(),
        DB::table('follows')->orderBy('follower_id')->orderBy('followee_id')->pluck('followee_id')->all(),
        DB::table('match_players')->orderBy('match_id')->orderBy('user_id')->pluck('user_id')->all(),
    ];

    $this->artisan('network-graph:generate', [
        '--users' => 500,
        '--follows-per-user' => 20,
        '--match-players' => 2000,
        '--seed' => 7,
        '--truncate' => true,
    ])->assertSuccessful();

    $second = [
        DB::table('users')->orderBy('id')->pluck('referred_by_id')->all(),
        DB::table('follows')->orderBy('follower_id')->orderBy('followee_id')->pluck('followee_id')->all(),
        DB::table('match_players')->orderBy('match_id')->orderBy('user_id')->pluck('user_id')->all(),
    ];

    expect($second)->toBe($first);
});

it('generates the requested number of follow edges without self follows', function (): void {
    $this->artisan('network-graph:generate', [
        '--users' => 100,
        '--follows-per-user' => 15,
        '--graph' => ['follows'],
    ])->assertSuccessful();

    expect(DB::table('follows')->count())->toBe(1500)
        ->and(DB::table('follows')->whereColumn('follower_id', '=', 'followee_id')->count())->toBe(0)
        ->and(DB::table('follows')->where('follower_id', 1)->count())->toBe(15);

    $unique = DB::table('follows')->select('follower_id', 'followee_id')->distinct()->count();

    expect($unique)->toBe(1500);
});

it('generates co-play rows grouped into bounded matches', function (): void {
    $this->artisan('network-graph:generate', [
        '--users' => 100,
        '--follows-per-user' => 0,
        '--match-players' => 1000,
        '--players-per-match' => 10,
        '--graph' => ['co-play'],
    ])->assertSuccessful();

    expect(DB::table('match_players')->count())->toBe(1000)
        ->and(DB::table('match_players')->distinct()->count('match_id'))->toBe(100);

    $largest = DB::table('match_players')
        ->selectRaw('match_id, COUNT(*) AS players')
        ->groupBy('match_id')
        ->orderByDesc('players')
        ->first();

    expect((int) $largest->players)->toBe(10);
});

it('resumes referrals, follows and co-play without duplicating rows', function (): void {
    $this->artisan('network-graph:generate', [
        '--users' => 120,
        '--follows-per-user' => 10,
        '--match-players' => 400,
        '--players-per-match' => 10,
        '--chunk' => 25,
    ])->assertSuccessful();

    $this->artisan('network-graph:generate', [
        '--users' => 200,
        '--follows-per-user' => 10,
        '--match-players' => 800,
        '--players-per-match' => 10,
        '--chunk' => 25,
        '--resume' => true,
    ])->assertSuccessful();

    expect(DB::table('users')->count())->toBe(200)
        ->and(DB::table('users')->distinct()->count('id'))->toBe(200)
        ->and(DB::table('follows')->count())->toBe(2000)
        ->and(DB::table('follows')->select('follower_id', 'followee_id')->distinct()->count())->toBe(2000)
        ->and(DB::table('match_players')->count())->toBe(800)
        ->and(DB::table('match_players')->select('match_id', 'user_id')->distinct()->count())->toBe(800);
});

it('refuses to resume and truncate at the same time', function (): void {
    $this->artisan('network-graph:generate', [
        '--users' => 10,
        '--truncate' => true,
        '--resume' => true,
    ])->assertFailed();
});

it('rejects unknown datasets', function (): void {
    $this->artisan('network-graph:generate', [
        '--users' => 10,
        '--graph' => ['unknown'],
    ])->assertFailed();
});

it('fails clearly when the host table is missing', function (): void {
    $this->artisan('network-graph:generate', [
        '--users' => 10,
        '--graph' => ['referrals'],
        '--users-table' => 'missing_users',
    ])->assertFailed();
});
