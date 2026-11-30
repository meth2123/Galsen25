<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tournaments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('creator_id')->constrained('users')->cascadeOnDelete();
            $t->string('name', 60);
            $t->string('description', 300)->nullable();
            $t->string('format');                       // elimination | swiss
            $t->string('time_control');                 // 5m | 10m
            $t->string('access')->default('private');   // open | private
            $t->string('code', 10)->unique();
            $t->unsignedSmallInteger('max_players')->default(16);
            $t->string('status')->default('registration'); // registration | running | finished | cancelled
            $t->unsignedSmallInteger('rounds_total')->default(0);
            $t->unsignedSmallInteger('current_round')->default(0);
            $t->foreignId('winner_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();

            $t->index(['access', 'status']);
        });

        Schema::create('tournament_players', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('seed')->nullable();
            $t->timestamps();

            $t->unique(['tournament_id', 'user_id']);
        });

        Schema::create('tournament_invitations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('invited_by');
            $t->string('status')->default('pending'); // pending | accepted | declined | cancelled
            $t->timestamps();

            $t->unique(['tournament_id', 'user_id']);
            $t->index(['user_id', 'status']);
        });

        Schema::create('tournament_matches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('round');
            $t->unsignedSmallInteger('slot');
            $t->unsignedBigInteger('player1_id')->nullable();
            $t->unsignedBigInteger('player2_id')->nullable();
            $t->string('status')->default('pending'); // pending | playing | finished
            $t->unsignedBigInteger('game_id')->nullable();
            $t->unsignedBigInteger('winner_id')->nullable();
            $t->string('result')->nullable();         // p1 | p2 | draw | bye
            $t->unsignedSmallInteger('games_played')->default(0);
            $t->string('note')->nullable();
            $t->timestamps();

            $t->unique(['tournament_id', 'round', 'slot']);
        });

        Schema::table('games', function (Blueprint $t) {
            $t->unsignedBigInteger('tournament_id')->nullable()->index();
            $t->unsignedBigInteger('tournament_match_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('games', fn (Blueprint $t) => $t->dropColumn(['tournament_id', 'tournament_match_id']));
        Schema::dropIfExists('tournament_matches');
        Schema::dropIfExists('tournament_invitations');
        Schema::dropIfExists('tournament_players');
        Schema::dropIfExists('tournaments');
    }
};
