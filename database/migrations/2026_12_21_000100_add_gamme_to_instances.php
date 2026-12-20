<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Gammes (01Resto, 01Superette…) : les instances et réglages existants deviennent ceux de 01Resto. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('instances', function (Blueprint $table) {
            $table->string('gamme', 30)->default('resto')->after('id')->index();
        });

        DB::table('settings')->where('key', 'not like', '%:%')->update(['key' => DB::raw("CONCAT('resto:', `key`)")]);
        Cache::forget('platform.settings');
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'like', 'resto:%')->update(['key' => DB::raw("SUBSTRING(`key`, 7)")]);
        DB::table('settings')->where('key', 'like', '%:%')->delete();
        Cache::forget('platform.settings');

        Schema::table('instances', function (Blueprint $table) {
            $table->dropColumn('gamme');
        });
    }
};
