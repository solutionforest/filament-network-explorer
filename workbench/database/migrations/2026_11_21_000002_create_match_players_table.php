<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('match_players')) {
            return;
        }

        Schema::create('match_players', function (Blueprint $table): void {
            $table->id();
            $table->string('match_id', 191);
            $table->string('user_id', 191);
            $table->timestamps();

            $table->unique(['match_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_players');
    }
};
