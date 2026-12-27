<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('clerk_id')->nullable()->unique();
            $t->boolean('two_factor_enabled')->default(false);
            $t->json('notify_prefs')->nullable();
        });

        Schema::create('two_factor_challenges', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('purpose');                       // login | enable
            $t->string('code_hash');
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->unsignedTinyInteger('sends')->default(1);
            $t->timestamp('expires_at');
            $t->timestamp('last_sent_at');
            $t->timestamp('used_at')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['user_id', 'purpose']);
        });

        Schema::create('push_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('channel')->default('web');       // web | fcm | apns (applications mobiles, Phase 17)
            $t->string('endpoint_hash', 64)->unique();
            $t->text('endpoint');
            $t->string('p256dh')->nullable();
            $t->string('auth')->nullable();
            $t->string('user_agent', 200)->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamps();
        });

        Schema::create('user_notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('type', 40);
            $t->string('category', 20);
            $t->string('title', 120);
            $t->string('body', 240)->nullable();
            $t->string('url', 200)->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['user_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_notifications');
        Schema::dropIfExists('push_subscriptions');
        Schema::dropIfExists('two_factor_challenges');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['clerk_id', 'two_factor_enabled', 'notify_prefs']));
    }
};
