<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Une ligne par joueur et par partie : preuve qu'une partie a été comptabilisée (idempotence)
        // et source de "variation du classement" pour l'écran de résultat.
        Schema::create('rating_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('time_control');
            $table->string('result');
            $table->double('rating_before');
            $table->double('rating_after');
            $table->double('deviation_before');
            $table->double('deviation_after');
            $table->double('volatility_before');
            $table->double('volatility_after');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['game_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rating_changes');
    }
};
