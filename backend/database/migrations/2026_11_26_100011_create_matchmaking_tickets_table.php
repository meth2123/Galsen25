<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('matchmaking_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('game_mode');
            $table->string('time_control');
            $table->double('rating')->default(1500);
            $table->string('status')->default('waiting'); // waiting | matched | delivered | cancelled | expired
            $table->foreignId('game_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('last_seen_at');
            $table->timestamps();

            $table->index(['status', 'game_mode', 'time_control']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('matchmaking_tickets');
    }
};
