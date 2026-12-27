<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'league_tier')) {
                $table->unsignedTinyInteger('league_tier')->default(1)->after('country_code');
            }
            if (! Schema::hasColumn('users', 'league_points')) {
                $table->unsignedInteger('league_points')->default(0)->after('league_tier');
            }
            if (! Schema::hasColumn('users', 'best_league_tier')) {
                $table->unsignedTinyInteger('best_league_tier')->default(1)->after('league_points');
            }
        });

        if (! Schema::hasTable('league_histories')) {
            Schema::create('league_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('week_key', 12)->index();
                $table->unsignedTinyInteger('from_tier');
                $table->unsignedTinyInteger('to_tier');
                $table->unsignedInteger('points');
                $table->unsignedInteger('rank');
                $table->string('outcome', 20); // promoted, stayed, relegated, champion
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('league_histories');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['league_tier', 'league_points', 'best_league_tier']);
        });
    }
};