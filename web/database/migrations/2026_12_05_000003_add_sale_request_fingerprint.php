<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retry protection: remember what each client_ref asked for, so a retry that changed the cart or the
 * payment is refused instead of silently returning a different sale. Laravel-owned table (not POS schema).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pos_sale_requests', 'fingerprint')) {
            Schema::table('pos_sale_requests', function (Blueprint $t) {
                $t->string('fingerprint', 64)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pos_sale_requests', 'fingerprint')) {
            Schema::table('pos_sale_requests', fn (Blueprint $t) => $t->dropColumn('fingerprint'));
        }
    }
};
