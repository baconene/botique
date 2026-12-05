<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * POS schema v4: the item's cost at the moment of sale (sale_lines.unit_cost, NULL = not recorded).
 * Mirrors MySqlStore migration v4. Existing lines stay NULL on purpose: filling them with today's
 * product cost would invent history, so reports show those periods as incomplete instead.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sale_lines', 'unit_cost')) {
            Schema::table('sale_lines', function (Blueprint $t) {
                $t->decimal('unit_cost', 12, 2)->nullable();
            });
        }

        if ((int) DB::table('schema_info')->max('version') < 4) {
            DB::table('schema_info')->insert(['version' => 4]);
        }
    }

    public function down(): void
    {
        // POS-owned tables hold the shop's data and are never altered back here.
    }
};
