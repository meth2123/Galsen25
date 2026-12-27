<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->string('draw_offer_by')->nullable();
            $table->unsignedInteger('draw_offer_version')->nullable();
            $table->unsignedInteger('draw_declined_version')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn(['draw_offer_by', 'draw_offer_version', 'draw_declined_version']);
        });
    }
};
