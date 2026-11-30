<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('time_control');
            $table->double('rating')->default(1500);
            $table->double('rating_deviation')->default(350);
            $table->double('volatility')->default(0.06);
            $table->unsignedInteger('games_played')->default(0);
            $table->unsignedInteger('wins')->default(0);
            $table->unsignedInteger('losses')->default(0);
            $table->unsignedInteger('draws')->default(0);
            $table->timestamp('updated_at')->nullable();

            $table->unique(['user_id', 'time_control']);
            $table->index(['time_control', 'rating']);
        });

        // Seules valeurs autorisées : 5m et 10m (aucun classement sans limite de temps).
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE ratings ADD CONSTRAINT ratings_time_control_check CHECK (time_control IN ('5m', '10m'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ratings');
    }
};
