<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('clubs', 'avatar')) {
            Schema::table('clubs', function (Blueprint $table) {
                $table->string('avatar', 40)->nullable()->after('code');
            });
        }

        $styles = ['avataaars', 'adventurer', 'micah', 'lorelei', 'pixel-art'];
        $seeds = ['Dakar', 'Touba', 'Thies', 'SaintLouis', 'Kaolack', 'Ziguinchor', 'Mbour', 'Tivaouane', 'Pikine', 'Rufisque', 'Guediawaye', 'Louga'];

        DB::table('clubs')->whereNull('avatar')->orderBy('id')->get(['id'])->each(function ($c) use ($styles, $seeds) {
            $av = $styles[array_rand($styles)] . ':' . $seeds[array_rand($seeds)] . random_int(1, 99);
            DB::table('clubs')->where('id', $c->id)->update(['avatar' => $av]);
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('clubs', 'avatar')) {
            Schema::table('clubs', function (Blueprint $table) {
                $table->dropColumn('avatar');
            });
        }
    }
};
