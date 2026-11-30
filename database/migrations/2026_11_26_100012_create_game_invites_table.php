<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_invites', function (Blueprint $table) {
            $table->id();
            $table->string('code', 12)->unique();
            $table->foreignId('creator_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('invited_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('game_mode');
            $table->string('time_control');
            $table->string('creator_color')->default('random'); // black | white | random
            $table->string('status')->default('open');          // open | accepted | cancelled | declined
            $table->foreignId('game_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('rematch_of')->nullable()->constrained('games')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index(['invited_user_id', 'status']);
            $table->index(['creator_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_invites');
    }
};
