<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('puzzles', function (Blueprint $t) {
            $t->id();
            $t->string('title')->nullable();
            $t->text('board');
            $t->string('color');
            $t->unsignedTinyInteger('goal');
            $t->unsignedBigInteger('source_game_id')->nullable();
            $t->string('hash')->unique();
            $t->timestamps();
        });
        Schema::create('puzzle_solves', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('puzzle_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['user_id', 'puzzle_id']);
        });
        Schema::create('daily_solves', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->date('day');
            $t->unsignedBigInteger('puzzle_id');
            $t->timestamps();
            $t->unique(['user_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_solves');
        Schema::dropIfExists('puzzle_solves');
        Schema::dropIfExists('puzzles');
    }
};
