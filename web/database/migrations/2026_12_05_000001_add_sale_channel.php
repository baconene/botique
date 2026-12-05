<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * POS schema v3: where a sale came from (In store, Online, Shopee...). Mirrors MySqlStore
 * migration v3 in the Windows app; whichever runs first adds the column, the other skips it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sales', 'channel')) {
            Schema::table('sales', function (Blueprint $t) {
                $t->string('channel', 40)->default('');
            });
        }

        if ((int) DB::table('schema_info')->max('version') < 3) {
            DB::table('schema_info')->insert(['version' => 3]);
        }
    }

    public function down(): void
    {
        // POS-owned tables hold the shop's data and are never altered back here.
    }
};
