<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_bot')->default(false);
        });

        Schema::table('games', function (Blueprint $table) {
            $table->string('ai_difficulty')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('is_bot'));
        Schema::table('games', fn (Blueprint $t) => $t->dropColumn('ai_difficulty'));
    }
};
