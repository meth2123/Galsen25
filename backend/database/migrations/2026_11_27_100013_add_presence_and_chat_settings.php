<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_players', fn (Blueprint $t) => $t->timestamp('last_seen_at')->nullable());
        Schema::table('users', fn (Blueprint $t) => $t->boolean('chat_enabled')->default(true));
    }

    public function down(): void
    {
        Schema::table('game_players', fn (Blueprint $t) => $t->dropColumn('last_seen_at'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('chat_enabled'));
    }
};
