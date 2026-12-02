<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', fn (Blueprint $t) => $t->boolean('training')->default(false));
        Schema::create('game_snapshots', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('game_id')->index();
            $t->unsignedInteger('version');
            $t->longText('data');
            $t->timestamp('created_at')->nullable();
            $t->unique(['game_id', 'version']);
        });
        Schema::table('puzzles', function (Blueprint $t) {
            $t->string('theme')->nullable();
            $t->string('canon')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('puzzles', fn (Blueprint $t) => $t->dropColumn(['theme', 'canon']));
        Schema::dropIfExists('game_snapshots');
        Schema::table('games', fn (Blueprint $t) => $t->dropColumn('training'));
    }
};
