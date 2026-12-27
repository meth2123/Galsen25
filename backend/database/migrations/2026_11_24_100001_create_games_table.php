<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('games', function (Blueprint $table) {
            $table->id();
            $table->string('game_mode');
            $table->string('time_control');
            $table->string('status');
            $table->string('current_player_color');
            $table->json('board_state');
            $table->string('active_piece_id')->nullable();
            $table->json('capture_chain')->nullable();
            $table->json('surplace_options')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('clock_active_color')->nullable();
            $table->unsignedBigInteger('turn_started_at_ms')->nullable();
            $table->foreignId('winner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('loser_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('result_reason')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['game_mode', 'time_control']);
            $table->index('status');
        });

        // Contrainte métier "ranked + unlimited" interdit, au niveau base (PostgreSQL).
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE games ADD CONSTRAINT games_ranked_not_unlimited CHECK (NOT (game_mode = 'ranked' AND time_control = 'unlimited'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('games');
    }
};
