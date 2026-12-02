<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('puzzles', function (Blueprint $t) {
            if (! Schema::hasColumn('puzzles', 'kind')) {
                $t->string('kind', 20)->default('combo')->after('color');
            }
            if (! Schema::hasColumn('puzzles', 'solution')) {
                $t->text('solution')->nullable()->after('goal');
            }
        });
    }

    public function down(): void
    {
        Schema::table('puzzles', function (Blueprint $t) {
            $t->dropColumn(['kind', 'solution']);
        });
    }
};
