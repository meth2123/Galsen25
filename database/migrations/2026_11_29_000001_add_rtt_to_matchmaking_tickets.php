<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('matchmaking_tickets', fn (Blueprint $t) => $t->unsignedInteger('rtt_ms')->nullable());
    }

    public function down(): void
    {
        Schema::table('matchmaking_tickets', fn (Blueprint $t) => $t->dropColumn('rtt_ms'));
    }
};
