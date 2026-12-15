<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->string('role')->default('user'));

        Schema::create('games', function (Blueprint $t) {
            $t->id();
            $t->foreignId('creator_id')->constrained('users')->cascadeOnDelete();
            $t->string('slug')->unique();
            $t->string('title');
            $t->string('tagline')->nullable();
            $t->text('description')->nullable();
            $t->string('category')->default('autre');
            $t->string('pricing')->default('free');
            $t->unsignedBigInteger('price')->default(0);
            $t->unsignedBigInteger('min_price')->default(0);
            $t->string('currency', 3)->default('XOF');
            $t->boolean('trial_play')->default(false);
            $t->string('status')->default('draft');
            $t->string('reject_reason')->nullable();
            $t->string('cover_path')->nullable();
            $t->boolean('has_html')->default(false);
            $t->string('apk_path')->nullable();
            $t->unsignedBigInteger('apk_size')->nullable();
            $t->boolean('official')->default(false);
            $t->string('embed_url')->nullable();
            $t->string('site_url')->nullable();
            $t->string('android_url')->nullable();
            $t->string('payout_email')->nullable();
            $t->unsignedInteger('plays')->default(0);
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'published_at']);
        });

        Schema::create('game_screenshots', function (Blueprint $t) {
            $t->id();
            $t->foreignId('game_id')->constrained()->cascadeOnDelete();
            $t->string('path');
            $t->timestamps();
        });

        Schema::create('purchases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('game_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('amount')->default(0);
            $t->string('currency', 3)->default('XOF');
            $t->string('status')->default('paid');
            $t->string('provider')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'game_id']);
        });

        Schema::create('game_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('game_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('action');
            $t->string('note')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_reviews');
        Schema::dropIfExists('purchases');
        Schema::dropIfExists('game_screenshots');
        Schema::dropIfExists('games');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('role'));
    }
};
