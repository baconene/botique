<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The change history also records deleted (cancelled) orders, not only adjustments.
 * subject = adjustment | sale; for a sale, adjustment_id holds the sale number and adjustment_code the receipt code.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_fin_audit', function (Blueprint $t) {
            $t->string('subject', 20)->default('adjustment')->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('pos_fin_audit', function (Blueprint $t) {
            $t->dropColumn('subject');
        });
    }
};
