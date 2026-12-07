<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Change history for financial adjustments (Laravel-owned).
 *
 * Every create, edit, cancel and delete of a pos_fin_adjustments row writes one pos_fin_audit row with a full
 * JSON snapshot of the row before and after the change, who did it, when, and why. Audit rows are never edited
 * or deleted by the app, so an edited or deleted adjustment can always be looked up (Financials → Change history).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_fin_audit', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('adjustment_id')->index();   // no foreign key: the adjustment may be deleted later
            $t->string('adjustment_code', 20)->default('')->index();
            $t->string('action', 20);                            // created | edited | cancelled | deleted
            $t->json('before')->nullable();
            $t->json('after')->nullable();
            $t->string('reason', 500)->default('');
            $t->unsignedBigInteger('staff_id')->nullable();
            $t->string('staff_name', 100)->default('');
            $t->timestamp('created_at')->nullable()->index();
        });

        Schema::table('pos_fin_adjustments', function (Blueprint $t) {
            $t->timestamp('edited_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pos_fin_adjustments', function (Blueprint $t) {
            $t->dropColumn('edited_at');
        });
        Schema::dropIfExists('pos_fin_audit');
    }
};
