<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rewards')) {
            Schema::create('rewards', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
            });
        }

        if (! Schema::hasTable('reward_redemptions')) {
            Schema::create('reward_redemptions', function (Blueprint $table): void {
                $table->id();
                $table->string('user_id', 191);
                $table->foreignId('reward_id');
                $table->unsignedInteger('quantity')->default(1);
                $table->timestamp('redeemed_at');

                $table->index('redeemed_at');
                $table->index(['user_id', 'redeemed_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reward_redemptions');
        Schema::dropIfExists('rewards');
    }
};
