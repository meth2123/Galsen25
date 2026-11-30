<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('is_admin')->default(false);
            $t->timestamp('suspended_at')->nullable();
            $t->timestamp('suspended_until')->nullable();
            $t->string('suspension_reason')->nullable();
        });

        Schema::create('sanctions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('admin_id')->nullable();
            $t->string('type'); // suspend | reactivate | warn
            $t->string('reason')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['user_id', 'id']);
        });

        Schema::create('admin_audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('admin_id')->nullable();
            $t->string('action');
            $t->string('target_type')->nullable();
            $t->unsignedBigInteger('target_id')->nullable();
            $t->json('details')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index('id');
        });

        Schema::table('chat_reports', function (Blueprint $t) {
            $t->string('status')->default('open'); // open | handled
            $t->unsignedBigInteger('handled_by')->nullable();
            $t->timestamp('handled_at')->nullable();
            $t->string('resolution')->nullable();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->text('value')->nullable();
            $t->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::table('chat_reports', fn (Blueprint $t) => $t->dropColumn(['status', 'handled_by', 'handled_at', 'resolution']));
        Schema::dropIfExists('admin_audit_logs');
        Schema::dropIfExists('sanctions');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['is_admin', 'suspended_at', 'suspended_until', 'suspension_reason']));
    }
};
