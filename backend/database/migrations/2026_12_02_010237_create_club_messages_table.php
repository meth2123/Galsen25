<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('club_messages')) {
            Schema::create('club_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('club_id')->constrained('clubs')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('body', 500);
                $table->timestamp('created_at')->nullable();

                $table->index(['club_id', 'id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('club_messages');
    }
};
