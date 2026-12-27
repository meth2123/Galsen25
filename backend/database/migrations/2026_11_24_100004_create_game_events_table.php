<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->string('event_type');
            $table->json('payload');
            $table->unsignedInteger('game_version');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['game_id', 'game_version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_events');
    }
};
