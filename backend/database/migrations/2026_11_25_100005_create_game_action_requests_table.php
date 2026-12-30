<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_action_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('action_id');
            $table->unsignedSmallInteger('status_code');
            $table->json('response');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['game_id', 'action_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_action_requests');
    }
};
