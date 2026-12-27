<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->foreignId('player_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('move_number');
            $table->string('action_type');
            $table->json('from_position')->nullable();
            $table->json('to_position')->nullable();
            $table->string('captured_piece_id')->nullable();
            $table->string('before_state_hash');
            $table->string('after_state_hash');
            $table->unsignedInteger('game_version');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['game_id', 'move_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_moves');
    }
};
