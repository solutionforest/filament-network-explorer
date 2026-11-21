<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the benchmark host tables (the application's own schema).
 *
 * The package never creates customer tables, so the harness owns this: a
 * `users` table with a self-referencing `referred_by_id`, a `follows` pivot and
 * a `match_players` pivot. Indexes mirror what a real host would apply.
 */
function benchmark_create_schema(): void
{
    if (! Schema::hasTable('users')) {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->unsignedBigInteger('referred_by_id')->nullable()->index();
            $table->timestamps();
        });
    }

    if (! Schema::hasTable('follows')) {
        Schema::create('follows', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('follower_id');
            $table->unsignedBigInteger('followee_id');
            $table->timestamps();

            $table->unique(['follower_id', 'followee_id']);
            $table->index('followee_id');
        });
    }

    if (! Schema::hasTable('match_players')) {
        Schema::create('match_players', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('match_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamps();

            $table->unique(['match_id', 'user_id']);
            $table->index('user_id');
        });
    }
}
